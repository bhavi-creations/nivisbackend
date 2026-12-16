<?php

require_once __DIR__ . '/includes/admin-auth.php';
require __DIR__ . '/includes/admin-pages.php';

$adminRoute = basename($_SERVER['SCRIPT_NAME'] ?? '');
$adminPage = $adminPageOverride ?? $adminPages[$adminRoute] ?? ['name' => 'Admin', 'section' => ''];
$headerAdminName = trim((string) ($_SESSION['admin_name'] ?? '')) ?: 'NIVIS Admin';
$headerAdminEmail = trim((string) ($_SESSION['admin_email'] ?? ''));
$headerInitial = mb_strtoupper(mb_substr($headerAdminName, 0, 1, 'UTF-8'), 'UTF-8');

if (empty($_SESSION['logout_csrf'])) {
    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
}

function headerEscape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= headerEscape($adminPage['name']); ?> | NIVIS Admin</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <?php if ($adminRoute !== 'dashboard.php'): ?>
        <link rel="stylesheet" href="assets/vendor/bootstrap-5.3.3.min.css">
    <?php endif; ?>
    <?php if ($adminRoute === 'new-product.php'): ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.snow.css">
        <script defer src="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.js"></script>
        <script defer src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
    <?php endif; ?>
    <?php if ($adminRoute !== 'dashboard.php'): ?>
        <link rel="stylesheet" href="assets/style.css?v=<?= (int) filemtime(__DIR__ . '/assets/style.css') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/admin.css?v=<?= (int) filemtime(__DIR__ . '/assets/admin.css') ?>">
    <?php if (!empty($loadStorePricing)): ?>
        <script defer src="assets/store-pricing.js"></script>
    <?php endif; ?>
    <?php if ($adminRoute !== 'dashboard.php'): ?>
        <script defer src="assets/vendor/bootstrap-5.3.3.bundle.min.js"></script>
    <?php endif; ?>
    <script defer src="assets/admin-layout.js"></script>
</head>
<body class="admin-layout">
    <a class="admin-skip-link" href="#adminMainContent">Skip to content</a>

    <header class="header-section">
        <div class="header-section-wrapper">
            <button type="button" class="header-section-toggle" id="newAdminSidebarToggle"
                    aria-label="Open menu" aria-controls="newAdminSidebar" aria-expanded="false">
                <span class="header-section-menu-icon" aria-hidden="true"></span>
            </button>

            <div class="header-section-center" role="search" aria-label="Admin pages">
                <div class="header-section-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="headerGlobalSearch" placeholder="Search pages"
                           autocomplete="off" aria-label="Search admin pages" aria-controls="headerSearchResults">
                    <kbd class="header-section-shortcut" id="headerSearchShortcut" aria-hidden="true">Ctrl K</kbd>
                    <button type="button" class="header-section-clear" id="headerSearchClear"
                            aria-label="Clear search" hidden>&times;</button>
                </div>
                <div class="header-section-results" id="headerSearchResults"
                     data-pages="<?= headerEscape(json_encode($adminSearchPages)); ?>" hidden></div>
                <span class="header-section-search-status" role="status" id="headerSearchStatus"></span>
            </div>

            <details class="header-section-account">
                <summary class="header-section-profile" aria-label="Admin account menu">
                    <span class="header-section-avatar" aria-hidden="true"><?= headerEscape($headerInitial); ?></span>
                    <span class="header-section-profile-name"><?= headerEscape($headerAdminName); ?></span>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </summary>
                <div class="header-section-dropdown">
                    <div class="header-section-user">
                        <span class="header-section-avatar" aria-hidden="true"><?= headerEscape($headerInitial); ?></span>
                        <div class="header-section-user-info">
                            <strong><?= headerEscape($headerAdminName); ?></strong>
                            <?php if ($headerAdminEmail !== ''): ?>
                                <small><?= headerEscape($headerAdminEmail); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (isset($adminPages['profile.php'])): ?>
                        <a class="header-section-account-link" href="profile.php">
                            <i class="bi bi-person" aria-hidden="true"></i> My Profile
                        </a>
                    <?php endif; ?>
                    <a class="header-section-account-link" href="settings.php">
                        <i class="bi bi-gear" aria-hidden="true"></i> Settings
                    </a>
                    <a class="header-section-account-link" href="change-password.php"
                       <?= $adminRoute === 'change-password.php' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-key" aria-hidden="true"></i> Change password
                    </a>
                    <form action="logout.php" method="post" class="header-section-logout-form">
                        <input type="hidden" name="csrf_token" value="<?= headerEscape($_SESSION['logout_csrf']); ?>">
                        <button type="submit" class="header-section-account-link header-section-logout">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Logout
                        </button>
                    </form>
                </div>
            </details>
        </div>
    </header>

    <?php require __DIR__ . '/sidebar.php'; ?>

    <main class="new-admin-main-content" id="adminMainContent" tabindex="-1">
