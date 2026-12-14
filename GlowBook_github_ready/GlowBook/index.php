<?php
session_start();
require_once 'database.php';
$errors = [
  'notfound' => "Account not found! Please <a href='register.php'>register here</a> first.",
  'badpass'  => "Incorrect password! Please try again.",
  'approval' => "Your staff account is waiting for admin approval. Please try again later.",
];
$errorHtml = $errors[$_GET['error'] ?? ''] ?? '';

// Check if user is already logged in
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
<title>GlowBook — Sign in</title>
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
    align-items:center;
    justify-content:center;
    padding:32px;
    position:relative;
    overflow:hidden;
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
    width:100%;
    max-width:400px;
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
    margin-bottom:28px;
  }

  .mark-glyph{
    width:56px;
    height:56px;
    border-radius:50%;
    background: radial-gradient(circle at 35% 30%, var(--pink-soft), var(--pink) 55%, var(--pink-deep) 100%);
    box-shadow: 0 0 24px rgba(232,143,166,0.5);
    margin-bottom:16px;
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
    padding:32px;
    backdrop-filter: blur(25px);
    box-shadow: 0 20px 60px rgba(0,0,0,0.25);
    transition: all 0.3s ease;
  }

  .card:hover{
    box-shadow: 0 25px 80px rgba(0,0,0,0.3);
  }

  .field{
    margin-bottom:20px;
  }

  label{
    display:block;
    font-size:12px;
    font-weight:500;
    letter-spacing:0.03em;
    color:#333333;
    margin-bottom:8px;
    text-transform:uppercase;
  }

  input[type="email"],
  input[type="password"]{
    width:100%;
    padding:13px 14px;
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
    letter-spacing:0.3px;
    margin-top:8px;
  }
  button.submit:hover{
    transform: translateY(-2px);
    box-shadow: 0 10px 35px rgba(232,143,166,0.45);
  }
  button.submit:active{ transform: scale(0.98); }

  .signup{
    text-align:center;
    margin-top:26px;
    font-size:13.5px;
    color:#555555;
  }
  .signup a{
    color:var(--pink-deep);
    text-decoration:none;
    font-weight:500;
    transition: color 0.3s;
  }
  .signup a:hover{ color:#a85a6e; text-decoration:underline; }

  @media (max-width: 420px){
    .card{ padding:26px 20px; }
  }
</style>
<link rel="stylesheet" href="glow.css">
<style>
  /* Email + Password: same look as the role cards (Customer / Staff / Admin) */
  input.role-input{
    background:#3b2730 !important;
    border:1px solid #5a424c !important;
    border-radius:16px !important;
    padding:16px 18px !important;
    color:#F6E9EE !important;
    font-size:15px !important;
    box-shadow:none !important;
  }
  input.role-input::placeholder{ color:#b79ba6 !important; }
  input.role-input:hover{ border-color:#7a5866 !important; }
  input.role-input:focus{
    background:#432d37 !important;
    border-color:#EE97AE !important;
    box-shadow:0 0 0 3px rgba(238,151,174,.18) !important;
  }
  input.role-input:-webkit-autofill,
  input.role-input:-webkit-autofill:hover,
  input.role-input:-webkit-autofill:focus{
    -webkit-box-shadow:0 0 0 40px #3b2730 inset !important;
    -webkit-text-fill-color:#F6E9EE !important;
  }
</style>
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
    <p class="tagline">Spa appointments, made effortless</p>
  </div>

  <?php if($errorHtml): ?>
    <div class="error-msg">❌ <?php echo $errorHtml; ?></div>
  <?php endif; ?>

  <div class="card">
    <form action="login.php" method="POST" autocomplete="off">
      <input type="text" style="display:none">
      <input type="password" style="display:none">

      <div class="field">
        <label>Email</label>
        <input type="email" class="role-input" name="email" placeholder="Enter your email address" required autocomplete="email">
      </div>

      <div class="field">
        <label>Password</label>
        <input type="password" class="role-input" name="password" placeholder="Enter your password" required autocomplete="current-password">
      </div>

      <button type="submit" class="submit">Sign in</button>

      <p class="signup">New to GlowBook? <a href="register.php">Create an account</a></p>
    </form>
  </div>
</div>

<script>
  // Ask first: Customer or Staff / Therapist, then open the register page with that choice
  document.addEventListener('click', function(ev) {
    const link = ev.target.closest('a[href="register.php"]');
    if (!link) return;
    ev.preventDefault();
    Swal.fire({
      title: 'Register as',
      text: 'Choose the type of account you want to create.',
      showDenyButton: true, showCloseButton: true,
      confirmButtonText: '💆 Customer',
      denyButtonText: '🧑‍⚕️ Staff / Therapist',
      confirmButtonColor: '#E88FA6', denyButtonColor: '#C4657E',
      background: '#231520', color: '#F6E9EE'
    }).then(function(r) {
      if (r.isConfirmed) window.location.href = 'register.php?type=customer';
      else if (r.isDenied) window.location.href = 'register.php?type=staff';
    });
  });

  document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const logout = urlParams.get('logout');
    const name = urlParams.get('name');

    if (logout === 'success' && name) {
      Swal.fire({
        icon: 'info',
        title: '👋 Logged Out!',
        text: 'Goodbye ' + name + '! You have been successfully logged out.',
        confirmButtonColor: '#E88FA6',
        confirmButtonText: 'Okay',
        timer: 3000
      }).then(() => {
        window.history.replaceState({}, document.title, window.location.pathname);
      });
    }

    if (urlParams.get('notice') === 'staff_pending') {
      Swal.fire({ icon: 'success', title: 'Account created successfully!',
        text: 'Your staff account was created. An admin must approve it before you can log in.',
        confirmButtonColor: '#E88FA6' }).then(() => window.history.replaceState({}, document.title, window.location.pathname));
    }

    const error = <?php echo json_encode($errorHtml); ?>;
    if (error) {
      Swal.fire({
        icon: 'error',
        title: 'Oops!',
        html: error,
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