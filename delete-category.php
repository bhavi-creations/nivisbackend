<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';


/* REQUEST METHOD */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    exit('Invalid request method.');

}


/* CSRF VALIDATION */

$sessionToken = $_SESSION['csrf_token'] ?? '';

$requestToken = $_POST['csrf_token'] ?? '';

if (

    !is_string($requestToken) ||

    empty($sessionToken) ||

    !hash_equals($sessionToken, $requestToken)

) {

    http_response_code(403);

    exit('Invalid security token.');

}


/* CATEGORY ID VALIDATION */

$categoryId = filter_input(

    INPUT_POST,

    'category_id',

    FILTER_VALIDATE_INT

);

if (!$categoryId || $categoryId <= 0) {

    http_response_code(400);

    exit('Invalid category ID.');

}


try {

    $pdo->beginTransaction();


    /* CHECK CATEGORY */

    $checkStmt = $pdo->prepare("

        SELECT id

        FROM categories

        WHERE id = :id

        AND deleted_at IS NULL

        FOR UPDATE

    ");

    $checkStmt->execute([

        'id' => $categoryId

    ]);

    if (!$checkStmt->fetch()) {

        $pdo->rollBack();

        $_SESSION['error'] = 'Category not found.';

        header('Location: categories.php');

        exit;

    }


    /* CHECK SUBCATEGORIES */

    $childStmt = $pdo->prepare("

        SELECT COUNT(*)

        FROM categories

        WHERE parent_id = :id

        AND deleted_at IS NULL

    ");

    $childStmt->execute([

        'id' => $categoryId

    ]);

    if ((int) $childStmt->fetchColumn() > 0) {

        $pdo->rollBack();

        $_SESSION['error'] =

            'Please move or remove the subcategories first.';

        header('Location: categories.php');

        exit;

    }


    /* SOFT DELETE CATEGORY */

    $stmt = $pdo->prepare("

        UPDATE categories

        SET

            status = 0,

            include_in_menu = 0,

            deleted_at = NOW()

        WHERE id = :id

        AND deleted_at IS NULL

    ");

    $stmt->execute([

        'id' => $categoryId

    ]);

    $pdo->commit();

    $_SESSION['success'] =

        'Category deleted successfully.';


} catch (PDOException $e) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log($e->getMessage());

    $_SESSION['error'] =

        'Unable to delete category. Please try again.';

}

header('Location: categories.php');

exit;