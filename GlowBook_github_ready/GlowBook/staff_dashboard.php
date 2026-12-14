<?php
session_start();
require_once 'database.php';
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'staff') {
    header("Location: index.php");
    exit();
}
$me = (int)$_SESSION['user_id'];
$q = $pdo->prepare("SELECT a.*, u.fullname, u.email, u.phone,
                    (SELECT COUNT(*) FROM appointments n WHERE n.user_id = a.user_id AND n.no_show = 1) AS noshows
                    FROM appointments a JOIN users u ON u.id = a.user_id
                    WHERE a.staff_id = ?
                    ORDER BY FIELD(a.status,'pending','confirmed','completed','cancelled'), a.appt_date, a.appt_time");
$q->execute([$me]); $rows = $q->fetchAll();
$payLabels = ['cash'=>'Cash at spa','gcash'=>'GCash','maya'=>'Maya'];
$tabCount = ['all'=>count($rows),'pending'=>0,'confirmed'=>0,'completed'=>0,'cancelled'=>0];
foreach ($rows as $x) { if (isset($tabCount[$x['status']])) $tabCount[$x['status']]++; }
$stat = ['total'=>$tabCount['all'],'done'=>$tabCount['completed'],'pend'=>$tabCount['pending'],'conf'=>$tabCount['confirmed']];
$todayStr = date('Y-m-d'); $tomorrowStr = date('Y-m-d', strtotime('+1 day'));
// data for the calendar view
$calData = [];
foreach ($rows as $r) {
    $calData[] = ['id'=>(int)$r['id'], 'date'=>$r['appt_date'], 'time'=>substr($r['appt_time'], 0, 5), 'mins'=>(int)$r['duration'],
        'service'=>$r['service'], 'status'=>$r['status'], 'label'=>statusLabel($r), 'customer'=>$r['fullname'], 'email'=>$r['email'],
        'phone'=>$r['phone'] ?? '', 'notes'=>$r['notes'] ?? '', 'pay'=>($payLabels[$r['payment_method']] ?? ''),
        'paid'=>$r['payment_status'] === 'paid', 'started'=>strtotime($r['appt_date'] . ' ' . $r['appt_time']) <= time(),
        'startTs'=>strtotime($r['appt_date'] . ' ' . $r['appt_time']) * 1000];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GlowBook — Staff Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
  :root{
    --pink:#E88FA6;
    --pink-soft:#F4B6C6;
    --pink-deep:#C4657E;
    --sage:#8FA894;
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
    background: radial-gradient(circle at 35% 30%, #C9DECB, #8FA894 55%, #5F7863 100%);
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
    background:rgba(143,168,148,0.2);
    color:#5F7863;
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
    background:rgba(143,168,148,0.15);
    border-color:#8FA894;
    color:#5F7863;
    transform:translateY(-2px);
    box-shadow: 0 4px 15px rgba(143,168,148,0.2);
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
    color:#5F7863;
  }

  .stat-label{
    font-size:13px;
    color:var(--ink-dim);
    margin-top:4px;
  }

  .staff-actions{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:16px;
  }

    background:rgba(143,168,148,0.12);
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
    background:rgba(143,168,148,0.2);
    border-color:#8FA894;
    transform:translateY(-3px);
    box-shadow:0 8px 25px rgba(143,168,148,0.15);
  }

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
    .staff-actions{ grid-template-columns:1fr; }
    .header{ flex-direction:column; gap:16px; text-align:center; }
  }

  .tabs{display:flex;gap:8px;flex-wrap:wrap;margin:6px 0 16px}
  .tab{border:1.5px solid var(--line);background:#fff;border-radius:999px;padding:8px 14px;font:inherit;font-size:13.5px;cursor:pointer;color:var(--ink);transition:all .2s}
  .tab span{display:inline-block;min-width:20px;padding:1px 6px;margin-left:4px;border-radius:999px;background:rgba(0,0,0,.06);font-size:12px;text-align:center}
  .tab:hover{border-color:var(--pink)}
  .tab.on{background:linear-gradient(135deg,var(--pink-soft),var(--pink));border-color:var(--pink);color:#4A1E2C;font-weight:600}
  .chip{font-size:11.5px;font-weight:600;padding:2px 8px;border-radius:999px;margin-left:4px}
  .chip.unpaid{background:#fde8ea;color:#a84a5a}.chip.for_verification{background:#fff3d6;color:#8a6a10}.chip.paid{background:#dff3e6;color:#2a7a4b}
  .empty{text-align:center;padding:30px 10px;color:var(--ink-dim)}
  .empty span{font-size:38px;display:block;margin-bottom:6px}
  .pill{display:inline-block;font-size:12.5px;font-weight:700;padding:5px 16px;border-radius:999px;background:#eee;color:#3D2A32;white-space:nowrap}
  .pill.pending{background:#E8B64A}.pill.confirmed{background:#7FAE89}
  .pill.completed{background:#6A9AD1}.pill.cancelled{background:#E88FA6}
  .ac{padding:14px 16px;margin-bottom:12px;background:#fff;border:1.5px solid var(--pink-soft);border-radius:14px;transition:box-shadow .2s,transform .2s}
  .ac:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(196,101,126,.14)}
  .ac[data-status="completed"],.ac[data-status="cancelled"]{opacity:.85}
  .ac-top{display:flex;justify-content:space-between;align-items:center;gap:12px}
  .ac-top strong{font-size:16px}
  .ac-line{font-size:13px;color:var(--ink-dim);margin-top:8px}
  .ac-line b{color:var(--ink);font-weight:600}
  .ac-note{margin-top:8px;padding:8px 12px;background:#fff8e6;border-radius:10px;font-size:13px;color:#6b5a2a}
  .ac-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}
  .btn{border:none;border-radius:999px;padding:8px 26px;min-width:110px;font:inherit;font-size:13px;font-weight:700;cursor:pointer;transition:transform .15s,background .2s}
  .btn.accept{background:#7FAE89;color:#3D2A32}
  .btn.accept:hover{background:#6e9e79}
  .btn.decline{background:#fff;color:var(--pink-deep);border:1.5px solid var(--pink-deep)}
  .btn.decline:hover{background:var(--pink-deep);color:#fff}
  .btn.ghost{background:#fff;color:var(--ink);border:1.5px solid var(--line)}
  .btn:hover{transform:translateY(-1px)}
  .btn:disabled{opacity:.5;cursor:wait}
  .btn[data-act="noshow"]:disabled{opacity:.4;cursor:not-allowed;box-shadow:none !important}

  /* ===== calendar view ===== */
  .vt-wrap{display:flex;gap:8px;margin:6px 0 14px}
  .vt{border:1.5px solid var(--line);background:transparent;color:var(--ink);border-radius:999px;padding:8px 18px;font:inherit;font-size:13.5px;cursor:pointer;transition:all .2s}
  .vt:hover{border-color:var(--pink)}
  .vt.on{background:linear-gradient(135deg,var(--pink-soft),var(--pink));border-color:transparent;color:#3a1522;font-weight:600}
  .cal-bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px}
  .cal-title{font-family:'Fraunces',serif;font-size:21px;font-weight:500;margin:0 auto 0 2px}
  .cal-nav{border:1.5px solid var(--line);background:transparent;color:var(--ink);border-radius:10px;padding:6px 14px;cursor:pointer;font:inherit;font-size:13.5px}
  .cal-nav:hover{border-color:var(--pink)}
  .cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px}
  .cal-dow{text-align:center;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--ink-dim);padding:4px 0}
  .cal-day{min-height:86px;padding:6px;text-align:left;border:1px solid var(--line);border-radius:12px;background:var(--cream,rgba(255,255,255,.05));color:var(--ink);cursor:pointer;font:inherit;display:flex;flex-direction:column;gap:3px;overflow:hidden;transition:border-color .15s}
  .cal-day.blank{visibility:hidden;cursor:default}
  .cal-day:hover{border-color:var(--pink)}
  .cal-day.sel{border-color:var(--pink);box-shadow:0 0 0 2px rgba(238,151,174,.35)}
  .cal-num{font-size:12.5px;font-weight:600;align-self:flex-start;padding:0 6px;border-radius:999px}
  .cal-day.today .cal-num{background:var(--pink);color:#3a1522}
  .cal-ev{display:block;font-size:10.5px;line-height:1.35;padding:2px 5px;border-radius:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#2b1620}
  .cal-ev.st-pending{background:#E8B64A}.cal-ev.st-confirmed{background:#86B88F}.cal-ev.st-completed{background:#6A9AD1}
  .cal-more{font-size:10.5px;color:var(--ink-dim)}
  .cal-legend{display:flex;gap:16px;flex-wrap:wrap;font-size:12px;color:var(--ink-dim);margin:12px 0 4px}
  .cal-legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:6px}
  .day-panel{margin-top:16px;padding:16px;border:1.5px solid var(--line);border-radius:16px;background:var(--cream,rgba(255,255,255,.05))}
  .day-panel h3{margin:0 0 2px;font-family:'Fraunces',serif;font-weight:500;font-size:19px}
  .day-free{font-size:13px;color:#8FD6A9;margin:6px 0 10px}
  .day-busy{font-size:13px;color:var(--ink-dim);margin:6px 0 10px}
  .day-item{display:grid;grid-template-columns:104px 1fr;gap:12px;padding:12px 0;border-top:1px solid var(--line)}
  .day-time{font-weight:700;font-size:13.5px}.day-time small{display:block;font-weight:400;color:var(--ink-dim);font-size:12px}
  .day-title{display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-weight:600}
  .day-meta{font-size:13px;color:var(--ink-dim);margin-top:4px;line-height:1.6}
  @media (max-width:640px){.cal-day{min-height:56px;padding:4px}.cal-ev,.cal-more{display:none}.cal-day.has{border-color:rgba(238,151,174,.6);background:rgba(238,151,174,.14)}.day-item{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="appt.css">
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
        <span class="badge">Staff</span>
      </div>
    </div>
    <div>
      <span class="email-display">📧 <?php echo e($_SESSION['email']); ?></span>
      <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>
  </div>

  <div class="card">
    <h2>👔 Staff Dashboard</h2>
    <p>Manage appointments and client bookings.</p>

    <div class="stats-grid">
      <div class="stat-item">
        <div class="stat-number"><?php echo (int)$stat['total']; ?></div>
        <div class="stat-label">📅 Total Bookings</div>
      </div>
      <div class="stat-item">
        <div class="stat-number"><?php echo (int)$stat['done']; ?></div>
        <div class="stat-label">✅ Completed</div>
      </div>
      <div class="stat-item">
        <div class="stat-number"><?php echo (int)$stat['pend']; ?></div>
        <div class="stat-label">⏳ Pending</div>
      </div>
      <div class="stat-item">
        <div class="stat-number"><?php echo (int)$stat['conf']; ?></div>
        <div class="stat-label">👍 Accepted</div>
      </div>
    </div>
  </div>

  <div class="card">
    <h2>📋 My Upcoming Appointments</h2>
    <div class="vt-wrap" id="viewToggle">
      <button type="button" class="vt on" data-view="list">📋 List</button>
      <button type="button" class="vt" data-view="calendar">🗓 Calendar</button>
    </div>

    <div id="listView">
    <div class="tabs" id="tabs">
      <button class="tab on" data-f="all">All <span><?php echo $tabCount['all']; ?></span></button>
      <button class="tab" data-f="pending">⏳ Pending <span><?php echo $tabCount['pending']; ?></span></button>
      <button class="tab" data-f="confirmed">👍 Booked <span><?php echo $tabCount['confirmed']; ?></span></button>
      <button class="tab" data-f="completed">✅ Done <span><?php echo $tabCount['completed']; ?></span></button>
      <button class="tab" data-f="cancelled">❌ Declined <span><?php echo $tabCount['cancelled']; ?></span></button>
    </div>

    <div id="apptList">
    <?php if (!$rows): ?>
      <div class="empty"><span>📅</span><p>No bookings assigned to you yet.</p></div>
    <?php else: foreach ($rows as $a):
        $isActive = in_array($a['status'], ['pending','confirmed']);
        $when = ($a['appt_date'] === $todayStr ? 'Today' : ($a['appt_date'] === $tomorrowStr ? 'Tomorrow' : date('M j, Y', strtotime($a['appt_date']))))
              . ' ' . date('g:i A', strtotime($a['appt_time']));
        $payTxt = $a['payment_method'] === 'cash' ? 'Cash at spa' : ($payLabels[$a['payment_method']] ?? '') . ($a['payment_ref'] ? ' ref ' . $a['payment_ref'] : '');
        // is this therapist free at that time? compare with their OTHER active bookings
        $others = []; $clash = false;
        if ($a['status'] === 'pending') {
            $s0 = strtotime($a['appt_date'] . ' ' . $a['appt_time']); $e0 = $s0 + ((int)$a['duration']) * 60;
            foreach ($rows as $o) {
                if ($o['id'] == $a['id'] || !in_array($o['status'], ['pending','confirmed']) || $o['appt_date'] !== $a['appt_date']) continue;
                $os = strtotime($o['appt_date'] . ' ' . $o['appt_time']); $oe = $os + ((int)$o['duration']) * 60;
                $others[] = date('g:i A', $os) . ' ' . $o['service'];
                if ($s0 < $oe && $e0 > $os) $clash = true;
            }
        }
        $showPaid = $a['payment_status'] !== 'paid' && $a['status'] !== 'cancelled' && $a['payment_method'] !== 'cash';
    ?>
      <div class="ac" data-status="<?php echo e($a['status']); ?>">
        <div class="ac-top">
          <strong><?php echo e($a['service']); ?></strong>
          <span class="pill <?php echo e($a['status']); ?>"><?php echo e(statusLabel($a)); ?></span>
        </div>
        <div class="ac-line"><?php echo e($when); ?> · <?php echo e($a['duration']); ?> · ₱<?php echo number_format($a['price']); ?> · <?php echo e($payTxt); ?><?php echo $a['payment_status'] === 'paid' ? ' · Paid' : ''; ?></div>

        <div class="ac-cust">
          <small>Customer</small>
          <b><?php echo e($a['fullname']); ?></b><br>
          ✉ <?php echo e($a['email']); ?><?php if (!empty($a['phone'])): ?> · 📞 <?php echo e($a['phone']); ?><?php endif; ?>
          <?php if ((int)$a['noshows'] > 0): ?><br><span style="color:#E8B64A">⚠ <?php echo (int)$a['noshows']; ?> previous no-show<?php echo (int)$a['noshows'] > 1 ? 's' : ''; ?></span><?php endif; ?>
        </div>

        <?php if (!empty($a['notes'])): ?><div class="ac-note">📝 “<?php echo e($a['notes']); ?>”</div><?php endif; ?>
        <?php if ($a['status'] === 'cancelled' && !empty($a['decline_reason'])): ?><div class="ac-reason">❌ <?php echo e($a['decline_reason']); ?></div><?php endif; ?>

        <?php if ($a['status'] === 'pending'): ?>
          <?php if ($clash): ?>
            <div class="ac-warn">⚠ Not free: you have another booking at this time (<?php echo e(implode(', ', $others)); ?>).</div>
          <?php elseif ($others): ?>
            <div class="ac-free">✅ Free at this time. Your other bookings that day: <?php echo e(implode(', ', $others)); ?>.</div>
          <?php else: ?>
            <div class="ac-free">✅ You are free at this time. No other bookings that day.</div>
          <?php endif; ?>
        <?php endif; ?>

        <div class="ac-btns">
          <?php if ($a['status'] === 'pending'): ?>
            <button class="btn accept" data-act="accept" data-id="<?php echo (int)$a['id']; ?>">Accept</button>
            <button class="btn decline" data-act="decline" data-id="<?php echo (int)$a['id']; ?>">Decline</button>
          <?php elseif ($a['status'] === 'confirmed'): ?>
            <button class="btn accept" data-act="complete" data-id="<?php echo (int)$a['id']; ?>">Mark done</button>
            <button class="btn decline" data-act="decline" data-id="<?php echo (int)$a['id']; ?>">Cancel</button>
            <?php $startTs = strtotime($a['appt_date'] . ' ' . $a['appt_time']); ?>
            <button class="btn ghost" data-act="noshow" data-id="<?php echo (int)$a['id']; ?>" data-start="<?php echo $startTs * 1000; ?>"<?php echo $startTs > time() ? ' disabled title="Available after the appointment time starts"' : ''; ?>>No-show</button>
          <?php endif; ?>
          <?php if ($showPaid): ?><button class="btn ghost" data-act="paid" data-id="<?php echo (int)$a['id']; ?>">Payment received</button><?php endif; ?>
          <button class="btn ghost" data-act="history" data-id="<?php echo (int)$a['id']; ?>">History</button>
        </div>
      </div>
    <?php endforeach; endif; ?>
    </div>
    <div class="empty" id="tabEmpty" hidden><span>🍃</span><p>Nothing here yet.</p></div>
    </div>

    <div id="calView" hidden>
      <div class="cal-bar">
        <button type="button" class="cal-nav" id="calPrev" aria-label="Previous month">‹</button>
        <h3 class="cal-title" id="calTitle"></h3>
        <button type="button" class="cal-nav" id="calToday">Today</button>
        <button type="button" class="cal-nav" id="calNext" aria-label="Next month">›</button>
      </div>
      <div class="cal-grid" id="calGrid"></div>
      <div class="cal-legend">
        <span><i style="background:#E8B64A"></i>Pending</span>
        <span><i style="background:#86B88F"></i>Booked</span>
        <span><i style="background:#6A9AD1"></i>Done</span>
      </div>
      <div class="day-panel" id="dayPanel"></div>
    </div>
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
        confirmButtonColor: '#8FA894',
        confirmButtonText: 'Continue',
        timer: 3000,
        timerProgressBar: true
      }).then(() => {
        window.history.replaceState({}, document.title, window.location.pathname);
      });
    }

    if (success === 'register' && name && role) {
      Swal.fire({
        icon: 'success',
        title: '🎉 Account Created!',
        text: 'Welcome ' + name + '! Your ' + role + ' account has been successfully created.',
        confirmButtonColor: '#8FA894',
        confirmButtonText: 'Continue',
        timer: 4000,
        timerProgressBar: true
      }).then(() => {
        window.history.replaceState({}, document.title, window.location.pathname);
      });
    }
  });
</script>

<script src="history.js"></script>
<script>
  // ---- filter tabs ----
  document.getElementById('tabs').addEventListener('click', function (e) {
    const b = e.target.closest('.tab'); if (!b) return;
    document.querySelectorAll('.tab').forEach(x => x.classList.toggle('on', x === b));
    let shown = 0;
    document.querySelectorAll('#apptList .ac').forEach(c => {
      const ok = b.dataset.f === 'all' || c.dataset.status === b.dataset.f;
      c.hidden = !ok; if (ok) shown++;
    });
    document.getElementById('tabEmpty').hidden = shown > 0;
  });

  // ---- accept / decline / done / paid ----
  async function call(id, action, extra) {
    const r = await fetch('staff_action.php', { method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify(Object.assign({ id, action }, extra || {})) });
    return r.json();
  }

  document.addEventListener('click', async function (e) {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const id = +b.dataset.id, act = b.dataset.act;
    if (act === 'history') return showHistory(id);
    let extra = {}, msg = '';

    if (act === 'decline') {
      const r = await Swal.fire({ icon:'warning', title:'Decline this booking?',
        input:'textarea', inputPlaceholder:'Reason for the customer (optional)', inputAttributes:{ maxlength:200 },
        showCancelButton:true, confirmButtonText:'Yes, decline', cancelButtonText:'Back', confirmButtonColor:'#C4657E' });
      if (!r.isConfirmed) return;
      extra.reason = r.value || ''; msg = 'Booking declined';
    } else if (act === 'accept') {
      msg = 'Booking accepted';
    } else if (act === 'complete') {
      const r = await Swal.fire({ icon:'question', title:'Mark as done?', showCancelButton:true,
        confirmButtonText:'Yes, done', confirmButtonColor:'#7fae89' });
      if (!r.isConfirmed) return;
      msg = 'Marked as completed';
    } else if (act === 'noshow') {
      const r = await Swal.fire({ icon:'warning', title:'Mark as no-show?',
        text:'The customer did not arrive. After ' + <?php echo (int)NO_SHOW_LIMIT; ?> + ' no-shows they can no longer choose Cash at spa.',
        showCancelButton:true, confirmButtonText:'Yes, no-show', cancelButtonText:'Back', confirmButtonColor:'#C4657E' });
      if (!r.isConfirmed) return;
      msg = 'Marked as no-show';
    } else if (act === 'paid') {
      const r = await Swal.fire({ icon:'question', title:'Payment received?', text:'Only confirm after you saw the money / reference.',
        showCancelButton:true, confirmButtonText:'Yes, received', confirmButtonColor:'#7fae89' });
      if (!r.isConfirmed) return;
      msg = 'Payment marked as paid';
    }

    b.disabled = true;
    try {
      const res = await call(id, act, extra);
      if (!res.ok) { b.disabled = false; return Swal.fire({ icon:'error', title:'Oops!', text:res.msg, confirmButtonColor:'#E88FA6' }); }
      if (act === 'accept') {
        await Swal.fire({ icon:'success', title:'Booking accepted',
          text: res.notified ? 'The customer was notified in their dashboard.' : 'Saved, but the notification could not be sent.',
          timer:2200, showConfirmButton:false });
      } else {
        await Swal.fire({ icon:'success', title:msg, timer:1100, showConfirmButton:false });
      }
      location.reload();
    } catch (err) {
      b.disabled = false;
      Swal.fire({ icon:'error', title:'Network error', text:'Please try again.', confirmButtonColor:'#E88FA6' });
    }
  });
</script>

<script>
  /* ================= CALENDAR VIEW ================= */
  const $ = id => document.getElementById(id);
  const CAL = <?php echo json_encode($calData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
  const MONTHS = ["January","February","March","April","May","June","July","August","September","October","November","December"];
  const DOW = ["Sun","Mon","Tue","Wed","Thu","Fri","Sat"];
  const pad2 = n => String(n).padStart(2, "0");
  const ymd = (y, m, d) => y + "-" + pad2(m + 1) + "-" + pad2(d);
  const todayKey = (() => { const d = new Date(); return ymd(d.getFullYear(), d.getMonth(), d.getDate()); })();
  const toMin = t => { const [h, m] = t.split(":").map(Number); return h * 60 + m; };
  const fmtMin = n => { const h = Math.floor(n / 60), m = n % 60; return ((h % 12) || 12) + ":" + pad2(m) + (h < 12 ? " AM" : " PM"); };
  const mk = (tag, cls, txt) => { const e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; };

  let calY, calM, selKey = todayKey;
  (function () { const d = new Date(); calY = d.getFullYear(); calM = d.getMonth(); })();
  try { const k = sessionStorage.getItem("gbSel"); if (k) { selKey = k; calY = +k.slice(0, 4); calM = +k.slice(5, 7) - 1; } } catch (e) {}

  const dayAppts = key => CAL.filter(a => a.date === key && a.status !== "cancelled").sort((a, b) => a.time.localeCompare(b.time));

  function renderCal() {
    $("calTitle").textContent = MONTHS[calM] + " " + calY;
    const grid = $("calGrid"); grid.innerHTML = "";
    DOW.forEach(d => grid.appendChild(mk("div", "cal-dow", d)));
    const first = new Date(calY, calM, 1).getDay(), days = new Date(calY, calM + 1, 0).getDate();
    for (let i = 0; i < first; i++) grid.appendChild(mk("div", "cal-day blank"));
    for (let d = 1; d <= days; d++) {
      const key = ymd(calY, calM, d), list = dayAppts(key);
      const cell = mk("button", "cal-day" + (key === todayKey ? " today" : "") + (key === selKey ? " sel" : "") + (list.length ? " has" : ""));
      cell.type = "button"; cell.dataset.key = key;
      cell.appendChild(mk("span", "cal-num", d));
      list.slice(0, 2).forEach(a => cell.appendChild(mk("span", "cal-ev st-" + a.status, fmtMin(toMin(a.time)).replace(" ", "") + " " + a.service)));
      if (list.length > 2) cell.appendChild(mk("span", "cal-more", "+" + (list.length - 2) + " more"));
      grid.appendChild(cell);
    }
    renderDay();
  }

  function freeGaps(list) {
    const busy = list.filter(a => a.status === "pending" || a.status === "confirmed")
      .map(a => [toMin(a.time), toMin(a.time) + a.mins]).sort((x, y) => x[0] - y[0]);
    const gaps = []; let cur = 9 * 60;
    busy.forEach(([s, e]) => { if (s - cur >= 30) gaps.push([cur, s]); cur = Math.max(cur, e); });
    if (18 * 60 - cur >= 30) gaps.push([cur, 18 * 60]);
    return gaps;
  }

  function renderDay() {
    const panel = $("dayPanel"); panel.innerHTML = "";
    const [y, m, d] = selKey.split("-").map(Number);
    const dt = new Date(y, m - 1, d), list = dayAppts(selKey);
    panel.appendChild(mk("h3", "", DOW[dt.getDay()] + ", " + MONTHS[m - 1] + " " + d + ", " + y + (selKey === todayKey ? " (Today)" : "")));

    if (selKey >= todayKey) {
      const gaps = freeGaps(list);
      panel.appendChild(gaps.length
        ? mk("div", "day-free", "✅ Free: " + gaps.map(g => fmtMin(g[0]) + " – " + fmtMin(g[1])).join(" · "))
        : mk("div", "day-busy", "You are fully booked on this day."));
    }
    if (!list.length) { panel.appendChild(mk("div", "day-busy", "No bookings on this day.")); return; }

    list.forEach(a => {
      const row = mk("div", "day-item");
      const t = mk("div", "day-time", fmtMin(toMin(a.time)));
      t.appendChild(mk("small", "", "to " + fmtMin(toMin(a.time) + a.mins)));
      const body = mk("div");
      const title = mk("div", "day-title");
      title.append(mk("span", "", a.service), mk("span", "pill " + a.status, a.label));
      body.appendChild(title);
      body.appendChild(mk("div", "day-meta", "👤 " + a.customer + " · ✉ " + a.email + (a.phone ? " · 📞 " + a.phone : "")));
      body.appendChild(mk("div", "day-meta", "💳 " + a.pay + (a.paid ? " · Paid" : "")));
      if (a.notes) body.appendChild(mk("div", "ac-note", "📝 “" + a.notes + "”"));
      const btns = mk("div", "ac-btns");
      const add = (txt, cls, act, startTs) => { const b = mk("button", "btn " + cls, txt); b.type = "button"; b.dataset.act = act; b.dataset.id = a.id;
        if (startTs && Date.now() < startTs) { b.disabled = true; b.dataset.start = startTs; b.title = "Available after the appointment time starts"; }
        btns.appendChild(b); };
      if (a.status === "pending") { add("Accept", "accept", "accept"); add("Decline", "decline", "decline"); }
      if (a.status === "confirmed") { add("Mark done", "accept", "complete"); add("Cancel", "decline", "decline"); add("No-show", "ghost", "noshow", a.startTs); }
      add("History", "ghost", "history");
      body.appendChild(btns);
      row.append(t, body); panel.appendChild(row);
    });
  }

  function setView(v) {
    $("listView").hidden = v !== "list"; $("calView").hidden = v !== "calendar";
    document.querySelectorAll("#viewToggle .vt").forEach(b => b.classList.toggle("on", b.dataset.view === v));
    try { sessionStorage.setItem("gbView", v); } catch (e) {}
    if (v === "calendar") renderCal();
  }

  $("viewToggle").addEventListener("click", e => { const b = e.target.closest(".vt"); if (b) setView(b.dataset.view); });
  $("calPrev").addEventListener("click", () => { calM--; if (calM < 0) { calM = 11; calY--; } renderCal(); });
  $("calNext").addEventListener("click", () => { calM++; if (calM > 11) { calM = 0; calY++; } renderCal(); });
  $("calToday").addEventListener("click", () => { const d = new Date(); calY = d.getFullYear(); calM = d.getMonth(); selKey = todayKey; renderCal(); });
  $("calGrid").addEventListener("click", e => {
    const c = e.target.closest(".cal-day"); if (!c || c.classList.contains("blank")) return;
    selKey = c.dataset.key; try { sessionStorage.setItem("gbSel", selKey); } catch (e2) {}
    renderCal();
  });

  let startView = "list"; try { startView = sessionStorage.getItem("gbView") || "list"; } catch (e) {}
  if (startView === "calendar") setView("calendar");
</script>
<script>
  // enable the No-show button as soon as the appointment time starts (no refresh needed)
  setInterval(function () {
    document.querySelectorAll('button[data-act="noshow"][data-start]').forEach(function (b) {
      if (b.disabled && Date.now() >= Number(b.dataset.start)) { b.disabled = false; b.removeAttribute('title'); }
    });
  }, 15000);
</script>
</body>
</html>