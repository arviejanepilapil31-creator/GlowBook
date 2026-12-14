<?php
session_start();
require_once 'database.php';
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit();
}

function out($a) { header('Content-Type: application/json'); echo json_encode($a); exit(); }

// ---------- AJAX: appointment history (admin may open any booking) ----------
if (isset($_GET['history'])) {
    $hid = (int)$_GET['history'];
    $st = $pdo->prepare("SELECT * FROM appointments WHERE id = ?");
    $st->execute([$hid]);
    $ap = $st->fetch();
    if (!$ap) out(['ok'=>false,'msg'=>'Not found']);
    $q = $pdo->prepare("SELECT h.action, h.details, h.actor_role, h.created_at, u.fullname AS actor
                        FROM appointment_history h LEFT JOIN users u ON u.id = h.actor_id
                        WHERE h.appointment_id = ? ORDER BY h.created_at, h.id");
    $q->execute([$hid]);
    $events = $q->fetchAll();
    if (!$events) $events[] = ['action'=>'created','details'=>'Booked ' . $ap['service'],'actor_role'=>'customer','created_at'=>$ap['created_at'],'actor'=>null];
    foreach ($events as &$ev) { $ev['at'] = date('M j, Y · g:i A', strtotime($ev['created_at'])); }
    unset($ev);
    out(['ok'=>true,'service'=>$ap['service'],'events'=>$events]);
}

// ---------- AJAX: admin actions (POST to admin_dashboard.php?api=1) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['api'])) {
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
}
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalAppts = (int)$pdo->query("SELECT COUNT(*) FROM appointments WHERE status<>'cancelled'")->fetchColumn();
$pendingStaff = $pdo->query("SELECT id, fullname, email, phone, gender FROM users WHERE role='staff' AND approved = 0 ORDER BY id")->fetchAll();
$rows = $pdo->query("SELECT a.*, u.fullname, u.email, u.phone, s.fullname AS staff_name
                     FROM appointments a JOIN users u ON u.id = a.user_id LEFT JOIN users s ON s.id = a.staff_id
                     ORDER BY FIELD(a.status,'pending','confirmed','completed','cancelled'), a.appt_date, a.appt_time")->fetchAll();
$staffList = $pdo->query("SELECT id, fullname, gender FROM users WHERE role='staff' AND approved = 1 ORDER BY fullname")->fetchAll();
$staffInfo = $pdo->query("SELECT u.id, u.fullname, u.email, u.phone, u.gender,
        COUNT(a.id) AS total,
        COALESCE(SUM(a.status='pending'),0) AS pend,
        COALESCE(SUM(a.status='confirmed'),0) AS conf,
        COALESCE(SUM(a.status='completed'),0) AS done,
        COALESCE(SUM(a.status='cancelled' AND a.decline_reason IS NOT NULL),0) AS declined,
        COALESCE(SUM(CASE WHEN a.status='completed' THEN a.price END),0) AS earned,
        COALESCE(SUM(a.appt_date = CURDATE() AND a.status IN ('pending','confirmed')),0) AS today
    FROM users u LEFT JOIN appointments a ON a.staff_id = u.id
    WHERE u.role='staff' AND u.approved = 1
    GROUP BY u.id, u.fullname, u.email, u.phone, u.gender ORDER BY u.fullname")->fetchAll();
// next upcoming (pending/accepted) booking for each therapist
$nextBy = [];
foreach ($rows as $r) {
    if (!in_array($r['status'], ['pending','confirmed']) || $r['appt_date'] < date('Y-m-d')) continue;
    $k = (int)$r['staff_id'];
    if (!isset($nextBy[$k]) || ($r['appt_date'].' '.$r['appt_time']) < ($nextBy[$k]['appt_date'].' '.$nextBy[$k]['appt_time'])) $nextBy[$k] = $r;
}
$tabCount = ['all'=>count($rows),'pending'=>0,'confirmed'=>0,'completed'=>0,'cancelled'=>0];
foreach ($rows as $x) { if (isset($tabCount[$x['status']])) $tabCount[$x['status']]++; }
$payLabels = ['cash'=>'Cash at spa','gcash'=>'GCash','maya'=>'Maya'];
$todayStr = date('Y-m-d');
$revenue    = (float)$pdo->query("SELECT COALESCE(SUM(price),0) FROM appointments WHERE status='completed'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GlowBook — Admin Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
  :root{
    --pink:#E88FA6;
    --pink-soft:#F4B6C6;
    --pink-deep:#C4657E;
    --plum:#B98CA8;
    --ink:#3D2A32;
    --ink-dim:#8B717C;
    --line: rgba(61,42,50,0.12);
    --card-bg: rgba(255,255,255,0.88);
  }

  *{box-sizing:border-box;}

  body{
    margin:0;
    min-height:100vh;
    font-family:'Inter', sans-serif;
    color:var(--ink);
    padding:40px 20px;
    position:relative;
    background: url('images/spa-bg.jpg') no-repeat center center fixed;
    background-size: cover;
  }

  body::before{
    content: '';
    position:fixed;
    top:0;
    left:0;
    width:100%;
    height:100%;
    background: rgba(0,0,0,0.30);
    z-index:0;
  }

  .wrap{
    position:relative;
    max-width:1100px;
    margin:0 auto;
    z-index:1;
    animation: fadeInUp 0.8s ease;
  }

  @keyframes fadeInUp{
    from{ opacity:0; transform:translateY(30px); }
    to{ opacity:1; transform:translateY(0); }
  }

  .header{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:30px;
    background:var(--card-bg);
    border:1px solid rgba(255,255,255,0.2);
    border-radius:20px;
    padding:20px 28px;
    backdrop-filter:blur(20px);
    box-shadow: 0 10px 40px rgba(0,0,0,0.15);
  }

  .user-info{
    display:flex;
    align-items:center;
    gap:16px;
  }

  .avatar{
    width:48px;
    height:48px;
    border-radius:50%;
    background: radial-gradient(circle at 35% 30%, #E4CBDD, #B98CA8 55%, #8A5D7B 100%);
    color:white;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:600;
    font-size:18px;
  }

  .user-name{
    font-family:'Fraunces', serif;
    font-weight:500;
    font-size:20px;
    color:var(--ink);
  }

  .badge{
    font-size:11px;
    font-weight:600;
    text-transform:uppercase;
    letter-spacing:0.04em;
    padding:4px 14px;
    border-radius:50px;
    background:rgba(185,140,168,0.2);
    color:#8A5D7B;
  }

  .logout-btn{
    padding:10px 22px;
    border:1px solid var(--line);
    border-radius:12px;
    background:rgba(255,255,255,0.5);
    color:var(--ink-dim);
    font-family:'Inter', sans-serif;
    font-size:13px;
    font-weight:500;
    cursor:pointer;
    transition:all 0.3s ease;
    text-decoration:none;
    backdrop-filter:blur(10px);
  }
  .logout-btn:hover{
    background:rgba(185,140,168,0.15);
    border-color:#B98CA8;
    color:#8A5D7B;
    transform:translateY(-2px);
    box-shadow: 0 4px 15px rgba(185,140,168,0.2);
  }

  .card{
    background:var(--card-bg);
    border:1px solid rgba(255,255,255,0.2);
    border-radius:20px;
    padding:28px 32px;
    backdrop-filter:blur(20px);
    margin-bottom:24px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.12);
    transition: all 0.3s ease;
  }

  .card:hover{
    box-shadow: 0 15px 50px rgba(0,0,0,0.18);
  }

  .card h2{
    font-family:'Fraunces', serif;
    font-weight:500;
    font-size:20px;
    margin:0 0 6px;
    color:var(--ink);
  }

  .card p{
    color:var(--ink-dim);
    font-size:14px;
    margin:0 0 18px;
  }

  .stats-grid{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:16px;
  }

  .stat-item{
    background:rgba(255,255,255,0.5);
    border-radius:14px;
    padding:18px;
    text-align:center;
    border:1px solid var(--line);
    backdrop-filter:blur(10px);
    transition: all 0.3s ease;
  }
  .stat-item:hover{
    transform:translateY(-3px);
    box-shadow:0 8px 25px rgba(0,0,0,0.08);
  }

  .stat-number{
    font-family:'Fraunces', serif;
    font-size:28px;
    font-weight:500;
    color:#8A5D7B;
  }

  .stat-label{
    font-size:13px;
    color:var(--ink-dim);
    margin-top:4px;
  }

  .admin-actions{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:16px;
  }

  .action-btn{
    background:rgba(185,140,168,0.12);
    border:1px solid var(--line);
    border-radius:14px;
    padding:18px;
    text-align:center;
    cursor:pointer;
    transition:all 0.3s ease;
    font-family:'Inter', sans-serif;
    font-weight:500;
    color:var(--ink);
    backdrop-filter:blur(10px);
  }
  .action-btn:hover{
    background:rgba(185,140,168,0.2);
    border-color:#B98CA8;
    transform:translateY(-3px);
    box-shadow:0 8px 25px rgba(185,140,168,0.15);
  }
  .action-btn .icon{ font-size:24px; display:block; margin-bottom:6px; }

  .email-display{
    background:rgba(255,255,255,0.5);
    border-radius:12px;
    padding:8px 16px;
    display:inline-block;
    font-size:13px;
    color:var(--ink-dim);
    border:1px solid var(--line);
    backdrop-filter:blur(10px);
  }

  @media (max-width: 600px){
    .stats-grid{ grid-template-columns:repeat(2,1fr); }
    .admin-actions{ grid-template-columns:1fr; }
    .header{ flex-direction:column; gap:16px; text-align:center; }
  }

  .staff-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:14px;margin-top:14px}
  .sc{background:#fff;border:1.5px solid var(--pink-soft);border-radius:16px;padding:16px;transition:box-shadow .2s,transform .2s}
  .sc:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(196,101,126,.14)}
  .sc-head{display:flex;gap:12px;align-items:center}
  .sc-av{width:46px;height:46px;border-radius:50%;flex:none;display:flex;align-items:center;justify-content:center;font-weight:600;color:#fff;background:radial-gradient(circle at 35% 30%,var(--pink-soft),var(--pink) 55%,var(--pink-deep))}
  .sc-name{font-family:'Fraunces',serif;font-size:17px;font-weight:500;line-height:1.2}
  .sc-gender{display:inline-block;margin-top:3px;font-size:11.5px;font-weight:600;padding:2px 10px;border-radius:999px;background:#fff5f8;color:var(--pink-deep)}
  .sc-contact{margin:12px 0;font-size:13px;color:var(--ink-dim);line-height:1.7;word-break:break-all}
  .sc-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;text-align:center}
  .sc-stats div{background:#fff5f8;border-radius:10px;padding:8px 2px}
  .sc-stats b{display:block;font-family:'Fraunces',serif;font-size:18px;color:var(--pink-deep)}
  .sc-stats span{font-size:10.5px;color:var(--ink-dim)}
  .sc-foot{margin-top:12px;font-size:12.5px;color:var(--ink-dim);line-height:1.6}
  .sc-foot b{color:var(--ink)}
  .sc .btn{margin-top:12px;width:100%}
  .tools{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:6px 0 4px}
  .tools select{padding:9px 12px;border:1.5px solid var(--line);border-radius:12px;background:#fff;font:inherit;font-size:13.5px;color:var(--ink);min-width:220px}
</style>
<style>
/* ===== appointment cards, tabs, buttons ===== */
/* shared appointment-card styles (staff + admin) */
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin:6px 0 16px}
.tab{border:1.5px solid var(--line);background:#fff;border-radius:999px;padding:8px 14px;font:inherit;font-size:13.5px;cursor:pointer;color:var(--ink);transition:all .2s}
.tab span{display:inline-block;min-width:20px;padding:1px 6px;margin-left:4px;border-radius:999px;background:rgba(0,0,0,.06);font-size:12px;text-align:center}
.tab:hover{border-color:var(--pink)}
.tab.on{background:linear-gradient(135deg,var(--pink-soft),var(--pink));border-color:var(--pink);color:#4A1E2C;font-weight:600}
.pill{display:inline-block;font-size:12.5px;font-weight:700;padding:5px 16px;border-radius:999px;background:#eee;color:#3D2A32;white-space:nowrap}
.pill.pending{background:#E8B64A}.pill.confirmed{background:#7FAE89}.pill.completed{background:#6A9AD1}.pill.cancelled{background:#E88FA6}
.ac{padding:14px 16px;margin-bottom:12px;background:#fff;border:1.5px solid var(--pink-soft);border-radius:14px;transition:box-shadow .2s,transform .2s}
.ac:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(196,101,126,.14)}
.ac[data-status="completed"],.ac[data-status="cancelled"]{opacity:.92}
.ac-top{display:flex;justify-content:space-between;align-items:center;gap:12px}
.ac-top strong{font-size:16px}
.ac-line{font-size:13px;color:var(--ink-dim);margin-top:8px}
.ac-line b{color:var(--ink);font-weight:600}
.ac-cust{margin-top:10px;padding:10px 12px;background:var(--cream,#fff5f8);border-radius:10px;font-size:13px;line-height:1.6}
.ac-cust b{font-weight:600}
.ac-cust small{display:block;font-size:11px;letter-spacing:.05em;text-transform:uppercase;color:var(--pink-deep);font-weight:700;margin-bottom:2px}
.ac-note{margin-top:8px;padding:8px 12px;background:#fff8e6;border-radius:10px;font-size:13px;color:#6b5a2a}
.ac-reason{margin-top:8px;padding:8px 12px;background:#fde8ea;border-radius:10px;font-size:13px;color:#a84a5a}
.ac-free{margin-top:8px;font-size:12.5px;color:#2a7a4b}
.ac-warn{margin-top:8px;padding:8px 12px;background:#fff3d6;border-radius:10px;font-size:12.5px;color:#8a6a10}
.ac-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}
.btn{border:none;border-radius:999px;padding:8px 22px;min-width:100px;font:inherit;font-size:13px;font-weight:700;cursor:pointer;transition:transform .15s,background .2s}
.btn.accept{background:#7FAE89;color:#3D2A32}.btn.accept:hover{background:#6e9e79}
.btn.decline{background:#fff;color:var(--pink-deep);border:1.5px solid var(--pink-deep)}
.btn.decline:hover{background:var(--pink-deep);color:#fff}
.btn.ghost{background:#fff;color:var(--ink);border:1.5px solid var(--line)}
.btn.warn{background:#E8B64A;color:#3D2A32}
.btn:hover{transform:translateY(-1px)}.btn:disabled{opacity:.5;cursor:wait}
.chip{font-size:11.5px;font-weight:600;padding:2px 8px;border-radius:999px;margin-left:4px}
.chip.unpaid{background:#fde8ea;color:#a84a5a}.chip.for_verification{background:#fff3d6;color:#8a6a10}.chip.paid{background:#dff3e6;color:#2a7a4b}
.empty{text-align:center;padding:30px 10px;color:var(--ink-dim)}
.empty span{font-size:38px;display:block;margin-bottom:6px}
.staff-req{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 14px;margin-top:10px;border:1.5px dashed var(--pink);border-radius:14px;background:#fff}
</style>
<link rel="stylesheet" href="glow.css">
</head>
<body>

<div class="wrap">
  <div class="header">
    <div class="user-info">
      <div class="avatar">
        <?php echo e(initials($_SESSION['fullname'])); ?>
      </div>
      <div>
        <div class="user-name"><?php echo e($_SESSION['fullname']); ?></div>
        <span class="badge">Admin</span>
      </div>
    </div>
    <div>
      <span class="email-display">📧 <?php echo e($_SESSION['email']); ?></span>
      <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>
  </div>

  <div class="card">
    <h2>🔑 Admin Dashboard</h2>
    <p>Manage the entire GlowBook system.</p>

    <div class="stats-grid">
      <div class="stat-item">
        <div class="stat-number"><?php echo $totalUsers; ?></div>
        <div class="stat-label">👥 Total Users</div>
      </div>
      <div class="stat-item">
        <div class="stat-number"><?php echo $totalAppts; ?></div>
        <div class="stat-label">📅 Appointments</div>
      </div>
      <div class="stat-item">
        <div class="stat-number">₱<?php echo number_format($revenue); ?></div>
        <div class="stat-label">💰 Revenue</div>
      </div>
      <div class="stat-item">
        <div class="stat-number"><?php echo $tabCount['pending']; ?></div>
        <div class="stat-label">⏳ Pending</div>
      </div>
    </div>
  </div>

  <?php if ($pendingStaff): ?>
  <div class="card">
    <h2>🧑‍⚕️ Staff waiting for approval <span class="pill pending" style="font-size:12px"><?php echo count($pendingStaff); ?></span></h2>
    <?php foreach ($pendingStaff as $p): ?>
      <div class="staff-req">
        <div>
          <b><?php echo e($p['fullname']); ?></b> · <?php echo $p['gender'] === 'male' ? '👨 Male' : '👩 Female'; ?><br>
          <span style="font-size:13px;color:var(--ink-dim)">✉ <?php echo e($p['email']); ?><?php if (!empty($p['phone'])): ?> · 📞 <?php echo e($p['phone']); ?><?php endif; ?></span>
        </div>
        <div class="ac-btns" style="margin:0">
          <button class="btn accept" data-staff="approve_staff" data-id="<?php echo (int)$p['id']; ?>">Approve</button>
          <button class="btn decline" data-staff="reject_staff" data-id="<?php echo (int)$p['id']; ?>">Reject</button>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>💆 Our Staff <span class="pill completed" style="font-size:12px"><?php echo count($staffInfo); ?></span></h2>
    <p>Monitor each therapist: contact details, workload and next booking.</p>
    <?php if (!$staffInfo): ?>
      <div class="empty"><span>🧑‍⚕️</span><p>No approved staff yet.</p></div>
    <?php else: ?>
    <div class="staff-grid">
      <?php foreach ($staffInfo as $sf): $nx = $nextBy[(int)$sf['id']] ?? null; ?>
      <div class="sc">
        <div class="sc-head">
          <div class="sc-av"><?php echo e(initials($sf['fullname'])); ?></div>
          <div>
            <div class="sc-name"><?php echo e($sf['fullname']); ?></div>
            <span class="sc-gender"><?php echo $sf['gender'] === 'male' ? '👨 Male' : ($sf['gender'] === 'female' ? '👩 Female' : 'Gender not set'); ?></span>
          </div>
        </div>
        <div class="sc-contact">
          ✉ <?php echo e($sf['email']); ?><br>
          📞 <?php echo !empty($sf['phone']) ? e($sf['phone']) : 'No number yet'; ?>
        </div>
        <div class="sc-stats">
          <div><b><?php echo (int)$sf['pend']; ?></b><span>Pending</span></div>
          <div><b><?php echo (int)$sf['conf']; ?></b><span>Booked</span></div>
          <div><b><?php echo (int)$sf['done']; ?></b><span>Done</span></div>
          <div><b><?php echo (int)$sf['declined']; ?></b><span>Declined</span></div>
        </div>
        <div class="sc-foot">
          Today: <b><?php echo (int)$sf['today']; ?> booking<?php echo (int)$sf['today'] === 1 ? '' : 's'; ?></b> · Earned: <b>₱<?php echo number_format($sf['earned']); ?></b><br>
          Next: <?php if ($nx): ?><b><?php echo date('M j, g:i A', strtotime($nx['appt_date'].' '.$nx['appt_time'])); ?></b> · <?php echo e($nx['service']); ?> (<?php echo e($nx['fullname']); ?>)<?php else: ?><b>No upcoming booking</b><?php endif; ?>
        </div>
        <button class="btn ghost" data-viewstaff="<?php echo (int)$sf['id']; ?>">View bookings</button>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="card" id="apptCard">
    <h2>📅 All Appointments</h2>
    <div class="tools">
      <label for="staffFilter" style="font-weight:600;font-size:13.5px;margin:0">Therapist</label>
      <select id="staffFilter">
        <option value="0">All therapists</option>
        <?php foreach ($staffList as $sl): ?><option value="<?php echo (int)$sl['id']; ?>"><?php echo e($sl['fullname']); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="tabs" id="tabs">
      <button class="tab on" data-f="all">All <span><?php echo $tabCount['all']; ?></span></button>
      <button class="tab" data-f="pending">⏳ Pending <span><?php echo $tabCount['pending']; ?></span></button>
      <button class="tab" data-f="confirmed">👍 Booked <span><?php echo $tabCount['confirmed']; ?></span></button>
      <button class="tab" data-f="completed">✅ Done <span><?php echo $tabCount['completed']; ?></span></button>
      <button class="tab" data-f="cancelled">❌ Declined <span><?php echo $tabCount['cancelled']; ?></span></button>
    </div>

    <div id="apptList">
    <?php if (!$rows): ?>
      <div class="empty"><span>📅</span><p>No appointments yet.</p></div>
    <?php else: foreach ($rows as $a):
        $isActive = in_array($a['status'], ['pending','confirmed']);
        $payTxt = $a['payment_method'] === 'cash' ? 'Cash at spa' : ($payLabels[$a['payment_method']] ?? '') . ($a['payment_ref'] ? ' ref ' . $a['payment_ref'] : '');
        $showPaid = $a['payment_status'] !== 'paid' && $a['status'] !== 'cancelled' && $a['payment_method'] !== 'cash';
    ?>
      <div class="ac" data-status="<?php echo e($a['status']); ?>" data-tid="<?php echo (int)$a['staff_id']; ?>">
        <div class="ac-top">
          <strong><?php echo e($a['service']); ?></strong>
          <span class="pill <?php echo e($a['status']); ?>"><?php echo e(statusLabel($a)); ?></span>
        </div>
        <div class="ac-line">
          <?php echo date('M j, Y', strtotime($a['appt_date'])); ?> <?php echo date('g:i A', strtotime($a['appt_time'])); ?> · <?php echo e($a['duration']); ?> · ₱<?php echo number_format($a['price']); ?>
          · 💆 <b><?php echo $a['staff_name'] ? e($a['staff_name']) : 'No therapist'; ?></b>
          · <?php echo e($payTxt); ?><?php echo $a['payment_status'] === 'paid' ? ' · Paid' : ''; ?>
        </div>

        <div class="ac-cust">
          <small>Customer information</small>
          <b><?php echo e($a['fullname']); ?></b><br>
          ✉ <?php echo e($a['email']); ?><?php if (!empty($a['phone'])): ?> · 📞 <?php echo e($a['phone']); ?><?php endif; ?>
        </div>

        <?php if (!empty($a['notes'])): ?><div class="ac-note">📝 “<?php echo e($a['notes']); ?>”</div><?php endif; ?>
        <?php if ($a['status'] === 'cancelled' && !empty($a['decline_reason'])): ?><div class="ac-reason">❌ <?php echo e($a['decline_reason']); ?></div><?php endif; ?>

        <div class="ac-btns">
          <?php if ($isActive): ?>
            <button class="btn accept" data-act="done" data-id="<?php echo (int)$a['id']; ?>">Mark done</button>
            <button class="btn warn" data-act="reschedule" data-id="<?php echo (int)$a['id']; ?>"
                    data-date="<?php echo e($a['appt_date']); ?>" data-time="<?php echo e(substr($a['appt_time'], 0, 5)); ?>" data-tid="<?php echo (int)$a['staff_id']; ?>">Reschedule</button>
            <button class="btn decline" data-act="decline" data-id="<?php echo (int)$a['id']; ?>">Decline</button>
          <?php endif; ?>
          <?php if ($showPaid): ?><button class="btn ghost" data-act="paid" data-id="<?php echo (int)$a['id']; ?>">Payment received</button><?php endif; ?>
          <button class="btn ghost" data-act="history" data-id="<?php echo (int)$a['id']; ?>">History</button>
        </div>
      </div>
    <?php endforeach; endif; ?>
    </div>
    <div class="empty" id="tabEmpty" hidden><span>🍃</span><p>Nothing here yet.</p></div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const success = urlParams.get('success');
    const name = urlParams.get('name');
    const role = urlParams.get('role');

    if (success === 'login' && name && role) {
      Swal.fire({
        icon: 'success',
        title: '✅ Welcome ' + name + '!',
        text: 'You have successfully logged in as ' + role + '.',
        confirmButtonColor: '#B98CA8',
        confirmButtonText: 'Continue',
        timer: 3000,
        timerProgressBar: true
      }).then(() => {
        window.history.replaceState({}, document.title, window.location.pathname);
      });
    }
  });
</script>

<script>
// Shows the timeline of one appointment (needs SweetAlert2 on the page)
const HIST_ICON = { created:"📝", accepted:"👍", declined:"❌", cancelled:"🚫", completed:"✅", rescheduled:"🔁", paid:"💰" };
const HIST_NAME = { created:"Booked", accepted:"Accepted", declined:"Declined", cancelled:"Cancelled", completed:"Completed", rescheduled:"Rescheduled", paid:"Payment received" };
const hEsc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));

async function showHistory(id) {
  try {
    const r = await fetch("admin_dashboard.php?history=" + encodeURIComponent(id));
    const d = await r.json();
    if (!d.ok) throw new Error(d.msg || "Failed");
    const rows = d.events.map(e =>
      '<div style="display:flex;gap:12px;padding:10px 0;border-bottom:1px solid rgba(0,0,0,.08)">' +
        '<div style="font-size:20px">' + (HIST_ICON[e.action] || "•") + '</div>' +
        '<div><div style="font-weight:600">' + hEsc(HIST_NAME[e.action] || e.action) + '</div>' +
        (e.details ? '<div style="font-size:13px;color:#555">' + hEsc(e.details) + '</div>' : '') +
        '<div style="font-size:12px;color:#8B717C">' + hEsc(e.at) + ' · ' + hEsc(e.actor || e.actor_role) + ' (' + hEsc(e.actor_role) + ')</div></div></div>'
    ).join("");
    Swal.fire({ title: "History: " + hEsc(d.service), html: '<div style="text-align:left;max-height:55vh;overflow:auto">' + rows + '</div>',
                confirmButtonColor: "#E88FA6", confirmButtonText: "Close", width: 520 });
  } catch (e) {
    Swal.fire({ icon: "error", title: "Could not load history", confirmButtonColor: "#E88FA6" });
  }
}
</script>
<script>
  const STAFF_LIST = <?php echo json_encode($staffList); ?>;
  const TIMES = []; for (let h = 9; h < 18; h++) { TIMES.push(h + ":00"); TIMES.push(h + ":30"); }
  const pad = t => (t.length === 4 ? "0" + t : t);
  const fmt12 = t => { const [h, m] = t.split(":").map(Number); return ((h % 12) || 12) + ":" + String(m).padStart(2, "0") + (h < 12 ? " AM" : " PM"); };
  const localToday = () => { const d = new Date(); return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0"); };

  async function call(payload) {
    const r = await fetch("admin_dashboard.php?api=1", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload) });
    return r.json();
  }
  async function finish(res, msg) {
    if (!res.ok) return Swal.fire({ icon: "error", title: "Oops!", text: res.msg, confirmButtonColor: "#E88FA6" });
    await Swal.fire({ icon: "success", title: msg, timer: 1100, showConfirmButton: false });
    location.reload();
  }

  // filters: status tab + therapist
  let curTab = "all";
  function applyFilter() {
    const tid = document.getElementById("staffFilter").value;
    let shown = 0;
    document.querySelectorAll("#apptList .ac").forEach(c => {
      const ok = (curTab === "all" || c.dataset.status === curTab) && (tid === "0" || c.dataset.tid === tid);
      c.hidden = !ok; if (ok) shown++;
    });
    document.getElementById("tabEmpty").hidden = shown > 0;
  }
  document.getElementById("tabs").addEventListener("click", e => {
    const b = e.target.closest(".tab"); if (!b) return;
    curTab = b.dataset.f;
    document.querySelectorAll(".tab").forEach(x => x.classList.toggle("on", x === b));
    applyFilter();
  });
  document.getElementById("staffFilter").addEventListener("change", applyFilter);
  document.addEventListener("click", e => {
    const b = e.target.closest("[data-viewstaff]"); if (!b) return;
    document.getElementById("staffFilter").value = b.dataset.viewstaff;
    applyFilter();
    document.getElementById("apptCard").scrollIntoView({ behavior: "smooth", block: "start" });
  });

  // staff approval
  document.addEventListener("click", async e => {
    const b = e.target.closest("[data-staff]"); if (!b) return;
    const act = b.dataset.staff;
    if (act === "reject_staff") {
      const ok = await Swal.fire({ icon: "warning", title: "Reject this staff account?", text: "The account will be deleted.", showCancelButton: true, confirmButtonText: "Yes, reject", confirmButtonColor: "#C4657E" });
      if (!ok.isConfirmed) return;
    }
    finish(await call({ action: act, id: +b.dataset.id }), act === "approve_staff" ? "Staff approved" : "Account rejected");
  });

  // appointment actions
  document.getElementById("apptList").addEventListener("click", async e => {
    const b = e.target.closest("[data-act]"); if (!b) return;
    const id = +b.dataset.id, act = b.dataset.act;

    if (act === "history") return showHistory(id);

    if (act === "done" || act === "paid") {
      const ok = await Swal.fire({ icon: "question", title: act === "done" ? "Mark as done?" : "Payment received?", showCancelButton: true, confirmButtonText: "Yes", confirmButtonColor: "#7fae89" });
      if (!ok.isConfirmed) return;
      return finish(await call({ action: act, id }), act === "done" ? "Marked as done" : "Payment marked as paid");
    }

    if (act === "decline") {
      const r = await Swal.fire({ icon: "warning", title: "Decline this booking?", input: "textarea", inputPlaceholder: "Reason for the customer (optional)",
        inputAttributes: { maxlength: 200 }, showCancelButton: true, confirmButtonText: "Yes, decline", confirmButtonColor: "#C4657E" });
      if (!r.isConfirmed) return;
      return finish(await call({ action: "decline", id, reason: r.value || "" }), "Booking declined");
    }

    if (act === "reschedule") {
      const curTime = pad(b.dataset.time), curStaff = +b.dataset.tid;
      const r = await Swal.fire({
        title: "Reschedule",
        html: '<div style="text-align:left">' +
          '<label style="font-weight:600;font-size:13px">New date</label><input id="rs-date" type="date" class="swal2-input" style="margin:6px 0 12px;width:100%" min="' + localToday() + '" value="' + hEsc(b.dataset.date) + '">' +
          '<label style="font-weight:600;font-size:13px">New time</label><select id="rs-time" class="swal2-select" style="margin:6px 0 12px;width:100%">' +
            TIMES.map(t => '<option value="' + pad(t) + '"' + (pad(t) === curTime ? " selected" : "") + '>' + fmt12(pad(t)) + '</option>').join("") + '</select>' +
          '<label style="font-weight:600;font-size:13px">Therapist</label><select id="rs-staff" class="swal2-select" style="margin:6px 0 0;width:100%">' +
            STAFF_LIST.map(s => '<option value="' + s.id + '"' + (s.id == curStaff ? " selected" : "") + '>' + hEsc(s.fullname) + ' (' + hEsc(s.gender || "?") + ')</option>').join("") + '</select>' +
          '<p style="font-size:12.5px;color:#8B717C;margin:12px 0 0">The booking goes back to Pending so the therapist can accept the new time.</p></div>',
        showCancelButton: true, confirmButtonText: "Reschedule", confirmButtonColor: "#E8B64A",
        preConfirm: () => {
          const date = document.getElementById("rs-date").value;
          if (!date) { Swal.showValidationMessage("Please choose a date"); return false; }
          return { date, time: document.getElementById("rs-time").value, staff_id: +document.getElementById("rs-staff").value };
        }
      });
      if (!r.isConfirmed) return;
      return finish(await call({ action: "reschedule", id, date: r.value.date, time: r.value.time, staff_id: r.value.staff_id }), "Rescheduled");
    }
  });
</script>
</body>
</html>