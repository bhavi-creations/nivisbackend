<?php

require_once __DIR__ . '/includes/admin-session.php';

header('Location: ' . (empty($_SESSION['admin_id']) ? 'login.php' : 'dashboard.php'));
exit;
