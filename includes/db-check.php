<?php

function nivisCheckDatabase(PDO $pdo, string $environment): int
{
    $requiredColumns = [
        'admins' => 'id email password_hash',
        'attribute_groups' => 'id group_name',
        'attribute_options' => 'id attribute_id option_label option_value sort_order',
        'attributes' => 'id attribute_name attribute_code group_name attribute_type is_required is_filterable display_on_frontend sort_order deleted_at created_at',
        'categories' => 'id category_name slug description category_image parent_id status include_in_menu show_products sort_order meta_title meta_description deleted_at created_at',
        'cms_pages' => 'id name url_key content meta_title meta_description status created_at',
        'collections' => 'id collection_name code deleted_at created_at',
        'coupon_customer_emails' => 'id coupon_id customer_email',
        'coupon_customer_groups' => 'id coupon_id customer_group_id',
        'coupon_product_conditions' => 'id coupon_id condition_key condition_operator condition_value minimum_quantity',
        'coupons' => 'id coupon_code description status discount_type discount_amount start_date end_date free_shipping minimum_purchase_amount minimum_purchase_quantity customer_purchase used_times buy_quantity get_quantity reward_product_id',
        'customer_groups' => 'id group_name',
        'customer_login_attempts' => 'identifier_hash failures first_failed_at locked_until',
        'customers' => 'id full_name email phone address_line city state postcode password_hash gender date_of_birth customer_group status email_verified_at last_login_at created_at',
        'orders' => 'id order_number customer_name customer_email customer_phone billing_address shipping_address subtotal product_discount coupon_code coupon_discount shipping_amount shipping_discount tax_amount grand_total currency payment_method payment_status shipment_status order_status awb_number courier_name tracking_url customer_note admin_note created_at',
        'order_items' => 'id order_id product_id product_name sku quantity original_price unit_price line_total',
        'product_images' => 'id product_id image_path sort_order is_primary',
        'product_tax_classes' => 'id class_name',
        'products' => 'id product_name sku price discount_percent discount_is_override category_id tax_class_id description url_key meta_title meta_description status visibility manage_stock stock_status quantity no_shipping weight attribute_group_id color size product_type deleted_at',
        'store_settings' => 'id store_name store_description store_phone store_email country address city province postal_code catalog_discount_percent razorpay_enabled cod_enabled shiprocket_enabled shipping_charge free_shipping_enabled free_shipping_minimum show_regular_shipping_charge tax_enabled tax_rate',
        'widgets' => 'id name type status settings sort_order created_at',
    ];

    try {
        $database = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $available = $pdo->query(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
        )->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
    } catch (PDOException) {
        fwrite(STDERR, "Could not read the database schema. Check the database user's grants.\n");
        return 1;
    }

    echo 'Database connected in ' . $environment . ' mode (' . $database . ').' . PHP_EOL;
    $missingTables = [];
    $incompatibleTables = [];
    foreach ($requiredColumns as $table => $columns) {
        if (!isset($available[$table])) {
            $missingTables[] = $table;
            continue;
        }
        $missingColumns = array_diff(explode(' ', $columns), $available[$table]);
        if ($missingColumns) {
            $incompatibleTables[] = $table . ' (' . implode(', ', $missingColumns) . ')';
        }
    }

    if ($missingTables || $incompatibleTables) {
        if ($missingTables) {
            fwrite(STDERR, 'Missing tables: ' . implode(', ', $missingTables) . PHP_EOL);
        }
        if ($incompatibleTables) {
            fwrite(STDERR, 'Existing tables missing required columns: ' . implode(', ', $incompatibleTables) . PHP_EOL);
        }
        return 1;
    }

    try {
        $hasAdmin = adminAccountExists($pdo);
        $hasSettings = (bool) $pdo->query('SELECT 1 FROM store_settings WHERE id = 1')->fetchColumn();
    } catch (PDOException) {
        fwrite(STDERR, "Could not read the admin account or store settings tables. Check the database user's grants.\n");
        return 1;
    }

    $missingExtensions = array_filter(['fileinfo', 'mbstring'], static fn (string $name): bool => !extension_loaded($name));
    $autoload = __DIR__ . '/../dependencies/autoload.php';
    $hasDependencies = is_file($autoload);
    if (!$hasSettings) {
        fwrite(STDERR, "Store settings row is missing. Import the schema to initialize it.\n");
    }
    if ($missingExtensions) {
        fwrite(STDERR, 'Enable PHP extensions: ' . implode(', ', $missingExtensions) . PHP_EOL);
    }
    if (!$hasDependencies) {
        fwrite(STDERR, "Composer dependencies are missing. Install them from composer.lock.\n");
    }
    if (!$hasSettings || $missingExtensions || !$hasDependencies) {
        return 1;
    }

    echo 'Database schema and PHP dependency checks passed.' . PHP_EOL;
    echo $hasAdmin
        ? 'Admin sign-in is ready for existing admin accounts.' . PHP_EOL
        : 'Create an admin with php setup.php email@example.com. Supply the admin password via standard input.' . PHP_EOL;
    return 0;
}
