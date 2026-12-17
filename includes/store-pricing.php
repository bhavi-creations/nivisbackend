<?php

const NIVIS_DEFAULT_PRODUCT_DISCOUNT = '10.00';

function storeCatalogDiscount(PDO $pdo, bool $lock = false): ?string
{
    $query = 'SELECT catalog_discount_percent FROM store_settings WHERE id = 1';
    $discount = $pdo->query($query . ($lock ? ' FOR UPDATE' : ''))->fetchColumn();
    if ($discount === false) {
        throw new RuntimeException('Store settings are missing.');
    }
    return $discount;
}

function storePaise(string|float|int|null $value): int
{
    return (int) round((float) $value * 100);
}

function storeMoney(int $paise, string $currency = 'INR'): string
{
    $prefix = $currency === 'INR' ? '₹' : $currency . ' ';
    return $prefix . number_format($paise / 100, 2);
}

function productSellingPrice(int $original, int $discountHundredths): int
{
    return intdiv($original * (10000 - $discountHundredths) + 5000, 10000);
}

function storePercent(int $hundredths): string
{
    return rtrim(rtrim(number_format($hundredths / 100, 2, '.', ''), '0'), '.') . '%';
}

function storeShippingPrice(int $subtotal, int $regular, int $minimum, bool $freeShipping): int
{
    return $freeShipping && $subtotal > $minimum ? 0 : $regular;
}
