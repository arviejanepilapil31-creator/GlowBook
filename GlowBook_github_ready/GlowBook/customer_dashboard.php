<?php
session_start();
require_once 'database.php';
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'customer') {
    header("Location: index.php");
    exit();
}
$st = $pdo->prepare("SELECT a.*, s.fullname AS staff_name FROM appointments a LEFT JOIN users s ON s.id = a.staff_id WHERE a.user_id = ? ORDER BY a.appt_date DESC, a.appt_time DESC");
$st->execute([$_SESSION['user_id']]);
$appts = $st->fetchAll();
$cnt = ['upcoming'=>0,'completed'=>0];
foreach ($appts as $a) {
    if ($a['status']==='completed') $cnt['completed']++;
    elseif (in_array($a['status'],['pending','confirmed'])) $cnt['upcoming']++;
}
$points = $cnt['completed'] * 10;
sendDueReminders($pdo, (int)$_SESSION['user_id']);
$cashBlocked = noShowCount($pdo, (int)$_SESSION['user_id']) >= NO_SHOW_LIMIT;
try {
    $ns = $pdo->prepare("SELECT id, title, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 15");
    $ns->execute([$_SESSION['user_id']]);
    $notifs = $ns->fetchAll();
} catch (PDOException $e) { $notifs = []; }
$unread = count(array_filter($notifs, fn($n) => !$n['is_read']));
$payLabels = ['cash'=>'Cash at spa','gcash'=>'GCash','maya'=>'Maya'];
$payStatus = ['unpaid'=>'Unpaid','for_verification'=>'Awaiting verification','paid'=>'Paid'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GlowBook — Customer Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
  :root{
    --pink:#E88FA6;
    --pink-soft:#F4B6C6;
    --pink-deep:#C4657E;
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
    background: radial-gradient(circle at 35% 30%, var(--pink-soft), var(--pink) 55%, var(--pink-deep) 100%);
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
    background:rgba(232,143,166,0.2);
    color:var(--pink-deep);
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
    background:rgba(232,143,166,0.15);
    border-color:var(--pink);
    color:var(--pink-deep);
    transform:translateY(-2px);
    box-shadow: 0 4px 15px rgba(232,143,166,0.2);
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
    grid-template-columns:repeat(3,1fr);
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
    color:var(--pink-deep);
  }

  .stat-label{
    font-size:13px;
    color:var(--ink-dim);
    margin-top:4px;
  }

  .services-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
    gap:16px;
  }

  .service-card{
    background:rgba(255,255,255,0.5);
    border-radius:14px;
    padding:20px;
    text-align:center;
    border:1px solid var(--line);
    backdrop-filter:blur(10px);
    transition:all 0.3s ease;
  }
  .service-card:hover{
    transform:translateY(-5px);
    border-color:var(--pink);
    box-shadow:0 8px 30px rgba(232,143,166,0.15);
  }
  .service-card .icon{ font-size:32px; display:block; margin-bottom:8px; }
  .service-card h3{ font-size:15px; color:var(--ink); margin:0 0 4px; }
  .service-card p{ font-size:13px; color:var(--ink-dim); margin:0 0 8px; }
  .service-card .price{ font-size:18px; font-weight:600; color:var(--pink-deep); }
  .service-card .duration{ font-size:12px; color:var(--ink-dim); }

  .book-btn{
    margin-top:10px;
    padding:8px 20px;
    border:none;
    border-radius:50px;
    background:linear-gradient(135deg, var(--pink-soft), var(--pink));
    color:#4A1E2C;
    font-weight:600;
    cursor:pointer;
    transition:all 0.3s ease;
    font-family:'Inter', sans-serif;
    font-size:13px;
    box-shadow: 0 4px 15px rgba(232,143,166,0.2);
  }
  .book-btn:hover{
    transform:scale(1.05);
    box-shadow:0 6px 25px rgba(232,143,166,0.35);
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

  .no-appointments{
    text-align:center;
    padding:30px 20px;
    color:var(--ink-dim);
  }
  .no-appointments .icon{ font-size:40px; display:block; margin-bottom:10px; }

  @media (max-width: 600px){
    .stats-grid{ grid-template-columns:repeat(2,1fr); }
    .services-grid{ grid-template-columns:1fr 1fr; }
    .header{ flex-direction:column; gap:16px; text-align:center; }
  }

  .appt{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 16px;margin-bottom:10px;border:1px solid var(--line);border-radius:14px;background:rgba(255,255,255,.7);transition:transform .2s}
  .appt:hover{transform:translateY(-2px)}
  .appt-meta{font-size:12.5px;color:var(--ink-dim)}
  .appt-right{display:flex;align-items:center;gap:10px}
  .pill{display:inline-block;font-size:12.5px;font-weight:700;padding:5px 16px;border-radius:999px;background:#eee;color:#3D2A32;white-space:nowrap}
  .pill.pending{background:#E8B64A}.pill.confirmed{background:#7FAE89}
  .pill.completed{background:#6A9AD1}.pill.cancelled{background:#E88FA6}
  .cancel-btn{border:1px solid var(--pink-deep);background:transparent;color:var(--pink-deep);border-radius:10px;padding:6px 12px;font-size:12.5px;cursor:pointer}
  .cancel-btn:hover{background:var(--pink-deep);color:#fff}
  .book-btn:disabled{opacity:.6;cursor:wait}
  @media (max-width:560px){.appt{flex-direction:column;align-items:flex-start}}

  .modal-back{position:fixed;inset:0;background:rgba(40,20,28,.55);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:16px;z-index:50;overflow:auto}
  .modal-back[hidden]{display:none}
  .modal{position:relative;width:100%;max-width:520px;max-height:94vh;overflow:auto;background:#fff;border-radius:22px;padding:26px 26px 22px;box-shadow:0 30px 80px rgba(0,0,0,.35);animation:fadeInUp .3s ease}
  .modal h3{font-family:'Fraunces',serif;font-weight:500;font-size:24px;margin:0 0 2px}
  .m-sub{margin:0 0 16px;color:var(--ink-dim);font-size:13.5px}
  .m-close{position:absolute;top:14px;right:16px;border:none;background:none;font-size:26px;line-height:1;color:var(--ink-dim);cursor:pointer}
  .m-label{display:block;font-size:12px;font-weight:600;letter-spacing:.03em;text-transform:uppercase;color:#444;margin:16px 0 8px}
  .m-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  .modal input[type=date],.modal select,.modal textarea,.modal input[type=text]{width:100%;padding:11px 12px;border:1.5px solid rgba(0,0,0,.12);border-radius:12px;font:inherit;font-size:14px;color:#1a1a1a;background:#fff;outline:none}
  .modal input:focus,.modal select:focus,.modal textarea:focus{border-color:var(--pink);box-shadow:0 0 0 4px rgba(232,143,166,.15)}
  .modal textarea{resize:vertical;min-height:70px}
  .seg{display:flex;gap:8px;flex-wrap:wrap}
  .seg button{flex:1;min-width:90px;padding:10px 8px;border:1.5px solid rgba(0,0,0,.12);background:#fff;border-radius:12px;font:inherit;font-size:13.5px;cursor:pointer;transition:all .2s}
  .seg button:hover{border-color:var(--pink)}
  .seg button.on{background:linear-gradient(135deg,var(--pink-soft),var(--pink));border-color:var(--pink);color:#4A1E2C;font-weight:600}
  .staff-list{display:grid;gap:8px}
  .staff-opt{display:flex;align-items:center;gap:10px;padding:10px 12px;border:1.5px solid rgba(0,0,0,.12);border-radius:12px;cursor:pointer;font-size:14px;background:#fff;text-align:left;font:inherit}
  .staff-opt.on{border-color:var(--pink);background:#fff5f8;box-shadow:0 0 0 3px rgba(232,143,166,.15)}
  .staff-opt small{color:var(--ink-dim);margin-left:auto}
  .m-note{font-size:13px;color:var(--ink-dim);padding:10px 12px;background:#fff5f8;border-radius:12px;margin-top:10px}
  .m-empty{font-size:13.5px;color:#a84a5a;background:#fde8ea;padding:10px 12px;border-radius:12px}
  .m-total{display:flex;justify-content:space-between;align-items:center;margin:18px 0 12px;padding-top:14px;border-top:1px dashed var(--line);font-size:15px}
  .m-total strong{font-family:'Fraunces',serif;font-size:24px;color:var(--pink-deep)}
  .m-confirm{width:100%;padding:14px;border:none;border-radius:12px;background:linear-gradient(135deg,var(--pink-soft),var(--pink));color:#4A1E2C;font:inherit;font-weight:600;font-size:15px;cursor:pointer;box-shadow:0 6px 25px rgba(232,143,166,.35)}
  .m-confirm:disabled{opacity:.5;cursor:not-allowed;box-shadow:none}
  @media (max-width:480px){.m-row{grid-template-columns:1fr}.modal{padding:22px 18px}}
  .hist-btn{border:1px solid var(--line);background:#fff;color:var(--ink);border-radius:10px;padding:6px 12px;font-size:12.5px;cursor:pointer}
  .hist-btn:hover{border-color:var(--pink)}
  .addons{display:flex;flex-wrap:wrap;gap:8px}
  .addon{padding:8px 12px;border:1.5px dashed rgba(0,0,0,.2);border-radius:999px;background:#fff;font:inherit;font-size:13px;cursor:pointer;color:#3D2A32;transition:all .2s}
  .addon small{color:#8B717C}
  .addon:hover{border-color:var(--pink)}
  .addon.on{border-style:solid;border-color:var(--pink);background:linear-gradient(135deg,var(--pink-soft),var(--pink));font-weight:600}
  .addon.on small{color:#4A1E2C}

  /* ---- notification bell ---- */
  .hdr-right{display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end}
  .notif-wrap{position:relative}
  .bell-btn{position:relative;padding:9px 14px;border:1px solid rgba(255,160,190,.30);border-radius:12px;background:rgba(255,255,255,.06);color:#F6E9EE;font-size:15px;cursor:pointer;transition:all .3s ease}
  .bell-btn:hover{border-color:#EE97AE;background:rgba(238,151,174,.14);box-shadow:0 0 18px rgba(238,151,174,.3)}
  .bell-badge{position:absolute;top:-7px;right:-7px;min-width:19px;height:19px;padding:0 5px;border-radius:10px;background:#EE97AE;color:#3a1521;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;box-shadow:0 0 12px rgba(238,151,174,.7)}
  .notif-panel{display:none;position:absolute;right:0;top:50px;width:340px;max-height:380px;overflow:auto;background:#231520;border:1px solid rgba(255,160,190,.28);border-radius:16px;box-shadow:0 18px 50px rgba(0,0,0,.6),0 0 30px rgba(238,151,174,.18);z-index:50;text-align:left}
  .notif-panel.open{display:block}
  .notif-head{padding:14px 16px;border-bottom:1px solid rgba(255,160,190,.18);font-weight:600;color:#F6E9EE}
  .notif-item{padding:12px 16px;border-bottom:1px solid rgba(255,160,190,.12);border-left:3px solid transparent}
  .notif-item:last-child{border-bottom:0}
  .notif-item.unread{border-left-color:#EE97AE;background:rgba(238,151,174,.09)}
  .notif-item b{display:block;color:#F6E9EE;font-size:14px;margin-bottom:3px}
  .notif-item span{display:block;color:#BBA0AB;font-size:13px;line-height:1.4}
  .notif-item small{display:block;color:#8f7581;font-size:11.5px;margin-top:5px}
  .notif-empty{padding:22px 16px;text-align:center;color:#BBA0AB;font-size:13.5px}
  @media(max-width:600px){.notif-panel{position:fixed;left:12px;right:12px;top:80px;width:auto}}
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
        <span class="badge">Customer</span>
      </div>
    </div>
    <div class="hdr-right">
      <div class="notif-wrap">
        <button type="button" class="bell-btn" id="bellBtn" aria-label="Notifications">🔔<?php if ($unread > 0): ?><span class="bell-badge" id="bellBadge"><?php echo (int)$unread; ?></span><?php endif; ?></button>
        <div class="notif-panel" id="notifPanel">
          <div class="notif-head">Notifications</div>
          <?php if (!$notifs): ?>
            <div class="notif-empty">No notifications yet.</div>
          <?php else: foreach ($notifs as $n): ?>
            <div class="notif-item<?php echo $n['is_read'] ? '' : ' unread'; ?>">
              <b><?php echo e($n['title']); ?></b>
              <span><?php echo e($n['message']); ?></span>
              <small><?php echo e(date('M j, g:i A', strtotime($n['created_at']))); ?></small>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
      <span class="email-display">📧 <?php echo e($_SESSION['email']); ?></span>
      <a href="logout.php" class="logout-btn">🚪 Logout</a>
    </div>
  </div>

  <div class="card">
    <h2>💆 Welcome back!</h2>
    <p>Explore our services and book your next spa appointment.</p>

    <div class="stats-grid">
      <div class="stat-item">
        <div class="stat-number" id="upcomingCount"><?php echo $cnt['upcoming']; ?></div>
        <div class="stat-label">📅 Upcoming</div>
      </div>
      <div class="stat-item">
        <div class="stat-number"><?php echo $cnt['completed']; ?></div>
        <div class="stat-label">✅ Completed</div>
      </div>
      <div class="stat-item">
        <div class="stat-number"><?php echo $points; ?></div>
        <div class="stat-label">⭐ Points</div>
      </div>
    </div>
  </div>

  <div class="card">
    <h2>✨ Available Services</h2>
    <div class="services-grid">
      <div class="service-card">
        <span class="icon">💆</span>
        <h3>Full Body Massage</h3>
        <p>Relaxing massage</p>
        <div class="price">₱500</div>
        <div class="duration">⏱ 60 mins</div>
        <button class="book-btn" data-service="Full Body Massage" data-price="500" data-duration="60 mins">Book Now</button>
      </div>
      <div class="service-card">
        <span class="icon">🧖</span>
        <h3>Facial Treatment</h3>
        <p>Glowing skin</p>
        <div class="price">₱350</div>
        <div class="duration">⏱ 45 mins</div>
        <button class="book-btn" data-service="Facial Treatment" data-price="350" data-duration="45 mins">Book Now</button>
      </div>
      <div class="service-card">
        <span class="icon">🦶</span>
        <h3>Foot Spa</h3>
        <p>Pamper your feet</p>
        <div class="price">₱250</div>
        <div class="duration">⏱ 30 mins</div>
        <button class="book-btn" data-service="Foot Spa" data-price="250" data-duration="30 mins">Book Now</button>
      </div>
      <div class="service-card">
        <span class="icon">💅</span>
        <h3>Manicure & Pedicure</h3>
        <p>Nail care</p>
        <div class="price">₱300</div>
        <div class="duration">⏱ 40 mins</div>
        <button class="book-btn" data-service="Manicure & Pedicure" data-price="300" data-duration="40 mins">Book Now</button>
      </div>
      <div class="service-card">
        <span class="icon">🌿</span>
        <h3>Body Scrub</h3>
        <p>Exfoliate skin</p>
        <div class="price">₱400</div>
        <div class="duration">⏱ 50 mins</div>
        <button class="book-btn" data-service="Body Scrub" data-price="400" data-duration="50 mins">Book Now</button>
      </div>
      <div class="service-card">
        <span class="icon">🕯️</span>
        <h3>Aromatherapy</h3>
        <p>Essential oils</p>
        <div class="price">₱450</div>
        <div class="duration">⏱ 55 mins</div>
        <button class="book-btn" data-service="Aromatherapy" data-price="450" data-duration="55 mins">Book Now</button>
      </div>
    </div>
  </div>

  <div class="card">
    <h2>📋 My Appointments</h2>
    <div id="appointmentsList">
      <?php if (!$appts): ?>
      <div class="no-appointments" id="noAppointments">
        <span class="icon">📅</span>
        <p>You have no appointments yet.</p>
        <p style="font-size:13px;">Book a service above to get started!</p>
      </div>
      <?php endif; ?>
      <?php foreach ($appts as $a): ?>
      <div class="appt" data-id="<?php echo (int)$a['id']; ?>">
        <div>
          <strong><?php echo e($a['service']); ?></strong> — ₱<?php echo number_format($a['price']); ?> (<?php echo e($a['duration']); ?>)<br>
          <span class="appt-meta">📅 <?php echo date('M j, Y', strtotime($a['appt_date'])); ?> · 🕘 <?php echo date('g:i A', strtotime($a['appt_time'])); ?></span><br>
          <span class="appt-meta">💆 <?php echo $a['staff_name'] ? e($a['staff_name']) : 'To be assigned'; ?> · 💳 <?php echo e($payLabels[$a['payment_method']] ?? ''); ?> (<?php echo e($payStatus[$a['payment_status']] ?? ''); ?>)</span>
          <?php if (!empty($a['notes'])): ?><br><span class="appt-meta">📝 <?php echo e($a['notes']); ?></span><?php endif; ?>
          <?php if ($a['status']==='cancelled' && !empty($a['decline_reason'])): ?><br><span class="appt-meta" style="color:#a84a5a">❌ <?php echo e($a['decline_reason']); ?></span><?php endif; ?>
        </div>
        <div class="appt-right">
          <button class="hist-btn" data-hist="<?php echo (int)$a['id']; ?>">History</button>
          <span class="pill <?php echo e($a['status']); ?>"><?php echo e(statusLabel($a)); ?></span>
          <?php if (in_array($a['status'],['pending','confirmed'])): ?>
            <button class="cancel-btn" data-id="<?php echo (int)$a['id']; ?>">Cancel</button>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="modal-back" id="bookModal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="mTitle">
    <button type="button" class="m-close" id="mClose" aria-label="Close">×</button>
    <h3 id="mTitle">Book</h3>
    <p class="m-sub" id="mSub"></p>

    <span class="m-label">Add another service <span style="text-transform:none;font-weight:400;color:#888">(optional)</span></span>
    <div class="addons" id="mAddons"></div>

    <div class="m-row">
      <div><label class="m-label" for="mDate">Date</label><input type="date" id="mDate"></div>
      <div><label class="m-label" for="mTime">Time</label><select id="mTime"></select></div>
    </div>

    <span class="m-label">Therapist preference</span>
    <div class="seg" id="mGender">
      <button type="button" data-g="any" class="on">Any</button>
      <button type="button" data-g="female">Female</button>
      <button type="button" data-g="male">Male</button>
    </div>

    <span class="m-label">Choose therapist</span>
    <div class="staff-list" id="mStaff"><div class="m-note">Pick a date and time to see who is available.</div></div>

    <span class="m-label">Payment</span>
    <div class="seg" id="mPay">
      <button type="button" data-p="cash" class="<?php echo $cashBlocked ? '' : 'on'; ?>" <?php echo $cashBlocked ? 'disabled title="Not available after missed appointments"' : ''; ?>>Cash at spa</button>
      <button type="button" data-p="gcash" class="<?php echo $cashBlocked ? 'on' : ''; ?>">GCash</button>
      <button type="button" data-p="maya">Maya</button>
    </div>
    <?php if ($cashBlocked): ?>
      <div class="m-note">Cash at spa is turned off because of <?php echo (int)NO_SHOW_LIMIT; ?> missed appointments. Please pay with GCash or Maya.</div>
    <?php endif; ?>
    <div id="mRefWrap" <?php echo $cashBlocked ? '' : 'hidden'; ?>>
      <label class="m-label" for="mRef">Reference number</label>
      <input type="text" id="mRef" maxlength="30" placeholder="e.g. 1234567890123">
    </div>

    <label class="m-label" for="mNotes">Notes <span style="text-transform:none;font-weight:400;color:#888">(optional)</span></label>
    <textarea id="mNotes" maxlength="300" placeholder="Allergies, preferences..."></textarea>

    <div class="m-total"><span id="mTotalInfo"></span><strong id="mTotal">₱0</strong></div>
    <button type="button" class="m-confirm" id="mConfirm" disabled>Confirm Booking</button>
  </div>
</div>

<script src="history.js"></script>
<script>
(function(){
  const q = new URLSearchParams(location.search);
  if (q.get('success') !== 'register') return;
  const NAME = <?php echo json_encode($_SESSION['fullname'] ?? '', JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
  Swal.fire({
    icon:'success', title:'Account created successfully!',
    text:'Welcome to GlowBook, ' + NAME + '. You can now book your first appointment.',
    confirmButtonText:'Get started', confirmButtonColor:'#E88FA6'
  }).then(() => history.replaceState({}, document.title, location.pathname));
})();
</script>
<script>
(function(){
  const bell = document.getElementById('bellBtn'), panel = document.getElementById('notifPanel');
  const NEW = <?php echo json_encode(array_values(array_filter($notifs, fn($n) => !$n['is_read'])), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
  bell.addEventListener('click', async (ev) => {
    ev.stopPropagation();
    const opening = !panel.classList.contains('open');
    panel.classList.toggle('open');
    const badge = document.getElementById('bellBadge');
    if (opening && badge) {
      try { await fetch('notifications.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'read_all'})}); } catch(e) {}
      badge.remove();
    }
  });
  document.addEventListener('click', (ev) => { if (!panel.contains(ev.target)) panel.classList.remove('open'); });
  // pop-up for the newest unread notification (once per notification)
  if (NEW.length && sessionStorage.getItem('glowToast') !== String(NEW[0].id)) {
    sessionStorage.setItem('glowToast', String(NEW[0].id));
    Swal.fire({toast:true, position:'top-end', icon:'success', title:NEW[0].title, text:NEW[0].message,
               showConfirmButton:false, timer:7000, timerProgressBar:true});
  }
})();
</script>
<script>
(function(){
  const SERVICES = {
    'Full Body Massage':[500,60], 'Facial Treatment':[350,45], 'Foot Spa':[250,30],
    'Manicure & Pedicure':[300,40], 'Body Scrub':[400,50], 'Aromatherapy':[450,55]
  };
  const $ = id => document.getElementById(id);
  const modal = $('bookModal');
  const CASH_BLOCKED = <?php echo $cashBlocked ? 'true' : 'false'; ?>;
  const DEFAULT_PAY = CASH_BLOCKED ? 'gcash' : 'cash';
  const st = { main:null, extras:new Set(), gender:'any', staffId:0, pay:DEFAULT_PAY, free:[] };

  const names = () => [st.main, ...st.extras];
  const totals = () => names().reduce((t,n)=>({price:t.price+SERVICES[n][0], mins:t.mins+SERVICES[n][1]}), {price:0, mins:0});
  const pad = n => String(n).padStart(2,'0');
  const fmt12 = (h,m) => ((h%12)||12) + ':' + pad(m) + ' ' + (h<12?'AM':'PM');
  const alertErr = msg => Swal.fire({icon:'error', title:'Oops', text:msg, confirmButtonColor:'#E88FA6'});

  function todayStr(){ const d=new Date(); return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate()); }

  function buildTimes(){
    const {mins} = totals();
    const sel = $('mTime'), keep = sel.value;
    const isToday = $('mDate').value === todayStr();
    const now = new Date(), nowMin = now.getHours()*60 + now.getMinutes();
    sel.innerHTML = '';
    for (let t = 9*60; t + mins <= 18*60; t += 30) {
      if (isToday && t <= nowMin) continue;
      const o = document.createElement('option');
      o.value = pad(Math.floor(t/60)) + ':' + pad(t%60);
      o.textContent = fmt12(Math.floor(t/60), t%60);
      sel.appendChild(o);
    }
    if (!sel.options.length) {
      const o = document.createElement('option'); o.textContent = 'No slots left'; o.value = ''; sel.appendChild(o);
    } else if ([...sel.options].some(o=>o.value===keep)) sel.value = keep;
  }

  function refreshSummary(){
    const t = totals();
    $('mSub').textContent = names().join(' + ') + ' · ' + t.mins + ' mins';
    $('mTotal').textContent = '₱' + t.price.toLocaleString();
    $('mTotalInfo').textContent = 'Total (' + t.mins + ' mins)';
  }

  function renderAddons(){
    const box = $('mAddons'); box.innerHTML = '';
    Object.keys(SERVICES).filter(n => n !== st.main).forEach(n => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'addon' + (st.extras.has(n) ? ' on' : '');
      b.innerHTML = n + ' <small>+₱' + SERVICES[n][0] + '</small>';
      b.onclick = () => {
        st.extras.has(n) ? st.extras.delete(n) : st.extras.add(n);
        renderAddons(); refreshSummary(); buildTimes(); loadStaff();
      };
      box.appendChild(b);
    });
  }

  async function api(payload){
    const r = await fetch('book.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)});
    return r.json();
  }
  const basePayload = () => ({services:names(), date:$('mDate').value, time:$('mTime').value, gender:st.gender});

  let staffReq = 0;
  async function loadStaff(){
    const box = $('mStaff'), btn = $('mConfirm');
    const my = ++staffReq;
    st.staffId = 0; st.free = []; btn.disabled = true;
    if (!$('mDate').value || !$('mTime').value) { box.innerHTML = '<div class="m-note">Pick a date and time to see who is available.</div>'; return; }
    box.innerHTML = '<div class="m-note">Checking availability…</div>';
    try {
      const d = await api({action:'staff', ...basePayload()});
      if (my !== staffReq) return;
      if (!d.ok) { box.innerHTML = '<div class="m-empty">' + d.msg + '</div>'; return; }
      st.free = d.staff;
      if (!d.staff.length) { box.innerHTML = '<div class="m-empty">No therapist is available at that time. Please pick another time.</div>'; return; }
      box.innerHTML = '';
      const mk = (id, label, sub) => {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'staff-opt' + (id === 0 ? ' on' : '');
        b.innerHTML = '<span>' + label + '</span>' + (sub ? '<small>' + sub + '</small>' : '');
        b.onclick = () => { st.staffId = id; box.querySelectorAll('.staff-opt').forEach(x=>x.classList.remove('on')); b.classList.add('on'); };
        box.appendChild(b);
      };
      mk(0, '✨ Any available therapist', d.staff.length + ' free');
      d.staff.forEach(s => mk(s.id, '💆 ' + s.name.replace(/[&<>"']/g, ''), s.gender || ''));
      btn.disabled = false;
    } catch(e) {
      if (my === staffReq) box.innerHTML = '<div class="m-empty">Could not check availability. Try again.</div>';
    }
  }

  function openModal(name){
    st.main = name; st.extras = new Set(); st.gender = 'any'; st.pay = DEFAULT_PAY; st.staffId = 0;
    $('mTitle').textContent = 'Book ' + name;
    $('mDate').min = todayStr();
    $('mDate').value = todayStr();
    $('mNotes').value = ''; $('mRef').value = ''; $('mRefWrap').hidden = (DEFAULT_PAY === 'cash');
    document.querySelectorAll('#mGender button').forEach(b=>b.classList.toggle('on', b.dataset.g==='any'));
    document.querySelectorAll('#mPay button').forEach(b=>b.classList.toggle('on', b.dataset.p===DEFAULT_PAY));
    renderAddons(); refreshSummary(); buildTimes(); loadStaff();
    modal.hidden = false;
  }
  const closeModal = () => { modal.hidden = true; };

  // Book Now buttons
  document.querySelectorAll('.book-btn').forEach(b => b.addEventListener('click', () => openModal(b.dataset.service)));
  $('mClose').onclick = closeModal;
  modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !modal.hidden) closeModal(); });

  $('mDate').addEventListener('change', () => { buildTimes(); loadStaff(); });
  $('mTime').addEventListener('change', loadStaff);
  $('mGender').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    st.gender = b.dataset.g;
    document.querySelectorAll('#mGender button').forEach(x=>x.classList.toggle('on', x===b));
    loadStaff();
  });
  $('mPay').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    st.pay = b.dataset.p;
    document.querySelectorAll('#mPay button').forEach(x=>x.classList.toggle('on', x===b));
    $('mRefWrap').hidden = st.pay === 'cash';
  });

  $('mConfirm').addEventListener('click', async () => {
    const btn = $('mConfirm');
    if (st.pay !== 'cash' && !/^[A-Za-z0-9]{6,30}$/.test($('mRef').value.trim())) {
      return alertErr('Please enter your ' + st.pay.toUpperCase() + ' reference number (letters/numbers, at least 6).');
    }
    btn.disabled = true; btn.textContent = 'Booking…';
    try {
      const d = await api({action:'book', ...basePayload(), staff_id:st.staffId, notes:$('mNotes').value,
                           payment_method:st.pay, payment_ref:$('mRef').value.trim()});
      if (!d.ok) { btn.textContent = 'Confirm Booking'; btn.disabled = false; return alertErr(d.msg || 'Booking failed'); }
      closeModal();
      await Swal.fire({icon:'success', title:'Booked!', html:'Your appointment is set with <b>' + String(d.staff).replace(/[&<>"']/g,'') + '</b>.<br>Waiting for confirmation.',
                       confirmButtonColor:'#E88FA6'});
      location.reload();
    } catch(e) {
      btn.textContent = 'Confirm Booking'; btn.disabled = false;
      alertErr('Something went wrong. Please try again.');
    }
  });

  // Cancel
  document.querySelectorAll('.cancel-btn').forEach(b => b.addEventListener('click', async () => {
    const r = await Swal.fire({icon:'question', title:'Cancel this appointment?', showCancelButton:true,
                               confirmButtonText:'Yes, cancel', cancelButtonText:'Keep it', confirmButtonColor:'#E88FA6'});
    if (!r.isConfirmed) return;
    const d = await api({action:'cancel', id:+b.dataset.id});
    if (d.ok) location.reload(); else alertErr(d.msg || 'Could not cancel');
  }));

  // History
  document.querySelectorAll('.hist-btn').forEach(b => b.addEventListener('click', () => showHistory(b.dataset.hist)));
})();
</script>
</body>
</html>