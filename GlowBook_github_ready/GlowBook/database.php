<?php
date_default_timezone_set('Asia/Manila');
// Number customers send GCash/Maya payments to (edit this):
$payNumber = '09XX XXX XXXX';
$host = 'localhost';
$dbname = 'glowbook';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Database connection failed. Please try again later.");
}

// In-app notifications (the table is created automatically, no SQL import needed)
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        appointment_id INT NULL,
        title VARCHAR(120) NOT NULL,
        message VARCHAR(300) NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_read (user_id, is_read)
    )");
} catch (PDOException $e) { error_log($e->getMessage()); }

function addNotification(PDO $pdo, int $userId, ?int $apptId, string $title, string $message): bool {
    try {
        $pdo->prepare("INSERT INTO notifications (user_id, appointment_id, title, message) VALUES (?,?,?,?)")
            ->execute([$userId, $apptId, mb_substr($title, 0, 120), mb_substr($message, 0, 300)]);
        return true;
    } catch (PDOException $e) { error_log($e->getMessage()); return false; }
}

// ---- No-show protection + reminders (columns are added automatically) ----
const NO_SHOW_LIMIT = 2;   // after this many missed appointments, "Cash at spa" is switched off
foreach (['no_show' => 'TINYINT(1) NOT NULL DEFAULT 0', 'reminded' => 'TINYINT(1) NOT NULL DEFAULT 0'] as $col => $def) {
    try {
        if (!$pdo->query("SHOW COLUMNS FROM appointments LIKE '$col'")->fetch()) {
            $pdo->exec("ALTER TABLE appointments ADD COLUMN $col $def");
        }
    } catch (PDOException $e) { error_log($e->getMessage()); }
}

function noShowCount(PDO $pdo, int $userId): int {
    try {
        $q = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND no_show = 1");
        $q->execute([$userId]);
        return (int)$q->fetchColumn();
    } catch (PDOException $e) { error_log($e->getMessage()); return 0; }
}

// Reminder for confirmed bookings starting within the next 24 hours (sent once, when the customer opens the site)
function sendDueReminders(PDO $pdo, int $userId): void {
    try {
        $q = $pdo->prepare("SELECT a.id, a.service, a.appt_date, a.appt_time, a.payment_method, s.fullname AS staff_name
                            FROM appointments a LEFT JOIN users s ON s.id = a.staff_id
                            WHERE a.user_id = ? AND a.status = 'confirmed' AND a.reminded = 0 AND a.appt_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 1 DAY");
        $q->execute([$userId]);
        foreach ($q->fetchAll() as $a) {
            $start = strtotime($a['appt_date'] . ' ' . $a['appt_time']);
            if ($start <= time() || $start > time() + 86400) continue;
            $day = $a['appt_date'] === date('Y-m-d') ? 'today' : 'tomorrow';
            $msg = "Reminder: your {$a['service']} is $day at " . date('g:i A', $start)
                 . ($a['staff_name'] ? " with {$a['staff_name']}." : '.')
                 . ($a['payment_method'] === 'cash' ? " Your therapist's time is reserved for you. Please arrive on time, or cancel early if you can't make it." : '');
            addNotification($pdo, $userId, (int)$a['id'], 'Appointment reminder', $msg);
            $pdo->prepare("UPDATE appointments SET reminded = 1 WHERE id = ?")->execute([$a['id']]);
        }
    } catch (PDOException $e) { error_log($e->getMessage()); }
}

// Shared helper: safe HTML output
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// Shared helper: initials for avatar (safe for empty/multibyte names)
function initials($name) {
    $out = '';
    foreach (preg_split('/\s+/', trim($name)) as $w) {
        if ($w !== '') $out .= mb_strtoupper(mb_substr($w, 0, 1));
    }
    return mb_substr($out, 0, 2);
}

// ---------- shared helpers ----------
function logHistory(PDO $pdo, int $apptId, ?int $actorId, string $role, string $action, string $details = ''): void {
    try {
        $pdo->prepare("INSERT INTO appointment_history (appointment_id, actor_id, actor_role, action, details) VALUES (?,?,?,?,?)")
            ->execute([$apptId, $actorId, $role, $action, mb_substr($details, 0, 300)]);
    } catch (PDOException $e) { error_log($e->getMessage()); }
}

function statusLabel(array $a): string {
    if ($a['status'] === 'cancelled' && !empty($a['no_show'])) return 'No-show';
    if ($a['status'] === 'cancelled') return !empty($a['decline_reason']) ? 'Declined' : 'Cancelled';
    if ($a['status'] === 'confirmed') return 'Booked';
    return ucfirst($a['status']);
}

// Approved staff who are NOT busy during [date time, + duration]. $excludeId = appointment being rescheduled.
function availableStaff(PDO $pdo, string $date, string $time, int $mins, string $gender, ?int $excludeId = null): array {
    $sql = "SELECT id, fullname, gender FROM users WHERE role='staff' AND approved = 1";
    $params = [];
    if (in_array($gender, ['female','male'], true)) { $sql .= " AND gender = ?"; $params[] = $gender; }
    $st = $pdo->prepare($sql . " ORDER BY fullname");
    $st->execute($params);
    $start = strtotime("$date $time"); $end = $start + $mins * 60;
    $busyQ = $pdo->prepare("SELECT appt_time, duration FROM appointments
                            WHERE staff_id = ? AND appt_date = ? AND status IN ('pending','confirmed') AND id <> ?");
    $free = [];
    foreach ($st->fetchAll() as $s) {
        $busyQ->execute([$s['id'], $date, (int)$excludeId]);
        $isBusy = false;
        foreach ($busyQ->fetchAll() as $b) {
            $bs = strtotime("$date {$b['appt_time']}"); $be = $bs + ((int)$b['duration']) * 60;
            if ($start < $be && $end > $bs) { $isBusy = true; break; }
        }
        if (!$isBusy) $free[] = ['id'=>(int)$s['id'], 'name'=>$s['fullname'], 'gender'=>$s['gender']];
    }
    return $free;
}

function validSlot(string $date, string $time, int $mins): ?string {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date || $date < date('Y-m-d')) return 'Please choose a valid future date';
    if (!preg_match('/^([01]\d|2[0-3]):(00|30)$/', $time)) return 'Invalid time';
    [$h, $m] = array_map('intval', explode(':', $time));
    if ($h < 9 || $h * 60 + $m + $mins > 18 * 60) return 'We are open 9:00 AM – 6:00 PM. Please pick an earlier time.';
    if ($date === date('Y-m-d') && $h * 60 + $m <= (int)date('G') * 60 + (int)date('i')) return 'That time has already passed.';
    return null;
}