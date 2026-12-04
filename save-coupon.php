<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/catalog-post.php';
require_once __DIR__ . '/includes/admin-records.php';

requireCatalogPost();
require_once __DIR__ . '/includes/db.php';

function couponSaveDate(array $input, string $field, string $label): ?string
{
    $date = catalogPostText($input, $field, $label, 10);
    if ($date === '') {
        return null;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($parsed === false || $parsed->format('Y-m-d') !== $date || (int) $parsed->format('Y') < 1000) {
        throw new InvalidArgumentException("Enter a valid $label.");
    }
    return $date;
}

$input = $_POST;
$editId = isset($input['id']) ? adminRecordId($input['id']) : null;
if ($editId === false) {
    adminRecordNotFound('coupons.php');
}
$formPage = $editId === null ? 'new-coupon.php' : adminRecordEditUrl('coupon', $editId);

try {
    $code = strtoupper(catalogPostText($input, 'coupon_code', 'coupon code', 50));
    $description = catalogPostText($input, 'description', 'description', 10000);
    if (!preg_match('/^[A-Z0-9_-]+$/D', $code) || $description === '') {
        throw new InvalidArgumentException('Enter a coupon code using letters, numbers, hyphens or underscores, and add a description.');
    }

    $type = catalogPostChoice($input, 'discount_type', 'discount type', [
        'fixed_order', 'percentage_order', 'fixed_product', 'percentage_product', 'buy_x_get_y',
    ]);
    $isBuyGet = $type === 'buy_x_get_y';
    $amount = $isBuyGet ? '0' : catalogPostDecimal($input['discount_amount'] ?? '', 'discount amount');
    if (!$isBuyGet && ((float) $amount <= 0 || (str_starts_with($type, 'percentage_') && (float) $amount > 100))) {
        throw new InvalidArgumentException('Enter a positive discount amount. Percentage discounts can be up to 100%.');
    }
    $status = catalogPostChoice($input, 'status', 'status', ['0', '1']);
    $freeShipping = catalogPostChoice($input, 'free_shipping', 'free shipping setting', ['0', '1'], '0');
    $startDate = couponSaveDate($input, 'start_date', 'start date');
    $endDate = couponSaveDate($input, 'end_date', 'end date');
    if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
        throw new InvalidArgumentException('The end date must be on or after the start date.');
    }
    $minimumAmount = catalogPostDecimal(($input['minimum_purchase_amount'] ?? '') ?: '0', 'minimum purchase amount');
    $minimumQuantity = catalogPostInteger(($input['minimum_purchase_quantity'] ?? '') ?: '0', 'minimum purchase quantity');
    $customerPurchase = catalogPostInteger(($input['customer_purchase'] ?? '') ?: '0', 'minimum previous orders');
    $buyQuantity = $isBuyGet ? catalogPostInteger($input['buy_quantity'] ?? null, 'buy quantity', 1) : null;
    $getQuantity = $isBuyGet ? catalogPostInteger($input['get_quantity'] ?? null, 'reward quantity', 1) : null;
    $rewardProductId = $isBuyGet
        ? catalogPostInteger($input['reward_product_id'] ?? null, 'reward product ID', 1, PHP_INT_MAX) : null;

    $conditions = $input['conditions'] ?? [];
    $customerGroups = $input['customer_groups'] ?? [];
    $customerEmails = $input['customer_emails'] ?? [];
    if (isset($input['customer_email_list'])) {
        $emailList = catalogPostText($input, 'customer_email_list', 'customer email list', 50000);
        $customerEmails = preg_split('/\R/', $emailList, -1, PREG_SPLIT_NO_EMPTY);
        $customerEmails = array_filter(array_map('trim', $customerEmails), 'strlen');
    }
    if (!is_array($conditions) || !is_array($customerGroups) || !is_array($customerEmails)) {
        throw new InvalidArgumentException('Review the coupon conditions and customer restrictions.');
    }
    if (($isBuyGet || str_ends_with($type, '_product')) && $conditions === []) {
        throw new InvalidArgumentException('Add at least one product condition.');
    }

    $pdo->beginTransaction();
    if ($editId !== null && adminRecordFind($pdo, 'coupon', $editId, true) === null) {
        $pdo->rollBack();
        adminRecordNotFound('coupons.php');
    }
    if ($rewardProductId !== null) {
        $checkReward = $pdo->prepare('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL');
        $checkReward->execute([$rewardProductId]);
        if (!$checkReward->fetchColumn()) {
            throw new InvalidArgumentException('Select an existing reward product.');
        }
    }

    $couponValues = [
        $code, $description, $status, $type, $amount, $startDate, $endDate, $freeShipping,
        $minimumAmount, $minimumQuantity, $customerPurchase, $buyQuantity, $getQuantity, $rewardProductId,
    ];
    if ($editId === null) {
        $save = $pdo->prepare('INSERT INTO coupons (
            coupon_code, description, status, discount_type, discount_amount, start_date, end_date, free_shipping,
            minimum_purchase_amount, minimum_purchase_quantity, customer_purchase, buy_quantity, get_quantity, reward_product_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $save->execute($couponValues);
        $couponId = $pdo->lastInsertId();
    } else {
        $save = $pdo->prepare('UPDATE coupons SET
            coupon_code = ?, description = ?, status = ?, discount_type = ?, discount_amount = ?,
            start_date = ?, end_date = ?, free_shipping = ?, minimum_purchase_amount = ?,
            minimum_purchase_quantity = ?, customer_purchase = ?, buy_quantity = ?, get_quantity = ?, reward_product_id = ?
            WHERE id = ?');
        $save->execute([...$couponValues, $editId]);
        $couponId = $editId;

        foreach (['coupon_product_conditions', 'coupon_customer_groups', 'coupon_customer_emails'] as $table) {
            $pdo->prepare("DELETE FROM $table WHERE coupon_id = ?")->execute([$couponId]);
        }
    }

    $saveCondition = $pdo->prepare(
        'INSERT INTO coupon_product_conditions
            (coupon_id, condition_key, condition_operator, condition_value, minimum_quantity) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($conditions as $condition) {
        if (!is_array($condition)) {
            throw new InvalidArgumentException('Enter a valid product condition.');
        }
        $key = catalogPostChoice($condition, 'key', 'condition field', ['product', 'category', 'sku']);
        $operator = catalogPostChoice($condition, 'operator', 'condition operator', ['equals', 'not_equals']);
        $value = catalogPostText($condition, 'value', 'condition value', 255);
        if ($value === '') {
            throw new InvalidArgumentException('Enter a value for each product condition.');
        }
        $quantity = catalogPostInteger($condition['minimum_quantity'] ?? null, 'condition quantity', 1);
        $saveCondition->execute([$couponId, $key, $operator, $value, $quantity]);
    }

    $groupIds = [];
    foreach ($customerGroups as $group) {
        $groupIds[] = catalogPostInteger($group, 'customer group', 1);
    }
    $saveGroup = $pdo->prepare(
        'INSERT INTO coupon_customer_groups (coupon_id, customer_group_id)
         SELECT ?, id FROM customer_groups WHERE id = ?'
    );
    foreach (array_unique($groupIds) as $groupId) {
        $saveGroup->execute([$couponId, $groupId]);
        if ($saveGroup->rowCount() !== 1) {
            throw new InvalidArgumentException('Select an existing customer group.');
        }
    }

    $emails = [];
    foreach ($customerEmails as $email) {
        if (!is_string($email) || strlen(trim($email)) > 254 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter valid customer email addresses.');
        }
        $emails[] = strtolower(trim($email));
    }
    $saveEmail = $pdo->prepare('INSERT INTO coupon_customer_emails (coupon_id, customer_email) VALUES (?, ?)');
    foreach (array_unique($emails) as $email) {
        $saveEmail->execute([$couponId, $email]);
    }

    $pdo->commit();
    catalogReturn('coupons.php', 'success', $editId === null ? 'Coupon saved.' : 'Coupon updated.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof InvalidArgumentException) {
        $message = $e->getMessage();
    } elseif ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
        $message = 'That coupon code is already in use.';
    } else {
        error_log('NIVIS coupon save failed: ' . $e->getMessage());
        $message = 'Could not save the coupon. Try again.';
    }
    catalogReturn($formPage, 'error', $message);
}
