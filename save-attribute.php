<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';


/* REQUEST METHOD */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    exit('Invalid request method.');

}


/* CSRF VALIDATION */

$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {

    http_response_code(403);

    exit('Invalid security token.');

}


/* REDIRECT ERROR FUNCTION */

function attributeError($message) {

    $_SESSION['error'] = $message;

    header('Location: new-attribute.php');

    exit;

}


/* GET FORM VALUES */

function attributePostString($key) {

    $value = $_POST[$key] ?? '';

    return is_string($value) ? trim($value) : '';

}

$name = attributePostString('attribute_name');

$code = attributePostString('attribute_code');

$type = attributePostString('attribute_type');

$group = attributePostString('group_name');

$required = attributePostString('is_required');

$filterable = attributePostString('is_filterable');

$displayFrontend = attributePostString(
    'display_on_frontend'
);

$sortOrder = filter_var(

    $_POST['sort_order'] ?? null,

    FILTER_VALIDATE_INT,

    [

        'options' => [

            'min_range' => 0,

            'max_range' => 2147483647

        ]

    ]

);


/* VALIDATION */

if (
    $name === '' ||
    $code === '' ||
    $group === ''
) {

    attributeError('Please fill all required fields.');

}

if (
    mb_strlen($name) > 255 ||
    mb_strlen($code) > 150 ||
    mb_strlen($group) > 150
) {

    attributeError('Field length exceeds the allowed limit.');

}

if (!preg_match('/^[a-z0-9_]+$/D', $code)) {

    attributeError('Invalid attribute code.');

}

$allowedTypes = [

    'text',
    'select',
    'multiselect',
    'textarea'

];

if (!in_array($type, $allowedTypes, true)) {

    attributeError('Invalid attribute type.');

}

foreach ([$required, $filterable, $displayFrontend] as $value) {

    if (!in_array($value, ['0', '1'], true)) {

        attributeError('Invalid attribute setting.');

    }

}

if ($sortOrder === false) {

    attributeError('Invalid sort order.');

}


/* VALIDATE ATTRIBUTE OPTIONS */

$options = [];

if (in_array($type, ['select', 'multiselect'], true)) {

    $rawOptions = $_POST['options'] ?? [];

    if (!is_array($rawOptions)) {

        attributeError('Invalid attribute options.');

    }

    $seenOptions = [];

    foreach ($rawOptions as $option) {

        if (!is_string($option)) {

            attributeError('Invalid option value.');

        }

        $option = trim($option);

        if ($option === '') {

            attributeError('Option values cannot be empty.');

        }

        if (mb_strlen($option) > 255) {

            attributeError('Option value is too long.');

        }

        $normalized = mb_strtolower($option, 'UTF-8');

        if (in_array($normalized, $seenOptions, true)) {

            attributeError('Duplicate option values are not allowed.');

        }

        $seenOptions[] = $normalized;

        $options[] = $option;

    }

    if (empty($options)) {

        attributeError('Please add at least one attribute option.');

    }

}


/* SAVE ATTRIBUTE */

try {

    $pdo->beginTransaction();


    /* CHECK DUPLICATE ATTRIBUTE CODE */

    $check = $pdo->prepare("

        SELECT id

        FROM attributes

        WHERE attribute_code = :code

        LIMIT 1

    ");

    $check->execute([

        'code' => $code

    ]);

    if ($check->fetchColumn()) {

        $pdo->rollBack();

        attributeError('Attribute code already exists.');

    }


    /* SAVE GROUP IF NOT EXISTS */

    $groupStmt = $pdo->prepare("

        INSERT INTO attribute_groups (group_name)

        VALUES (:group_name)

        ON DUPLICATE KEY UPDATE

        group_name = group_name

    ");

    $groupStmt->execute([

        'group_name' => $group

    ]);


    /* INSERT ATTRIBUTE */

    $stmt = $pdo->prepare("

        INSERT INTO attributes (

            attribute_name,

            attribute_code,

            group_name,

            attribute_type,

            is_required,

            is_filterable,

            display_on_frontend,

            sort_order

        ) VALUES (

            :attribute_name,

            :attribute_code,

            :group_name,

            :attribute_type,

            :is_required,

            :is_filterable,

            :display_on_frontend,

            :sort_order

        )

    ");

    $stmt->execute([

        'attribute_name' => $name,

        'attribute_code' => $code,

        'group_name' => $group,

        'attribute_type' => $type,

        'is_required' => (int)$required,

        'is_filterable' => (int)$filterable,

        'display_on_frontend' => (int)$displayFrontend,

        'sort_order' => $sortOrder

    ]);

    $attributeId = $pdo->lastInsertId();


    /* SAVE ATTRIBUTE OPTIONS */

    if (!empty($options)) {

        $optionStmt = $pdo->prepare("

            INSERT INTO attribute_options (

                attribute_id,

                option_label,

                option_value,

                sort_order

            ) VALUES (

                :attribute_id,

                :option_label,

                :option_value,

                :sort_order

            )

        ");

        foreach ($options as $index => $option) {

            $optionStmt->execute([

                'attribute_id' => $attributeId,

                'option_label' => $option,

                'option_value' => $option,

                'sort_order' => $index

            ]);

        }

    }


    /* COMMIT TRANSACTION */

    $pdo->commit();

    $_SESSION['success'] =
        'Attribute created successfully.';

    header('Location: attributes.php');

    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log($e->getMessage());

    attributeError(
        'Unable to create attribute. Please try again.'
    );

}