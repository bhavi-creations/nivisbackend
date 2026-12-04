<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/catalog-post.php';
require_once __DIR__ . '/includes/admin-records.php';

requireCatalogPost();
require_once __DIR__ . '/includes/db.php';

$editId = isset($_POST['id']) ? adminRecordId($_POST['id']) : null;
if ($editId === false) {
    adminRecordNotFound('attributes.php');
}
$formPage = $editId === null ? 'new-attribute.php' : adminRecordEditUrl('attribute', $editId);

try {
    $name = catalogPostText($_POST, 'attribute_name', 'attribute name', 255);
    $code = catalogPostText($_POST, 'attribute_code', 'attribute code', 150);
    $group = catalogPostText($_POST, 'group_name', 'group name', 150);
    $type = catalogPostChoice($_POST, 'attribute_type', 'attribute type', [
        'text', 'select', 'multiselect', 'textarea', 'number', 'boolean', 'date',
    ]);
    $required = catalogPostChoice($_POST, 'is_required', 'required setting', ['0', '1']);
    $filterable = catalogPostChoice($_POST, 'is_filterable', 'filterable setting', ['0', '1']);
    $displayFrontend = catalogPostChoice($_POST, 'display_on_frontend', 'storefront setting', ['0', '1']);
    $sortOrder = catalogPostInteger($_POST['sort_order'] ?? null, 'sort order', 0, 2147483647);

    if ($name === '' || $group === '' || !preg_match('/^[a-z0-9_]+$/D', $code)) {
        throw new InvalidArgumentException('Enter a name, group and code. Use lowercase letters, numbers or underscores in the code.');
    }

    $options = [];
    if (in_array($type, ['select', 'multiselect'], true)) {
        $rawOptions = $_POST['options'] ?? [];
        if ($editId !== null && isset($_POST['option_list'])) {
            $list = catalogPostText($_POST, 'option_list', 'option list', 50000);
            $rawOptions = array_filter(array_map('trim', preg_split('/\R/', $list)), 'strlen');
        }
        if (!is_array($rawOptions) || $rawOptions === []) {
            throw new InvalidArgumentException('Add at least one attribute option.');
        }
        $seenOptions = [];
        foreach ($rawOptions as $option) {
            if (!is_string($option) || trim($option) === '' || mb_strlen($option, 'UTF-8') > 255) {
                throw new InvalidArgumentException('Enter an option of 1 to 255 characters in each row.');
            }
            $option = trim($option);
            $normalized = mb_strtolower($option, 'UTF-8');
            if (isset($seenOptions[$normalized])) {
                throw new InvalidArgumentException('Duplicate option values are not allowed.');
            }
            $seenOptions[$normalized] = true;
            $options[] = $option;
        }
    }

    $pdo->beginTransaction();
    if ($editId !== null && adminRecordFind($pdo, 'attribute', $editId, true) === null) {
        $pdo->rollBack();
        adminRecordNotFound('attributes.php');
    }

    $check = $pdo->prepare('SELECT id FROM attributes WHERE attribute_code = ? AND id <> ?');
    $check->execute([$code, $editId ?? 0]);
    if ($check->fetchColumn()) {
        throw new InvalidArgumentException('Attribute code already exists.');
    }

    $pdo->prepare('INSERT INTO attribute_groups (group_name) VALUES (?) ON DUPLICATE KEY UPDATE group_name = group_name')
        ->execute([$group]);
    $values = [$name, $code, $group, $type, $required, $filterable, $displayFrontend, $sortOrder];
    if ($editId === null) {
        $stmt = $pdo->prepare('INSERT INTO attributes (
            attribute_name, attribute_code, group_name, attribute_type, is_required, is_filterable, display_on_frontend, sort_order
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute($values);
        $attributeId = $pdo->lastInsertId();
    } else {
        $stmt = $pdo->prepare('UPDATE attributes SET attribute_name = ?, attribute_code = ?, group_name = ?,
            attribute_type = ?, is_required = ?, is_filterable = ?, display_on_frontend = ?, sort_order = ? WHERE id = ?');
        $stmt->execute([...$values, $editId]);
        $attributeId = $editId;
    }

    $existingLabels = [];
    if ($editId !== null) {
        $existing = $pdo->prepare('SELECT option_label, option_value FROM attribute_options WHERE attribute_id = ?');
        $existing->execute([$editId]);
        $existingLabels = $existing->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    $optionSql = 'INSERT INTO attribute_options (attribute_id, option_label, option_value, sort_order) VALUES (?, ?, ?, ?)';
    if ($editId !== null) {
        $optionSql .= ' ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), option_label = VALUES(option_label), sort_order = VALUES(sort_order)';
    }
    $saveOption = $pdo->prepare($optionSql);
    $keptIds = [];
    foreach ($options as $index => $option) {
        $saveOption->execute([$attributeId, $option, $existingLabels[$option] ?? $option, $index]);
        $optionId = $pdo->lastInsertId();
        if (isset($keptIds[$optionId])) {
            throw new InvalidArgumentException('Duplicate option values are not allowed.');
        }
        $keptIds[$optionId] = $optionId;
    }

    if ($editId !== null) {
        $preserve = $keptIds ? ' AND id NOT IN (' . implode(', ', array_fill(0, count($keptIds), '?')) . ')' : '';
        $pdo->prepare('DELETE FROM attribute_options WHERE attribute_id = ?' . $preserve)
            ->execute([$attributeId, ...array_values($keptIds)]);
    }

    $pdo->commit();
    catalogReturn('attributes.php', 'success', $editId === null ? 'Attribute created successfully.' : 'Attribute updated successfully.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof InvalidArgumentException) {
        $message = $e->getMessage();
    } elseif ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
        $message = 'The attribute code or an option value is already in use.';
    } else {
        error_log($e->getMessage());
        $message = 'Unable to save attribute. Please try again.';
    }
    catalogReturn($formPage, 'error', $message);
}
