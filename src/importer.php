<?php
declare(strict_types=1);

/** Read the first sheet of an .xlsx/.csv file into a list of rows (arrays of strings). */
function sheet_read(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'csv' || $ext === 'txt') {
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $raw);
        rewind($fh);
        $first = (string) fgets($fh);
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        rewind($fh);
        $rows = [];
        while (($r = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(static fn($v) => trim((string) $v), $r);
        }
        fclose($fh);
        return $rows;
    }
    if ($ext !== 'xlsx') {
        throw new ApiError('Upload the product sheet as .xlsx (Excel) or .csv. Old .xls files: open in Excel and "Save As" .xlsx.');
    }
    if (!class_exists('ZipArchive')) {
        throw new ApiError('This server cannot read .xlsx files. Save the sheet as CSV and upload that.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new ApiError('The Excel file could not be opened.');
    }
    $shared = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($xml);
        foreach ($sx->si as $si) {
            $text = '';
            if (isset($si->t)) {
                $text = (string) $si->t;
            }
            foreach ($si->r as $r) {
                $text .= (string) $r->t;
            }
            $shared[] = $text;
        }
    }
    $sheetPath = 'xl/worksheets/sheet1.xml';
    if (($wb = $zip->getFromName('xl/workbook.xml')) !== false && ($rels = $zip->getFromName('xl/_rels/workbook.xml.rels')) !== false) {
        $wbx = simplexml_load_string($wb);
        $relx = simplexml_load_string($rels);
        $firstSheet = $wbx->sheets->sheet[0] ?? null;
        if ($firstSheet) {
            $rid = (string) $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($relx->Relationship as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = ltrim((string) $rel['Target'], '/');
                    $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
        }
    }
    $xml = $zip->getFromName($sheetPath);
    $zip->close();
    if ($xml === false) {
        throw new ApiError('No worksheet found in the Excel file.');
    }
    $sx = simplexml_load_string($xml);
    $rows = [];
    foreach ($sx->sheetData->row as $r) {
        $line = [];
        foreach ($r->c as $c) {
            $ref = (string) $c['r'];
            $col = 0;
            foreach (str_split(preg_replace('/\d/', '', $ref)) as $ch) {
                $col = $col * 26 + (ord($ch) - 64);
            }
            $type = (string) $c['t'];
            $v = $type === 'inlineStr' ? (string) $c->is->t : (string) $c->v;
            if ($type === 's') {
                $v = $shared[(int) $v] ?? '';
            }
            $line[$col - 1] = trim($v);
        }
        if ($line) {
            $max = max(array_keys($line));
            $full = array_fill(0, $max + 1, '');
            foreach ($line as $k => $v) {
                $full[$k] = $v;
            }
            $rows[] = $full;
        }
    }
    return $rows;
}

const IMPORT_COLUMNS = [
    'name' => ['product name', 'name', 'title', 'product'],
    'sku' => ['sku', 'product code', 'code', 'item code'],
    'categories' => ['category', 'categories', 'collection'],
    'price_col' => ['price', 'selling price', 'sale price'],
    'offer_price' => ['offer price', 'special price', 'discount price', 'discounted price'],
    'mrp' => ['mrp', 'regular price', 'original price', 'compare price'],
    'qty' => ['stock quantity', 'stock', 'qty', 'quantity', 'inventory'],
    'subtitle' => ['subtitle', 'tagline'],
    'short_description' => ['short description', 'summary'],
    'description' => ['full description', 'description', 'long description', 'details'],
    'weight_grams' => ['weight (grams)', 'weight grams', 'weight', 'weight (g)', 'weight in grams'],
    'images' => ['image file names', 'images', 'image', 'image names', 'image files', 'image file name'],
    'concern' => ['skin concern', 'concern'],
    'ingredient' => ['key ingredient', 'ingredient', 'ingredients'],
    'product_type' => ['product type', 'type'],
    'size' => ['size', 'net quantity', 'volume'],
    'stars' => ['rating', 'stars'],
    'reviews_count' => ['reviews', 'review count', 'reviews count'],
    'bought_tag' => ['badge', 'bought tag'],
    'url_key' => ['url key', 'slug', 'url'],
    'status' => ['status', 'visible', 'active', 'enabled'],
];

function import_map_headers(array $header): array
{
    $map = [];
    $norm = static fn($s) => strtolower(trim(preg_replace('/[\s_*]+/', ' ', str_replace(['₹', '(rs)', '(inr)'], '', (string) $s))));
    foreach ($header as $i => $h) {
        $h = $norm($h);
        foreach (IMPORT_COLUMNS as $field => $aliases) {
            if (!isset($map[$field]) && in_array($h, array_map($norm, $aliases), true)) {
                $map[$field] = $i;
                continue 2;
            }
        }
    }
    return $map;
}

function import_number(string $v): ?float
{
    $v = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $v));
    return $v === '' || !is_numeric($v) ? null : (float) $v;
}

/**
 * Import rows. $imageFiles maps lower-case base file name => absolute path.
 * Returns [created, updated, imagesAdded, messages[]].
 */
