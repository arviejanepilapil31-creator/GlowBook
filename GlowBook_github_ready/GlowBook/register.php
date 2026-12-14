<?php
session_start();
if(isset($_SESSION['user_id'])) {
    if($_SESSION['role'] == 'admin') header("Location: admin_dashboard.php");
    elseif($_SESSION['role'] == 'staff') header("Location: staff_dashboard.php");
    else header("Location: customer_dashboard.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GlowBook — Create Account</title>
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
    display:flex;
    align-items:flex-start;
    justify-content:center;
    padding:20px 32px;
    position:relative;
    overflow-x:hidden;
    background: url('images/spa-bg.jpg') no-repeat center center fixed;
    background-size: cover;
  }

  body::before{
    content: '';
    position:absolute;
    top:0;
    left:0;
    width:100%;
    height:100%;
    background: rgba(0,0,0,0.35);
    z-index:0;
  }

  .wrap{
    position:relative;
    margin:auto;
    width:100%;
    max-width:860px;
    z-index:1;
    animation: fadeInUp 0.8s ease;
  }

  @keyframes fadeInUp{
    from{ opacity:0; transform:translateY(30px); }
    to{ opacity:1; transform:translateY(0); }
  }

  .mark{
    display:flex;
    flex-direction:column;
    align-items:center;
    margin-bottom:16px;
  }

  .mark-glyph{
    width:44px;
    height:44px;
    border-radius:50%;
    background: radial-gradient(circle at 35% 30%, var(--pink-soft), var(--pink) 55%, var(--pink-deep) 100%);
    box-shadow: 0 0 24px rgba(232,143,166,0.5);
    margin-bottom:10px;
    display:flex;
    align-items:center;
    justify-content:center;
    transition: all 0.3s ease;
  }

  .mark-glyph:hover{
    transform: scale(1.05);
    box-shadow: 0 0 40px rgba(232,143,166,0.6);
  }

  .mark-glyph svg{
    width:28px;
    height:28px;
    stroke:#FFFFFF;
    fill:none;
    stroke-width:1.6;
    stroke-linecap:round;
    stroke-linejoin:round;
  }

  h1{
    font-family:'Fraunces', serif;
    font-weight:500;
    font-size:30px;
    letter-spacing:0.01em;
    margin:0 0 6px;
    color:#FFFFFF;
    text-shadow: 0 2px 12px rgba(0,0,0,0.3);
  }

  .tagline{
    font-size:13px;
    color:rgba(255,255,255,0.85);
    letter-spacing:0.04em;
    margin:0;
    text-shadow: 0 2px 8px rgba(0,0,0,0.2);
  }

  .card{
    background: var(--card-bg);
    border:1px solid rgba(255,255,255,0.2);
    border-radius:20px;
    padding:28px 36px 22px;
    backdrop-filter: blur(25px);
    box-shadow: 0 20px 60px rgba(0,0,0,0.25);
    transition: all 0.3s ease;
  }

  .card:hover{
    box-shadow: 0 25px 80px rgba(0,0,0,0.3);
  }

  .field{
    margin-bottom:0;
  }

  /* landscape (two-column) form */
  .form-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:16px 24px;
    align-items:start;
  }
  .form-grid .full{ grid-column:1 / -1; }
  .form-grid .submit-cell{ align-self:end; }
  .form-grid .submit-cell button.submit{ margin-top:0; }
  .form-grid .staff-note{ margin:0; }
  .footer-links{
    display:flex;
    justify-content:center;
    align-items:center;
    gap:22px;
    margin-top:18px;
  }
  .footer-links .signin, .footer-links .back-link{ margin:0; }
  @media (max-width: 720px){
    .form-grid{ grid-template-columns:1fr; }
    .footer-links{ flex-direction:column; gap:8px; }
  }

  label{
    display:block;
    font-size:12px;
    font-weight:500;
    letter-spacing:0.03em;
    color:#333333;
    margin-bottom:6px;
    text-transform:uppercase;
  }

  input{
    width:100%;
    padding:11px 14px;
    background: rgba(255,255,255,0.85) !important;
    border:1.5px solid rgba(0,0,0,0.12);
    border-radius:12px;
    color:#1a1a1a !important;
    font-family:'Inter', sans-serif;
    font-size:14.5px;
    outline:none;
    transition: all 0.3s ease;
  }

  input::placeholder{ 
    color: #888888 !important; 
  }

  input:focus{
    border-color: var(--pink);
    background: #FFFFFF !important;
    box-shadow: 0 0 0 4px rgba(232,143,166,0.15);
  }

  input:-webkit-autofill,
  input:-webkit-autofill:hover,
  input:-webkit-autofill:focus,
  input:-webkit-autofill:active{
    -webkit-box-shadow: 0 0 0 30px #FFFFFF inset !important;
    -webkit-text-fill-color: #1a1a1a !important;
    border-color: rgba(0,0,0,0.15);
  }

  .error-msg{
    background: #fde8ea;
    color: #a84a5a;
    padding: 10px 14px;
    border-radius: 12px;
    margin-bottom: 18px;
    font-size: 13px;
    border-left: 3px solid var(--pink-deep);
  }
  .error-msg a{ color: var(--pink-deep); font-weight:600; }

  .password-hint{
    font-size:11px;
    color:#666666;
    margin-top:6px;
  }

  button.submit{
    width:100%;
    padding:14px;
    border:none;
    border-radius:12px;
    background: linear-gradient(135deg, var(--pink-soft), var(--pink));
    color:#4A1E2C;
    font-family:'Inter', sans-serif;
    font-weight:600;
    font-size:14.5px;
    cursor:pointer;
    box-shadow: 0 6px 25px rgba(232,143,166,0.35);
    transition: all 0.3s ease;
    margin-top:8px;
    letter-spacing:0.3px;
  }
  button.submit:hover{
    transform: translateY(-2px);
    box-shadow: 0 10px 35px rgba(232,143,166,0.45);
  }
  button.submit:active{ transform: scale(0.98); }

  .signin{
    text-align:center;
    margin-top:22px;
    font-size:13.5px;
    color:#555555;
  }
  .signin a{
    color:var(--pink-deep);
    text-decoration:none;
    font-weight:500;
    transition: color 0.3s;
  }
  .signin a:hover{ color:#a85a6e; text-decoration:underline; }

  .back-link{
    display:block;
    text-align:center;
    margin-top:12px;
    font-size:13px;
    color:#777777;
    text-decoration:none;
    transition: color 0.3s;
  }
  .back-link:hover{ color:var(--pink-deep); }

  @media (max-width: 420px){
    .card{ padding:26px 20px; }
  }

  .choice{display:flex;gap:10px;flex-wrap:wrap}
  .choice .opt{flex:1;min-width:130px;display:flex;align-items:center;gap:8px;padding:11px 12px;border:1.5px solid rgba(0,0,0,.12);border-radius:12px;background:#fff;cursor:pointer;font-size:14px;font-weight:500;text-transform:none;letter-spacing:0;transition:all .2s}
  .choice .opt:has(input:checked){border-color:#E88FA6;background:#fff5f8;box-shadow:0 0 0 3px rgba(232,143,166,.18)}
  .choice input{width:auto;margin:0;accent-color:#C4657E}
  .staff-note{margin:4px 0 14px;padding:10px 12px;border-radius:12px;background:#fff8e6;color:#6b5a2a;font-size:13px}
  [hidden]{display:none!important}
</style>
<link rel="stylesheet" href="glow.css">
</head>
<body>

<div class="wrap">
  <div class="mark">
    <div class="mark-glyph">
      <svg viewBox="0 0 24 24">
        <path d="M12 21c-4-1.2-6-4.4-6-8 3 0 5 1.3 6 3.4C13 14.3 15 13 18 13c0 3.6-2 6.8-6 8z"/>
        <path d="M12 13c-2.6-.9-4-3.1-4-5.5 0-1 .2-1.9.6-2.7C10.3 5.4 11.3 6.7 12 8.2c.7-1.5 1.7-2.8 3.4-3.4.4.8.6 1.7.6 2.7 0 2.4-1.4 4.6-4 5.5z"/>
        <path d="M12 13v8"/>
      </svg>
    </div>
    <h1>GlowBook</h1>
    <p class="tagline">Create your account</p>
  </div>

  <?php if(isset($_GET['error'])): ?>
    <div class="error-msg"><?php echo htmlspecialchars($_GET['error']); ?></div>
  <?php endif; ?>

  <div class="card">
    <form action="register_process.php" method="POST" autocomplete="off" class="form-grid">

      <div class="field full">
        <label>I am registering as</label>
        <?php $t = $_GET['type'] ?? ''; ?>
        <div class="choice">
          <?php if ($t !== 'staff'): ?>
          <label class="opt"><input type="radio" name="account_type" value="customer" checked> 💆 Customer</label>
          <?php endif; ?>
          <?php if ($t !== 'customer'): ?>
          <label class="opt"><input type="radio" name="account_type" value="staff" <?php echo $t === 'staff' ? 'checked' : ''; ?>> 🧑‍⚕️ Staff / Therapist</label>
          <?php endif; ?>
        </div>
      </div>

      <div class="field full" id="genderField" hidden>
        <label>Are you a girl or a boy therapist?</label>
        <div class="choice">
          <label class="opt"><input type="radio" name="gender" value="female"> 👩 Female</label>
          <label class="opt"><input type="radio" name="gender" value="male"> 👨 Male</label>
        </div>
        <div class="password-hint">Customers use this when they choose a girl or boy therapist.</div>
      </div>

      <div class="field">
        <label>Full Name</label>
        <input type="text" name="fullname" placeholder="Enter your full name" required>
      </div>

      <div class="field">
        <label>Email Address</label>
        <input type="email" name="email" placeholder="Enter your email address" required>
      </div>

      <div class="field">
        <label>Mobile Number</label>
        <input type="tel" name="phone" placeholder="09XX XXX XXXX" required pattern="[0-9+\-\s()]{7,20}">
      </div>

      <div class="field">
        <label>Password</label>
        <input type="password" name="password" placeholder="Create a password" required minlength="8">
        <div class="password-hint">Minimum 8 characters</div>
      </div>

      <div class="field">
        <label>Confirm Password</label>
        <input type="password" name="confirm_password" placeholder="Confirm your password" required>
      </div>

      <div class="staff-note full" id="staffNote" hidden>ℹ️ Staff accounts must be approved by an admin before you can log in.</div>

      <div class="submit-cell">
        <button type="submit" class="submit">✨ Create Account</button>
      </div>
    </form>

    <div class="footer-links">
      <div class="signin">Already have an account? <a href="index.php">Sign in here</a></div>
      <a href="index.php" class="back-link">← Back to Login</a>
    </div>
  </div>
</div>

<script>
  (function () {
    const types = document.querySelectorAll('input[name="account_type"]');
    const gField = document.getElementById('genderField');
    const note = document.getElementById('staffNote');
    const gInputs = document.querySelectorAll('input[name="gender"]');
    function sync() {
      const staff = document.querySelector('input[name="account_type"]:checked').value === 'staff';
      gField.hidden = !staff; note.hidden = !staff;
      gInputs.forEach(i => { i.required = staff; if (!staff) i.checked = false; });
    }
    types.forEach(t => t.addEventListener('change', sync));
    sync();
  })();
</script>

<script>
  document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const error = urlParams.get('error');

    if (error) {
      Swal.fire({
        icon: 'error',
        title: 'Registration Failed!',
        text: error,
        confirmButtonColor: '#E88FA6',
        confirmButtonText: 'Try Again'
      }).then(() => {
        window.history.replaceState({}, document.title, window.location.pathname);
      });
    }
  });
</script>

</body>
</html>