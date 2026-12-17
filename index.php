<?php
require_once 'db.php';

if (!has_admin($conn)) {
    header('Location: setup_admin.php');
    exit;
}

if (!empty($_SESSION['user_id'])) {
    $user = require_login($conn);
    header('Location: ' . ($user['role'] === 'admin' ? 'dashboard.php' : 'pos.php'));
    exit;
}

header('Location: login.php');
exit;
