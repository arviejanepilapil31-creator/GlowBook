<?php
session_start();
require_once 'database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: register.php"); exit(); }

$fullname = trim($_POST['fullname'] ?? '');
$email    = trim($_POST['email'] ?? '');
$phone    = trim($_POST['phone'] ?? '');
$password = $_POST['password'] ?? '';
$confirm  = $_POST['confirm_password'] ?? '';
$type     = ($_POST['account_type'] ?? 'customer') === 'staff' ? 'staff' : 'customer';   // admin can NEVER be self-registered
$gender   = $_POST['gender'] ?? '';

function back($msg) { $t = (($_POST['account_type'] ?? '') === 'staff') ? 'staff' : 'customer'; header("Location: register.php?type=" . $t . "&error=" . urlencode($msg)); exit(); }

if ($fullname === '' || $email === '' || $password === '' || $phone === '') back("All fields are required!");
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) back("Please enter a valid email address!");
if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) back("Please enter a valid mobile number!");
if ($password !== $confirm) back("Passwords do not match!");
if (strlen($password) < 8) back("Password must be at least 8 characters!");
if ($type === 'staff' && !in_array($gender, ['female','male'], true)) back("Please tell us if you are a girl or a boy therapist.");
if ($type === 'customer') $gender = null;

$stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
$stmt->execute([$email]);
if ($stmt->fetch()) back("Email already registered! Please login.");

try {
    // staff must be approved by an admin before they can log in
    $approved = $type === 'staff' ? 0 : 1;
    $pdo->prepare("INSERT INTO users (fullname, email, password, role, gender, phone, approved) VALUES (?,?,?,?,?,?,?)")
        ->execute([$fullname, $email, password_hash($password, PASSWORD_DEFAULT), $type, $gender, $phone, $approved]);

    if ($type === 'staff') { header("Location: index.php?notice=staff_pending"); exit(); }

    session_regenerate_id(true);
    $_SESSION['user_id']  = $pdo->lastInsertId();
    $_SESSION['fullname'] = $fullname;
    $_SESSION['email']    = $email;
    $_SESSION['role']     = 'customer';
    header("Location: customer_dashboard.php?success=register&name=" . urlencode($fullname) . "&role=Customer");
} catch (PDOException $e) {
    error_log($e->getMessage());
    back("Registration failed! Please try again.");
}
exit();
