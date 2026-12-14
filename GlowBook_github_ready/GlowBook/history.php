<?php
// Timeline of one appointment. Allowed: the customer, the assigned staff, or an admin.
session_start();
require_once 'database.php';
header('Content-Type: application/json');
if (empty($_SESSION['user_id'])) { http_response_code(403); echo json_encode(['ok'=>false]); exit(); }

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT * FROM appointments WHERE id = ?");
$st->execute([$id]);
$a = $st->fetch();
$role = $_SESSION['role'];
$allowed = $a && ($role === 'admin' || ($role === 'staff' && (int)$a['staff_id'] === (int)$_SESSION['user_id'])
                  || ($role === 'customer' && (int)$a['user_id'] === (int)$_SESSION['user_id']));
if (!$allowed) { http_response_code(403); echo json_encode(['ok'=>false,'msg'=>'Not allowed']); exit(); }

$q = $pdo->prepare("SELECT h.action, h.details, h.actor_role, h.created_at, u.fullname AS actor
                    FROM appointment_history h LEFT JOIN users u ON u.id = h.actor_id
                    WHERE h.appointment_id = ? ORDER BY h.created_at, h.id");
$q->execute([$id]);
$events = $q->fetchAll();
if (!$events) { // older bookings made before history existed
    $events[] = ['action'=>'created','details'=>'Booked ' . $a['service'],'actor_role'=>'customer','created_at'=>$a['created_at'],'actor'=>null];
}
foreach ($events as &$ev) { $ev['at'] = date('M j, Y · g:i A', strtotime($ev['created_at'])); }
echo json_encode(['ok'=>true,'service'=>$a['service'],'events'=>$events]);
