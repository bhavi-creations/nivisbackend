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


/* ATTRIBUTE ID */

$attributeId = filter_var(

    $_POST['attribute_id'] ?? null,

    FILTER_VALIDATE_INT

);

if (!$attributeId || $attributeId <= 0) {

    $_SESSION['error'] = 'Invalid attribute ID.';

    header('Location: attributes.php');

    exit;

}


try {

    /* SOFT DELETE ATTRIBUTE */

    $stmt = $pdo->prepare("

        UPDATE attributes

        SET deleted_at = NOW()

        WHERE id = :id

        AND deleted_at IS NULL

    ");

    $stmt->execute([

        'id' => $attributeId

    ]);

    if ($stmt->rowCount() > 0) {

        $_SESSION['success'] =
            'Attribute deleted successfully.';

    } else {

        $_SESSION['error'] =
            'Attribute not found or already deleted.';

    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    $_SESSION['error'] =
        'Unable to delete attribute. Please try again.';

}

header('Location: attributes.php');

exit;