<?php
// JSON API for customers: list available staff, book, cancel
session_start();
require_once 'database.php';
header('Content-Type: application/json');

function out($a) { echo json_encode($a); exit(); }

if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    http_response_code(403); out(['ok'=>false,'msg'=>'Not allowed']);
}

// Prices/durations are decided by the SERVER, never trusted from the browser
$services = [
  'Full Body Massage'   => [500, '60 mins'],
  'Facial Treatment'    => [350, '45 mins'],
  'Foot Spa'            => [250, '30 mins'],
  'Manicure & Pedicure' => [300, '40 mins'],
  'Body Scrub'          => [400, '50 mins'],
  'Aromatherapy'        => [450, '55 mins'],
];

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $in['action'] ?? '';

if ($action === 'cancel') {
    $pdo->prepare("UPDATE appointments SET status='cancelled' WHERE id=? AND user_id=? AND status IN ('pending','confirmed')")
        ->execute([(int)($in['id'] ?? 0), $_SESSION['user_id']]);
    logHistory($pdo, (int)($in['id'] ?? 0), (int)$_SESSION['user_id'], 'customer', 'cancelled', 'Customer cancelled the appointment');
    out(['ok'=>true]);
}

// One main service + optional add-ons. Price and time are summed on the SERVER.
$names = $in['services'] ?? ($in['service'] ?? []);
if (!is_array($names)) $names = [$names];
$names = array_values(array_unique(array_map('strval', $names)));
if (!$names) out(['ok'=>false,'msg'=>'Please choose a service']);
$price = 0; $mins = 0;
foreach ($names as $n) {
    if (!isset($services[$n])) out(['ok'=>false,'msg'=>'Unknown service']);
    $price += $services[$n][0];
    $mins  += (int)$services[$n][1];
}
$service  = implode(' + ', $names);     // e.g. "Facial Treatment + Foot Spa"
$duration = $mins . ' mins';
$date = $in['date'] ?? '';
$time = $in['time'] ?? '';
$gender = in_array($in['gender'] ?? 'any', ['any','female','male'], true) ? $in['gender'] : 'any';

if ($err = validSlot($date, $time, $mins)) out(['ok'=>false,'msg'=>$err]);

if ($action === 'staff') {
    out(['ok'=>true, 'staff'=>availableStaff($pdo, $date, $time, $mins, $gender)]);
}

if ($action === 'book') {
    $staffId = (int)($in['staff_id'] ?? 0);
    $notes = mb_substr(trim((string)($in['notes'] ?? '')), 0, 300);
    $method = in_array($in['payment_method'] ?? 'cash', ['cash','gcash','maya'], true) ? $in['payment_method'] : 'cash';
    $ref = trim((string)($in['payment_ref'] ?? ''));

    if ($method !== 'cash' && !preg_match('/^[A-Za-z0-9]{6,30}$/', $ref)) {
        out(['ok'=>false,'msg'=>'Please enter your ' . strtoupper($method) . ' reference number (letters/numbers, at least 6).']);
    }
    if ($method === 'cash' && noShowCount($pdo, (int)$_SESSION['user_id']) >= NO_SHOW_LIMIT) {
        out(['ok'=>false,'msg'=>'Cash at spa is turned off because of missed appointments. Please pay with GCash or Maya.']);
    }
    if ($method === 'cash') $ref = null;

    // customer can't book two things at the same time
    $dup = $pdo->prepare("SELECT appt_time, duration FROM appointments WHERE user_id=? AND appt_date=? AND status IN ('pending','confirmed')");
    $dup->execute([$_SESSION['user_id'], $date]);
    $s0 = strtotime("$date $time"); $e0 = $s0 + $mins * 60;
    foreach ($dup->fetchAll() as $b) {
        $bs = strtotime("$date {$b['appt_time']}"); $be = $bs + ((int)$b['duration']) * 60;
        if ($s0 < $be && $e0 > $bs) out(['ok'=>false,'msg'=>'You already have an appointment at that time.']);
    }

    $free = availableStaff($pdo, $date, $time, $mins, $gender);
    if (!$free) out(['ok'=>false,'msg'=>'No therapist is available at that time. Please pick another time.']);

    $chosen = null;
    if ($staffId > 0) {
        foreach ($free as $f) if ($f['id'] === $staffId) $chosen = $f;
        if (!$chosen) out(['ok'=>false,'msg'=>'That therapist was just booked. Please choose another.']);
    } else {
        $chosen = $free[array_rand($free)];
    }

    $pdo->prepare("INSERT INTO appointments
        (user_id, service, price, duration, appt_date, appt_time, staff_id, gender_pref, notes, payment_method, payment_ref, payment_status)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$_SESSION['user_id'], $service, $price, $duration, $date, $time, $chosen['id'], $gender,
                   $notes === '' ? null : $notes, $method, $ref, $method === 'cash' ? 'unpaid' : 'for_verification']);

    $newId = (int)$pdo->lastInsertId();
    logHistory($pdo, $newId, (int)$_SESSION['user_id'], 'customer', 'created',
        "Booked $service for $date " . date('g:i A', strtotime($time)) . " with {$chosen['name']} · " . strtoupper($method));
    out(['ok'=>true, 'id'=>$newId, 'price'=>$price, 'duration'=>$duration,
         'staff'=>$chosen['name'], 'payment_method'=>$method]);
}

out(['ok'=>false,'msg'=>'Unknown action']);