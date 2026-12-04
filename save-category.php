<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-records.php';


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

$editId = isset($_POST['id']) ? adminRecordId($_POST['id']) : null;
if ($editId === false) {
    adminRecordNotFound('categories.php');
}
$formPage = $editId === null ? 'new-category.php' : adminRecordEditUrl('category', $editId);

function categoryError($message) {
    global $formPage;

    $_SESSION['error'] = $message;

    header('Location: ' . $formPage, true, 303);

    exit;

}


/* READ TEXT INPUT SAFELY */

function categoryInput($key) {

    $value = $_POST[$key] ?? '';

    return is_string($value) ? trim($value) : '';

}


/* GET FORM VALUES */

$categoryName = categoryInput('category_name');

$slug = categoryInput('slug');

$description = categoryInput('description');

$metaTitle = categoryInput('meta_title');

$metaDescription = categoryInput('meta_description');

$parentValue = categoryInput('parent_id');

$parentId = null;

$status = categoryInput('status');

$includeInMenu = categoryInput('include_in_menu');

$showProducts = categoryInput('show_products');


/* REQUIRED FIELD VALIDATION */

if (
    $categoryName === '' ||
    $slug === '' ||
    $metaTitle === '' ||
    $metaDescription === ''
) {

    categoryError('Please complete all required fields.');

}

if (
    mb_strlen($categoryName) > 255 ||
    mb_strlen($slug) > 255 ||
    mb_strlen($metaTitle) > 255 ||
    strlen($description) > 60000 ||
    strlen($metaDescription) > 60000
) {

    categoryError('One or more fields exceed the allowed length.');

}


/* URL KEY VALIDATION */

$slug = strtolower($slug);

if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {

    categoryError('Please enter a valid URL key.');

}


/* STATUS VALIDATION */

foreach ([$status, $includeInMenu, $showProducts] as $value) {

    if (!in_array($value, ['0', '1'], true)) {

        categoryError('Invalid category settings.');

    }

}


/* PARENT CATEGORY VALIDATION */

if ($parentValue !== '') {

    $parentId = filter_var(
        $parentValue,
        FILTER_VALIDATE_INT
    );

    if (!$parentId || $parentId <= 0) {

        categoryError('Invalid parent category.');

    }

}


/* IMAGE VARIABLES */

$imagePath = null;

$uploadedAbsolutePath = null;


