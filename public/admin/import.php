<?php
require __DIR__ . '/_layout.php';
require_admin();

if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="nivis-products-template.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Product name', 'SKU', 'Category', 'Price', 'Offer price', 'Stock quantity', 'Short description', 'Full description', 'Weight (grams)', 'Image file names', 'Skin concern', 'Key ingredient', 'Product type', 'Size']);
    fputcsv($out, ['Vitamin C Brightening Serum', 'VCBS01', 'Brightening, Face Serum', '1299', '999', '50', 'Glow-boosting daily serum', 'Full description here…', '120', 'vitamin-c-serum-1.jpg, vitamin-c-serum-2.jpg', 'Brightening', 'Vitamin C', 'Serum', '30 ml']);
    exit;
}

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    @set_time_limit(300);
    $tmpDir = BACKEND_ROOT . '/storage/import-' . bin2hex(random_bytes(6));
    try {
        $sheet = $_FILES['sheet'] ?? null;
        if (!$sheet || $sheet['error'] !== UPLOAD_ERR_OK) {
            throw new ApiError('Choose the product sheet (.xlsx or .csv) to upload.');
        }
        mkdir($tmpDir, 0775, true);
        $imageFiles = [];
        $addImage = static function (string $path, string $name) use (&$imageFiles, $tmpDir): void {
            $safe = basename(str_replace('\\', '/', $name));
            $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
            if (!in_array($ext, IMAGE_EXTENSIONS, true) || str_starts_with($safe, '.')) {
                return;
            }
            $dest = $tmpDir . '/' . count($imageFiles) . '__' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $safe);
            copy($path, $dest);
            $imageFiles[strtolower($safe)] = $dest;
        };
        $files = $_FILES['images'] ?? null;
        if ($files && is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                    continue;
                }
                if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'zip') {
                    if (!class_exists('ZipArchive')) {
                        throw new ApiError('This server cannot open ZIP files. Upload the images directly instead.');
                    }
                    $zip = new ZipArchive();
                    if ($zip->open($files['tmp_name'][$i]) === true) {
                        for ($z = 0; $z < $zip->numFiles; $z++) {
                            $entry = $zip->getNameIndex($z);
                            if (str_ends_with($entry, '/') || str_contains($entry, '__MACOSX')) {
                                continue;
                            }
                            $tmp = $tmpDir . '/zip-entry';
                            file_put_contents($tmp, $zip->getFromIndex($z));
                            $addImage($tmp, $entry);
                        }
                        $zip->close();
                    }
                } else {
                    $addImage($files['tmp_name'][$i], $name);
                }
            }
        }
        // product_add_image_file names stored files after the original name, so strip our numeric prefix.
        foreach ($imageFiles as $key => $path) {
            $clean = dirname($path) . '/' . preg_replace('/^\d+__/', '', basename($path));
            if (!file_exists($clean)) {
                rename($path, $clean);
                $imageFiles[$key] = $clean;
            }
        }
        $rows = sheet_read($sheet['tmp_name'], $sheet['name']);
        db()->beginTransaction();
        $result = import_products($rows, $imageFiles, !empty($_POST['replace_images']));
        db()->commit();
        $result[] = count($imageFiles);
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash($e instanceof ApiError ? $e->getMessage() : 'Import failed: ' . $e->getMessage(), 'err');
    } finally {
        if (is_dir($tmpDir)) {
            foreach (glob($tmpDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }
    }
    if (!$result) {
        redirect('import.php');
    }
}

page_start('Bulk import', 'import.php');
?>
<h1>Bulk import products</h1>
<?php if ($result): [$created, $updated, $imgs, $messages, $uploaded] = $result; ?>
<div class="flash ok">Done: <?= $created ?> new products, <?= $updated ?> updated, <?= $imgs ?> images linked (<?= $uploaded ?> image files received).</div>
<?php if ($messages): ?><div class="card"><h2>Please check these rows</h2><pre><?= e(implode("\n", $messages)) ?></pre></div><?php endif; ?>
<p><a class="btn" href="products.php">View products</a></p>
<?php endif; ?>
<div class="card">
<h2>1. Prepare the sheet</h2>
<p>Excel (.xlsx) or CSV with one product per row. The first row must be headings. Recognised headings:</p>
<p class="muted"><b>Product name</b>*, <b>Price</b>*, SKU, Category (comma separated for several), Offer price, MRP, Stock quantity, Short description, Full description, Weight (grams), Image file names (comma separated), Skin concern, Key ingredient, Product type, Size, Status.</p>
<p>Products are matched by <b>SKU</b>: importing the same sheet again updates prices, stock and details instead of creating duplicates.
If "Offer price" is filled, it becomes the selling price and "Price" is saved as the MRP.</p>
<p><a class="btn secondary small" href="import.php?template=1">Download sample sheet</a></p>
</div>
<form class="card" method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<h2>2. Upload</h2>
<div class="field"><label>Product sheet (.xlsx or .csv) *</label><input type="file" name="sheet" accept=".xlsx,.csv" required></div>
<div class="field"><label>Product images <span class="hint">select all image files, or one .zip of the images folder. File names must match the "Image file names" column.</span></label>
<input type="file" name="images[]" multiple accept="image/*,.zip"></div>
<div class="checks field"><label><input type="checkbox" name="replace_images"> Replace existing images of products in this sheet</label></div>
<button class="btn">Import</button>
<p class="hint">Large image sets: if the upload fails, split images into a few ZIP files and import the same sheet again with each ZIP. Hosting upload limit on this server: <?= e(ini_get('upload_max_filesize')) ?> per file, <?= e(ini_get('post_max_size')) ?> per upload.</p>
</form>
<?php page_end();
