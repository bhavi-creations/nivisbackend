<?php

function adminRecordTypes(): array
{
    return [
        'product' => ['table' => 'products', 'name' => 'Product', 'page' => 'products.php', 'section' => 'Catalog', 'archived' => true],
        'category' => ['table' => 'categories', 'name' => 'Category', 'page' => 'categories.php', 'section' => 'Catalog', 'archived' => true],
        'collection' => ['table' => 'collections', 'name' => 'Collection', 'page' => 'collections.php', 'section' => 'Catalog', 'archived' => true],
        'attribute' => ['table' => 'attributes', 'name' => 'Attribute', 'page' => 'attributes.php', 'section' => 'Catalog', 'archived' => true],
        'coupon' => ['table' => 'coupons', 'name' => 'Coupon', 'page' => 'coupons.php', 'section' => 'Sales'],
        'customer' => [
            'table' => 'customers', 'name' => 'Customer', 'page' => 'customers.php', 'section' => 'Sales',
            'columns' => 'id, full_name, email, phone, address_line, city, state, postcode, gender, date_of_birth,
                customer_group, status, email_verified_at, last_login_at, created_at',
        ],
        'order' => ['table' => 'orders', 'name' => 'Order', 'page' => 'orders.php', 'section' => 'Sales'],
        'page' => ['table' => 'cms_pages', 'name' => 'CMS Page', 'page' => 'pages.php', 'section' => 'Content'],
        'widget' => ['table' => 'widgets', 'name' => 'Widget', 'page' => 'widgets.php', 'section' => 'Content'],
    ];
}

function adminRecordId(mixed $value): int|false
{
    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

function adminRecordFind(PDO $pdo, string $type, int $id, bool $lock = false): ?array
{
    $entity = adminRecordTypes()[$type];
    $fields = $entity['columns'] ?? '*';
    $archived = empty($entity['archived']) ? '' : ' AND deleted_at IS NULL';
    $lockSql = $lock ? ' FOR UPDATE' : '';
    $query = $pdo->prepare("SELECT $fields FROM {$entity['table']} WHERE id = ?$archived$lockSql");
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

function adminRecordEditUrl(string $type, int $id): string
{
    return $type === 'page' ? "new-page.php?id=$id" : "edit-record.php?type=$type&id=$id";
}

function adminOrderPaymentLabel(string $method): string
{
    return match ($method) {
        'cod' => 'Cash on delivery',
        'razorpay' => 'Razorpay',
        default => ucfirst(str_replace('_', ' ', $method)),
    };
}

function adminRecordNotFound(string $backPage = 'dashboard.php'): never
{
    http_response_code(404);
    $adminPageOverride = ['name' => 'Record not found', 'section' => '', 'parent' => $backPage];
    require __DIR__ . '/../header.php';
    ?>
    <section class="container-xl py-4">
        <h1 class="h3">Record not found</h1>
        <a href="<?= headerEscape($backPage) ?>" class="btn btn-outline-secondary">Go back</a>
    </section>
    <?php
    require __DIR__ . '/../footer.php';
    exit;
}
