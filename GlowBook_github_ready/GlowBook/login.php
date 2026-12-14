<?php
session_start();
require_once 'database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: index.php"); exit(); }

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

$stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user) { header("Location: index.php?error=notfound"); exit(); }

// Supports new bcrypt hashes AND old MD5 hashes (auto-upgrades on login)
$ok = false;
if (password_verify($password, $user['password'])) {
    $ok = true;
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
} elseif (strlen($user['password']) === 32 && hash_equals($user['password'], md5($password))) {
    $ok = true;
    $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
        ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
}

if (!$ok) { header("Location: index.php?error=badpass"); exit(); }

if ((int)($user['approved'] ?? 1) === 0) { header("Location: index.php?error=approval"); exit(); }

session_regenerate_id(true);
$_SESSION['user_id']  = $user['id'];
$_SESSION['fullname'] = $user['fullname'];
$_SESSION['email']    = $user['email'];
$_SESSION['role']     = $user['role'];

$roleLabel = ucfirst($user['role']);
$page = ['admin' => 'admin_dashboard.php', 'staff' => 'staff_dashboard.php'][$user['role']] ?? 'customer_dashboard.php';
header("Location: $page?success=login&name=" . urlencode($user['fullname']) . "&role=$roleLabel");
exit();