function import_products(array $rows, array $imageFiles, bool $replaceImages): array
{
    if (count($rows) < 2) {
        throw new ApiError('The sheet is empty. The first row must be the column headings.');
    }
    $header = array_shift($rows);
    $map = import_map_headers($header);
    if (!isset($map['name']) || (!isset($map['price_col']) && !isset($map['offer_price']))) {
        throw new ApiError('Could not find the "Product name" and "Price" columns. Headings found: ' . implode(', ', array_filter($header)));
    }
    $created = $updated = $imagesAdded = 0;
    $messages = [];
    $get = static fn(array $r, string $f) => isset($map[$f]) ? trim((string) ($r[$map[$f]] ?? '')) : '';
    foreach ($rows as $n => $r) {
        $line = $n + 2;
        if (!array_filter($r, static fn($v) => trim((string) $v) !== '')) {
            continue;
        }
        $name = $get($r, 'name');
        if ($name === '') {
            $messages[] = "Row {$line}: skipped (no product name).";
            continue;
        }
        $price = import_number($get($r, 'price_col'));
        $offer = import_number($get($r, 'offer_price'));
        $mrp = import_number($get($r, 'mrp'));
        if ($offer !== null && $offer > 0) {
            $mrp = $mrp ?? $price;
            $price = $offer;
        }
        if ($price === null) {
            $messages[] = "Row {$line} ({$name}): skipped (no valid price).";
            continue;
        }
        $sku = $get($r, 'sku') ?: strtoupper(slugify($name));
        $existing = row('SELECT id FROM products WHERE sku = ?', [$sku]);
        $data = ['sku' => $sku, 'name' => $name, 'price' => $price];
        if ($mrp !== null) {
            $data['mrp'] = $mrp > $price ? $mrp : null;
        }
        foreach (['subtitle', 'short_description', 'description', 'concern', 'ingredient', 'product_type', 'size', 'bought_tag', 'url_key'] as $f) {
            if (isset($map[$f]) && $get($r, $f) !== '') {
                $data[$f] = $get($r, $f);
            }
        }
        foreach (['qty', 'weight_grams', 'reviews_count'] as $f) {
            if (isset($map[$f]) && ($v = import_number($get($r, $f))) !== null) {
                $data[$f] = (int) $v;
            }
        }
        if (isset($map['stars']) && ($v = import_number($get($r, 'stars'))) !== null) {
            $data['stars'] = min(5, max(0, $v));
        }
        if (isset($map['status']) && $get($r, 'status') !== '') {
            $data['status'] = in_array(strtolower($get($r, 'status')), ['0', 'no', 'n', 'false', 'hidden', 'disabled', 'inactive'], true) ? 0 : 1;
        }
        if (isset($map['categories']) && $get($r, 'categories') !== '') {
            $data['categories'] = array_filter(array_map('trim', preg_split('/[,|;>]/', $get($r, 'categories'))));
        }
        if (!$existing) {
            $data += ['qty' => 0, 'manage_stock' => 1, 'status' => 1, 'weight_grams' => 200];
        }
        try {
            $id = product_save($data, $existing ? (int) $existing['id'] : null);
            $existing ? $updated++ : $created++;
        } catch (ApiError $e) {
            $messages[] = "Row {$line} ({$name}): " . $e->getMessage();
            continue;
        }
        $names = isset($map['images']) ? array_filter(array_map('trim', preg_split('/[,|;\n]/', $get($r, 'images')))) : [];
        if ($names && $replaceImages) {
            foreach (rows('SELECT id FROM product_images WHERE product_id = ?', [$id]) as $img) {
                product_remove_image((int) $img['id']);
            }
        }
        $already = array_column(rows('SELECT path FROM product_images WHERE product_id = ?', [$id]), 'path');
        foreach ($names as $imgName) {
            if (preg_match('#^https://#i', $imgName)) {
                if (!in_array($imgName, $already, true)) {
                    q('INSERT INTO product_images (product_id, path, sort_order) VALUES (?, ?, 999)', [$id, $imgName]);
                    $imagesAdded++;
                }
                continue;
            }
            $key = strtolower(basename(str_replace('\\', '/', $imgName)));
            $file = $imageFiles[$key] ?? null;
            if ($file === null && pathinfo($key, PATHINFO_EXTENSION) === '') {
                foreach (IMAGE_EXTENSIONS as $ext) {
                    $file ??= $imageFiles[$key . '.' . $ext] ?? null;
                }
            }
            if ($file === null) {
                $messages[] = "Row {$line} ({$name}): image \"{$imgName}\" was not in the uploaded images.";
                continue;
            }
            $sameName = array_filter($already, static fn($p) => str_starts_with(basename($p), slugify(pathinfo($key, PATHINFO_FILENAME)) . '-'));
            if ($sameName && !$replaceImages) {
                continue; // already imported earlier
            }
            try {
                product_add_image_file($id, $file, basename($file));
                $imagesAdded++;
            } catch (ApiError $e) {
                $messages[] = "Row {$line} ({$name}): " . $e->getMessage();
            }
        }
    }
    return [$created, $updated, $imagesAdded, $messages];
}
