<?php
// JSON API for customers: mark notifications as read
session_start();
require_once 'database.php';
header('Content-Type: application/json');
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    http_response_code(403); echo json_encode(['ok'=>false]); exit();
}
$me = (int)$_SESSION['user_id'];
$in = json_decode(file_get_contents('php://input'), true) ?: [];
if (($in['action'] ?? '') === 'read_all') {
    $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$me]);
    echo json_encode(['ok'=>true]); exit();
}
echo json_encode(['ok'=>false]);
