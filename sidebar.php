<?php

if (!isset($adminPage)) {
    http_response_code(404);
    return;
}

$sidebarMenus = [
    'Overview' => ['dashboard.php'],
    'Catalog' => ['products.php', 'categories.php', 'collections.php', 'attributes.php'],
    'Sales' => ['orders.php', 'customers.php', 'coupons.php', 'discounts.php'],
    'Content' => ['pages.php', 'widgets.php'],
    'Store' => ['settings.php', 'extensions.php'],
    'Quick links' => ['new-product.php', 'new-coupon.php'],
];

$sidebarActiveRoute = $adminPage['parent'] ?? $adminRoute;
?>
<aside class="new-admin-sidebar" id="newAdminSidebar" aria-labelledby="adminSidebarTitle">
    <div class="new-admin-sidebar-header">
        <a href="dashboard.php" class="new-admin-sidebar-brand" id="adminSidebarTitle">
            <span class="new-admin-sidebar-brand-icon" aria-hidden="true">N</span>
            <span class="new-admin-sidebar-brand-label">
                <strong>NIVIS</strong>
                <small>Store Admin</small>
            </span>
        </a>

        <button type="button" class="new-admin-sidebar-close" id="newAdminSidebarClose"
                aria-label="Close menu">&times;</button>
    </div>

    <nav class="new-admin-sidebar-navigation" aria-label="Admin pages">
        <?php foreach ($sidebarMenus as $section => $routes): ?>
            <div class="new-admin-sidebar-group">
                <div class="new-admin-sidebar-heading"><?= headerEscape($section); ?></div>
                <ul class="new-admin-sidebar-list">
                    <?php foreach ($routes as $route): ?>
                        <?php
                        if (!isset($adminPages[$route])) {
                            continue;
                        }

                        $menu = $adminPages[$route];
                        $isActive = $sidebarActiveRoute === $route;
                        $ariaCurrent = $adminRoute === $route ? 'page' : 'location';
                        ?>
                        <li>
                            <a href="<?= headerEscape($route); ?>"
                               class="new-admin-sidebar-link<?= $isActive ? ' active' : ''; ?>"
                               <?php if ($isActive): ?>aria-current="<?= $ariaCurrent; ?>"<?php endif; ?>>
                                <i class="bi <?= headerEscape($menu['icon']); ?> new-admin-sidebar-icon" aria-hidden="true"></i>
                                <span><?= headerEscape($menu['name']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </nav>
</aside>

<div class="new-admin-sidebar-overlay" id="newAdminSidebarOverlay" aria-hidden="true" hidden></div>
