<?php
// JSON API for staff: accept / decline / complete / mark paid (only THEIR OWN appointments)
session_start();
require_once 'database.php';
header('Content-Type: application/json');
function out($a) { echo json_encode($a); exit(); }

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'staff') {
    http_response_code(403); out(['ok'=>false,'msg'=>'Not allowed']);
}
$me = (int)$_SESSION['user_id'];
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$id = (int)($in['id'] ?? 0);
$action = $in['action'] ?? '';

$st = $pdo->prepare("SELECT * FROM appointments WHERE id = ? AND staff_id = ?");
$st->execute([$id, $me]);
$a = $st->fetch();
if (!$a) out(['ok'=>false,'msg'=>'Appointment not found']);

$notified = false;
switch ($action) {
    case 'accept':
        if ($a['status'] !== 'pending') out(['ok'=>false,'msg'=>'This booking is no longer pending.']);
        // AVAILABILITY CHECK: is the therapist free at that time? (no other accepted booking overlapping)
        $q = $pdo->prepare("SELECT service, appt_time, duration FROM appointments
                            WHERE staff_id = ? AND appt_date = ? AND status = 'confirmed' AND id <> ?");
        $q->execute([$me, $a['appt_date'], $id]);
        $s0 = strtotime($a['appt_date'] . ' ' . $a['appt_time']); $e0 = $s0 + ((int)$a['duration']) * 60;
        foreach ($q->fetchAll() as $o) {
            $os = strtotime($a['appt_date'] . ' ' . $o['appt_time']); $oe = $os + ((int)$o['duration']) * 60;
            if ($s0 < $oe && $e0 > $os) {
                out(['ok'=>false,'msg'=>"You are not free at that time. You already accepted {$o['service']} at " . date('g:i A', $os) . '.']);
            }
        }
        $pdo->prepare("UPDATE appointments SET status='confirmed' WHERE id=?")->execute([$id]);
        // notify the customer inside their dashboard (a problem here must never block the accept)
        try {
            $when = date('M j, Y', strtotime($a['appt_date'])) . ' at ' . date('g:i A', strtotime($a['appt_date'] . ' ' . $a['appt_time']));
            $who  = $_SESSION['fullname'] ?? 'your therapist';
            $notified = addNotification($pdo, (int)$a['user_id'], $id, 'Booking approved',
                "Your {$a['service']} on $when was approved by $who. See you at the spa!");
        } catch (Throwable $e) { error_log($e->getMessage()); }
        logHistory($pdo, $id, $me, 'staff', 'accepted', 'Therapist confirmed they are available · ' . ($notified ? 'Customer notified' : 'Notification could not be saved'));
        break;

    case 'decline':
        if (!in_array($a['status'], ['pending','confirmed'], true)) out(['ok'=>false,'msg'=>'This booking can no longer be declined.']);
        $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 200);
        if ($reason === '') $reason = 'Declined by therapist';
        $pdo->prepare("UPDATE appointments SET status='cancelled', decline_reason=? WHERE id=?")->execute([$reason, $id]);
        logHistory($pdo, $id, $me, 'staff', 'declined', $reason);
        break;

    case 'complete':
        if ($a['status'] !== 'confirmed') out(['ok'=>false,'msg'=>'Accept the booking first.']);
        $pdo->prepare("UPDATE appointments SET status='completed', payment_status = IF(payment_method='cash','paid',payment_status) WHERE id=?")->execute([$id]);
        logHistory($pdo, $id, $me, 'staff', 'completed', 'Service finished');
        break;

    case 'noshow':
        if ($a['status'] !== 'confirmed') out(['ok'=>false,'msg'=>'Only a booked appointment can be marked as no-show.']);
        $start = strtotime($a['appt_date'] . ' ' . $a['appt_time']);
        if ($start > time()) out(['ok'=>false,'msg'=>'You can only mark a no-show after the appointment time has started.']);
        $pdo->prepare("UPDATE appointments SET status='cancelled', no_show=1, decline_reason='Customer did not show up' WHERE id=?")->execute([$id]);
        logHistory($pdo, $id, $me, 'staff', 'no_show', 'Customer did not show up');
        try {
            $n = noShowCount($pdo, (int)$a['user_id']);
            $when = date('M j, Y', $start) . ' at ' . date('g:i A', $start);
            $note = $n >= NO_SHOW_LIMIT
                ? "You have missed $n appointments, so Cash at spa is now turned off. Please pay by GCash or Maya for your next bookings."
                : "You have $n missed appointment" . ($n > 1 ? 's' : '') . ". After " . NO_SHOW_LIMIT . ", you will need to pay by GCash or Maya in advance.";
            addNotification($pdo, (int)$a['user_id'], $id, 'Missed appointment', "You did not show up for your {$a['service']} on $when. $note");
        } catch (Throwable $e) { error_log($e->getMessage()); }
        break;

    case 'paid':
        if ($a['status'] === 'cancelled') out(['ok'=>false,'msg'=>'This booking was cancelled.']);
        $pdo->prepare("UPDATE appointments SET payment_status='paid' WHERE id=?")->execute([$id]);
        logHistory($pdo, $id, $me, 'staff', 'paid', 'Payment marked as received');
        break;

    default:
        out(['ok'=>false,'msg'=>'Unknown action']);
}
out(['ok'=>true, 'notified'=>$notified]);