try {

    $pdo->beginTransaction();

    $existingCategory = $editId === null ? null : adminRecordFind($pdo, 'category', $editId, true);
    if ($editId !== null && $existingCategory === null) {
        $pdo->rollBack();
        adminRecordNotFound('categories.php');
    }
    $imagePath = $existingCategory['category_image'] ?? null;

    /* CHECK DUPLICATE URL KEY */

    $checkSlug = $pdo->prepare("

        SELECT id
        FROM categories
        WHERE slug = :slug
        AND id <> :id
        LIMIT 1

    ");

    $checkSlug->execute([

        'slug' => $slug,
        'id' => $editId ?? 0,

    ]);

    if ($checkSlug->fetch()) {

        throw new DomainException(
            'This URL key already exists.'
        );

    }


    /* CHECK PARENT CATEGORY */

    if ($parentId !== null) {
        $parentStmt = $pdo->prepare(
            'SELECT id, parent_id, status, deleted_at FROM categories WHERE id = ? FOR UPDATE'
        );
        $seen = [];
        $ancestorId = $parentId;
        while ($ancestorId !== null) {
            if ($ancestorId === $editId || isset($seen[$ancestorId])) {
                throw new DomainException('Select a parent outside this category and its subcategories.');
            }
            $seen[$ancestorId] = true;
            $parentStmt->execute([$ancestorId]);
            $ancestor = $parentStmt->fetch();
            if (!$ancestor || ($ancestorId === $parentId && ($ancestor['deleted_at'] !== null
                || ((int) $ancestor['status'] !== 1 && $parentId !== (int) ($existingCategory['parent_id'] ?? 0))))) {
                throw new DomainException('Selected parent category does not exist or is inactive.');
            }
            $ancestorId = $ancestor['parent_id'] === null ? null : (int) $ancestor['parent_id'];
        }
    }


    /* CATEGORY IMAGE UPLOAD */

    if (
        isset($_FILES['category_image']) &&
        $_FILES['category_image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        $file = $_FILES['category_image'];

        if ($file['error'] !== UPLOAD_ERR_OK) {

            throw new DomainException(
                'Image upload failed.'
            );

        }

        if (
            !is_uploaded_file($file['tmp_name']) ||
            $file['size'] > 5 * 1024 * 1024
        ) {

            throw new DomainException(
                'Invalid image or image exceeds 5 MB.'
            );

        }


        /* VERIFY ACTUAL IMAGE TYPE */

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mimeType = $finfo->file($file['tmp_name']);

        $allowedTypes = [

            'image/jpeg' => 'jpg',

            'image/png' => 'png',

            'image/webp' => 'webp'

        ];

        if (!isset($allowedTypes[$mimeType])) {

            throw new DomainException(
                'Only JPG, PNG and WEBP images are allowed.'
            );

        }

        $imageInfo = getimagesize($file['tmp_name']);

        if (
            $imageInfo === false ||
            $imageInfo[0] > 6000 ||
            $imageInfo[1] > 6000
        ) {

            throw new DomainException(
                'Invalid image or image dimensions exceed 6000 px.'
            );

        }


        /* CREATE UPLOAD DIRECTORY */

        $uploadDirectory = __DIR__ . '/uploads/categories/';

        if (
            !is_dir($uploadDirectory) &&
            !mkdir($uploadDirectory, 0755, true) &&
            !is_dir($uploadDirectory)
        ) {

            throw new RuntimeException(
                'Unable to create upload directory.'
            );

        }


        /* GENERATE UNIQUE IMAGE NAME */

        $extension = $allowedTypes[$mimeType];

        $fileName = bin2hex(random_bytes(16))
                    . '.'
                    . $extension;

        $destination = $uploadDirectory . $fileName;


        /* SAVE IMAGE */

        if (!move_uploaded_file(
            $file['tmp_name'],
            $destination
        )) {

            throw new RuntimeException(
                'Unable to save category image.'
            );

        }

        $uploadedAbsolutePath = $destination;

        $imagePath = 'uploads/categories/' . $fileName;

    }


    /* SAVE CATEGORY */

    $sql = $editId === null ? "

        INSERT INTO categories (

            category_name,

            slug,

            description,

            category_image,

            parent_id,

            status,

            include_in_menu,

            show_products,

            meta_title,

            meta_description,

            created_at

        ) VALUES (

            :category_name,

            :slug,

            :description,

            :category_image,

            :parent_id,

            :status,

            :include_in_menu,

            :show_products,

            :meta_title,

            :meta_description,

            NOW()

        )

    " : "UPDATE categories SET
        category_name = :category_name, slug = :slug, description = :description, category_image = :category_image,
        parent_id = :parent_id, status = :status, include_in_menu = :include_in_menu, show_products = :show_products,
        meta_title = :meta_title, meta_description = :meta_description
        WHERE id = :id";

    $values = [

        'category_name' => $categoryName,

        'slug' => $slug,

        'description' => $description,

        'category_image' => $imagePath,

        'parent_id' => $parentId,

        'status' => (int)$status,

        'include_in_menu' => (int)$includeInMenu,

        'show_products' => (int)$showProducts,

        'meta_title' => $metaTitle,

        'meta_description' => $metaDescription

    ];
    if ($editId !== null) {
        $values['id'] = $editId;
    }
    $pdo->prepare($sql)->execute($values);

    $pdo->commit();


    /* SUCCESS MESSAGE */

    $_SESSION['success'] =

        $editId === null ? 'Category created successfully.' : 'Category updated successfully.';


    /* REDIRECT TO CATEGORIES PAGE */

    header('Location: categories.php');

    exit;


} catch (Throwable $e) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    if (
        $uploadedAbsolutePath &&
        is_file($uploadedAbsolutePath)
    ) {

        unlink($uploadedAbsolutePath);

    }

    error_log($e->getMessage());

    if ($e instanceof DomainException) {

        categoryError($e->getMessage());

    }

    if (
        $e instanceof PDOException &&
        ($e->errorInfo[1] ?? null) === 1062
    ) {

        categoryError('This URL key already exists.');

    }

    categoryError(
        'Unable to save category. Please try again.'
    );

}
