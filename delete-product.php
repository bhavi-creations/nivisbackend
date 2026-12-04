<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    exit('Invalid request method.');

}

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

$productId = filter_input(

    INPUT_POST,

    'product_id',

    FILTER_VALIDATE_INT

);

if (!$productId || $productId <= 0) {

    http_response_code(400);

    exit('Invalid product ID.');

}

try {

    $stmt = $pdo->prepare("

        UPDATE products

        SET
            deleted_at = NOW(),
            status = 0

        WHERE id = :id

        AND deleted_at IS NULL

    ");

    $stmt->execute([

        'id' => $productId

    ]);

    if ($stmt->rowCount() === 0) {

        $_SESSION['error'] =
            'Product not found or already deleted.';

    } else {

        $_SESSION['success'] =
            'Product deleted successfully.';

    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $_SESSION['error'] =
        'Unable to delete product. Please try again.';

}

header('Location: products.php');

exit;