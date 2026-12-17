<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Default XAMPP MySQL credentials: host=127.0.0.1, user=root, password='', db=pharmstock
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1', 'root', '', 'pharmstock');
$conn->set_charset('utf8mb4');

function e($val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

function ghc($amount): string {
    return 'GH₵ ' . number_format((float)$amount, 2);
}

function add_log(mysqli $conn, string $action, string $details, string $actor = 'System'): void {
    $stmt = $conn->prepare('INSERT INTO audit_logs (action_type, details, actor_name) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $action, $details, $actor);
    $stmt->execute();
}

function has_admin(mysqli $conn): bool {
    $res = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
    return $res && $res->num_rows > 0;
}

function set_flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function require_login(mysqli $conn): array {
    if (!has_admin($conn)) {
        header('Location: setup_admin.php');
        exit;
    }
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    $uid = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare('SELECT id, username, full_name, role, is_active FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // Immediately kick out any employee whose access was revoked (is_active = 0)
    if (!$user || (int)$user['is_active'] !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php?revoked=1');
        exit;
    }

    return $user;
}

function require_admin(array $user): void {
    if ($user['role'] !== 'admin') {
        set_flash('warning', 'Access restricted: Administrator privileges required.');
        header('Location: pos.php');
        exit;
    }
}
