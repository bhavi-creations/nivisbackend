<?php

$adminPages = [
    'dashboard.php' => ['name' => 'Dashboard', 'section' => 'Overview', 'icon' => 'bi-grid-1x2', 'keywords' => 'home analytics'],
    'new-product.php' => ['name' => 'New Product', 'section' => 'Catalog', 'icon' => 'bi-plus-square', 'keywords' => 'add create inventory'],
    'new-coupon.php' => ['name' => 'New Coupon', 'section' => 'Sales', 'icon' => 'bi-plus-circle', 'keywords' => 'add create discount'],
    'products.php' => ['name' => 'Products', 'section' => 'Catalog', 'icon' => 'bi-box-seam', 'keywords' => 'inventory stock price'],
    'categories.php' => ['name' => 'Categories', 'section' => 'Catalog', 'icon' => 'bi-layers', 'keywords' => 'category catalog'],
    'new-category.php' => ['name' => 'New Category', 'section' => 'Catalog', 'icon' => 'bi-plus-circle', 'keywords' => 'add create category', 'parent' => 'categories.php'],
    'collections.php' => ['name' => 'Collections', 'section' => 'Catalog', 'icon' => 'bi-collection', 'keywords' => 'group tags'],
    'attributes.php' => ['name' => 'Attributes', 'section' => 'Catalog', 'icon' => 'bi-sliders', 'keywords' => 'attribute size color'],
    'new-attribute.php' => ['name' => 'New Attribute', 'section' => 'Catalog', 'icon' => 'bi-plus-circle', 'keywords' => 'add create size color', 'parent' => 'attributes.php'],
    'orders.php' => ['name' => 'Orders', 'section' => 'Sales', 'icon' => 'bi-bag-check', 'keywords' => 'purchase sales shipment'],
    'customers.php' => ['name' => 'Customer Signups', 'section' => 'Sales', 'icon' => 'bi-people', 'keywords' => 'customers users buyers website registrations accounts'],
    'coupons.php' => ['name' => 'Coupons', 'section' => 'Sales', 'icon' => 'bi-ticket-perforated', 'keywords' => 'discount offer promotion'],
    'discounts.php' => ['name' => 'Discounts', 'section' => 'Sales', 'icon' => 'bi-percent', 'keywords' => 'product selling price offer promotion'],
    'pages.php' => ['name' => 'CMS Pages', 'section' => 'Content', 'icon' => 'bi-file-earmark-text', 'keywords' => 'cms website content'],
    'new-page.php' => ['name' => 'New Page', 'section' => 'Content', 'icon' => 'bi-file-earmark-plus', 'keywords' => 'add create cms page', 'parent' => 'pages.php'],
    'widgets.php' => ['name' => 'Widgets', 'section' => 'Content', 'icon' => 'bi-grid-3x3-gap', 'keywords' => 'banner slider slideshow'],
    'settings.php' => ['name' => 'Settings', 'section' => 'Store', 'icon' => 'bi-gear', 'keywords' => 'preferences configuration'],
    'change-password.php' => ['name' => 'Change password', 'section' => 'Account', 'icon' => 'bi-key', 'keywords' => 'account sign in login security'],
];

if (is_file(__DIR__ . '/../profile.php')) {
    $adminPages['profile.php'] = ['name' => 'My Profile', 'section' => 'Account', 'icon' => 'bi-person', 'keywords' => 'account user'];
}

if (is_file(__DIR__ . '/../extensions.php')) {
    $adminPages['extensions.php'] = ['name' => 'Extensions', 'section' => 'Store', 'icon' => 'bi-plug', 'keywords' => 'plugins integrations'];
}

$adminSearchPages = $adminPages + [
    'settings.php?tab=store' => ['name' => 'Store Settings', 'icon' => 'bi-shop', 'keywords' => 'store address contact'],
    'settings.php?tab=payment' => ['name' => 'Payment Settings', 'icon' => 'bi-credit-card', 'keywords' => 'payment razorpay cod'],
    'settings.php?tab=shipping' => ['name' => 'Shipping Settings', 'icon' => 'bi-truck', 'keywords' => 'shipping shiprocket delivery'],
    'settings.php?tab=tax' => ['name' => 'Tax Settings', 'icon' => 'bi-receipt', 'keywords' => 'tax gst'],
];
