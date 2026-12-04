<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';


/* POST REQUEST VALIDATION */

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


/* VALIDATE COLLECTION ID */

$collectionId = filter_var(

    $_POST['collection_id'] ?? null,

    FILTER_VALIDATE_INT

);

if (!$collectionId || $collectionId <= 0) {

    $_SESSION['error'] = 'Invalid collection ID.';

    header('Location: collections.php');

    exit;

}


try {

    /* SOFT DELETE COLLECTION */

    $stmt = $pdo->prepare("

        UPDATE collections

        SET deleted_at = NOW()

        WHERE id = :id

        AND deleted_at IS NULL

    ");

    $stmt->execute([

        'id' => $collectionId

    ]);

    if ($stmt->rowCount() > 0) {

        $_SESSION['success'] =
            'Collection deleted successfully.';

    } else {

        $_SESSION['error'] =
            'Collection not found or already deleted.';

    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    $_SESSION['error'] =
        'Unable to delete collection. Please try again.';

}

header('Location: collections.php');

exit;