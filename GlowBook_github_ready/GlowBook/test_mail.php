<?php
// Admin-only page to test the email setup. Open: localhost/glowbook/test_mail.php
session_start();
require_once 'mailer.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: index.php'); exit(); }

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $to = trim($_POST['to'] ?? '');
    $ok = sendMail($to, 'GlowBook Test', 'GlowBook test email', '<p>It works! 🎉 Your GlowBook email setup is ready.</p>');
    $result = $ok ? '✅ ' . (MAIL_MODE === 'api' && MAIL_API_KEY !== '' ? 'Sent! Check the inbox (and spam).' : 'Saved to emails.log (log mode: nothing was really sent).')
                  : '❌ Failed: ' . mailLastError();
}
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Email test</title>
<style>body{font-family:Arial,sans-serif;max-width:520px;margin:40px auto;padding:0 16px}input,button{padding:10px;font-size:15px}input{width:70%}</style></head>
<body>
<h2>GlowBook email test</h2>
<p>Mode: <b><?php echo e(MAIL_MODE); ?></b> · API key: <b><?php echo MAIL_API_KEY !== '' ? 'set' : 'not set'; ?></b> · From: <b><?php echo e(MAIL_FROM_EMAIL); ?></b></p>
<form method="post"><input type="email" name="to" placeholder="Send the test to…" required> <button>Send test</button></form>
<?php if ($result): ?><p><?php echo e($result); ?></p><?php endif; ?>
<p><a href="admin_dashboard.php">← Back to admin</a></p>
</body></html>
