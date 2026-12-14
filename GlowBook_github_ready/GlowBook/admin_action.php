<?php
// JSON API for admin: mark done, reschedule, decline, payment, staff approval
session_start();
require_once 'database.php';
header('Content-Type: application/json');
function out($a) { echo json_encode($a); exit(); }

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403); out(['ok'=>false,'msg'=>'Not allowed']);
}
$me = (int)$_SESSION['user_id'];
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $in['action'] ?? '';
$id = (int)($in['id'] ?? 0);

// ----- staff approval -----
if ($action === 'approve_staff') {
    $pdo->prepare("UPDATE users SET approved = 1 WHERE id = ? AND role = 'staff'")->execute([$id]);
    out(['ok'=>true]);
}
if ($action === 'reject_staff') {
    $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'staff' AND approved = 0")->execute([$id]);
    out(['ok'=>true]);
}

// ----- appointment actions -----
$st = $pdo->prepare("SELECT * FROM appointments WHERE id = ?");
$st->execute([$id]);
$a = $st->fetch();
if (!$a) out(['ok'=>false,'msg'=>'Appointment not found']);
$active = in_array($a['status'], ['pending','confirmed'], true);

switch ($action) {
    case 'done':
        if (!$active) out(['ok'=>false,'msg'=>'Only pending or accepted bookings can be marked done.']);
        $pdo->prepare("UPDATE appointments SET status='completed', payment_status = IF(payment_method='cash','paid',payment_status) WHERE id=?")->execute([$id]);
        logHistory($pdo, $id, $me, 'admin', 'completed', 'Marked as done by admin');
        break;

    case 'decline':
        if (!$active) out(['ok'=>false,'msg'=>'This booking can no longer be declined.']);
        $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 200);
        if ($reason === '') $reason = 'Declined by admin';
        $pdo->prepare("UPDATE appointments SET status='cancelled', decline_reason=? WHERE id=?")->execute([$reason, $id]);
        logHistory($pdo, $id, $me, 'admin', 'declined', $reason);
        break;

    case 'paid':
        if ($a['status'] === 'cancelled') out(['ok'=>false,'msg'=>'This booking was cancelled.']);
        $pdo->prepare("UPDATE appointments SET payment_status='paid' WHERE id=?")->execute([$id]);
        logHistory($pdo, $id, $me, 'admin', 'paid', 'Payment marked as received');
        break;

    case 'reschedule':
        if (!$active) out(['ok'=>false,'msg'=>'Only pending or accepted bookings can be rescheduled.']);
        $date = $in['date'] ?? ''; $time = $in['time'] ?? '';
        $mins = (int)$a['duration'];
        if ($err = validSlot($date, $time, $mins)) out(['ok'=>false,'msg'=>$err]);

        $newStaff = (int)($in['staff_id'] ?? 0) ?: (int)$a['staff_id'];
        $free = availableStaff($pdo, $date, $time, $mins, 'any', $id);
        $pick = null;
        foreach ($free as $f) if ($f['id'] === $newStaff) $pick = $f;
        if (!$pick) out(['ok'=>false,'msg'=>'That therapist is not free at the new time. Choose another time or therapist.']);

        $oldTxt = date('M j, g:i A', strtotime($a['appt_date'] . ' ' . $a['appt_time']));
        $newTxt = date('M j, g:i A', strtotime("$date $time"));
        // goes back to Pending so the therapist confirms they are available at the NEW time
        $pdo->prepare("UPDATE appointments SET appt_date=?, appt_time=?, staff_id=?, status='pending' WHERE id=?")
            ->execute([$date, $time, $pick['id'], $id]);
        logHistory($pdo, $id, $me, 'admin', 'rescheduled', "$oldTxt → $newTxt with {$pick['name']} (therapist must accept again)");
        break;

    default:
        out(['ok'=>false,'msg'=>'Unknown action']);
}
out(['ok'=>true]);
