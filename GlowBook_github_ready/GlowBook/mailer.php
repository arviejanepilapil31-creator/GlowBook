<?php
// =====================================================================
//  GlowBook — Email notifications (uses the Brevo email API, free plan)
//  1) Create a free account at https://www.brevo.com
//  2) Brevo > Senders & IP > add and VERIFY the email you will send from
//  3) Brevo > SMTP & API > API Keys > create a key, paste it below
//  4) Change MAIL_MODE to 'api'
//  While MAIL_MODE is 'log', nothing is sent: every email is only written
//  to emails.log so you can test the whole flow safely.
// =====================================================================
require_once __DIR__ . '/database.php';

define('MAIL_MODE', 'log');                        // 'log' = test only, 'api' = really send
define('MAIL_API_KEY', '');                        // your Brevo API key (xkeysib-...)
define('MAIL_FROM_EMAIL', 'yourname@gmail.com');   // must be a sender verified in Brevo
define('MAIL_FROM_NAME', 'GlowBook Spa');
define('MAIL_VERIFY_SSL', true);                   // set false ONLY if localhost shows an SSL certificate error

$GLOBALS['MAIL_LAST_ERROR'] = '';
function mailLastError(): string { return $GLOBALS['MAIL_LAST_ERROR']; }

/** Sends one email. Never throws. Returns true when sent (or logged in log mode). */
function sendMail(string $toEmail, string $toName, string $subject, string $html, string $text = ''): bool {
    $GLOBALS['MAIL_LAST_ERROR'] = '';
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) { $GLOBALS['MAIL_LAST_ERROR'] = 'Invalid recipient email'; return false; }
    if ($text === '') $text = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>|<\/tr>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));

    // ---- log mode (testing) ----
    if (MAIL_MODE !== 'api' || MAIL_API_KEY === '') {
        $entry = "==== " . date('Y-m-d H:i:s') . " ====\nTo: $toName <$toEmail>\nSubject: $subject\n\n$text\n\n";
        $ok = @file_put_contents(__DIR__ . '/emails.log', $entry, FILE_APPEND | LOCK_EX) !== false;
        if (!$ok) $GLOBALS['MAIL_LAST_ERROR'] = 'Could not write emails.log';
        return $ok;
    }

    // ---- real sending through the Brevo API ----
    if (!function_exists('curl_init')) { $GLOBALS['MAIL_LAST_ERROR'] = 'PHP cURL extension is not enabled'; return false; }
    $payload = [
        'sender'      => ['name' => MAIL_FROM_NAME, 'email' => MAIL_FROM_EMAIL],
        'to'          => [['email' => $toEmail, 'name' => $toName]],
        'subject'     => $subject,
        'htmlContent' => $html,
        'textContent' => $text,
    ];
    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => MAIL_VERIFY_SSL,
        CURLOPT_HTTPHEADER     => ['accept: application/json', 'content-type: application/json', 'api-key: ' . MAIL_API_KEY],
        CURLOPT_POSTFIELDS     => json_encode($payload),
    ]);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($res === false) { $GLOBALS['MAIL_LAST_ERROR'] = "Connection error: $err"; error_log('Mail: ' . $err); return false; }
    if ($code < 200 || $code >= 300) { $GLOBALS['MAIL_LAST_ERROR'] = "Brevo said ($code): $res"; error_log('Mail: ' . $res); return false; }
    return true;
}

/** Email the customer that their booking was approved (accepted) by the therapist. */
function notifyBookingApproved(PDO $pdo, array $a): bool {
    $c = $pdo->prepare("SELECT fullname, email FROM users WHERE id = ?");
    $c->execute([$a['user_id']]);
    $cust = $c->fetch();
    if (!$cust) return false;

    $t = $pdo->prepare("SELECT fullname FROM users WHERE id = ?");
    $t->execute([$a['staff_id']]);
    $therapist = $t->fetchColumn() ?: 'our therapist';

    $when  = date('l, F j, Y', strtotime($a['appt_date'])) . ' at ' . date('g:i A', strtotime($a['appt_time']));
    $pays  = ['cash' => 'Cash at the spa', 'gcash' => 'GCash', 'maya' => 'Maya'];
    $pay   = $pays[$a['payment_method']] ?? '';
    $paySt = ['unpaid' => 'Please pay at the spa', 'for_verification' => 'We will verify your payment', 'paid' => 'Paid'][$a['payment_status']] ?? '';

    $row = fn($k, $v) => '<tr><td style="padding:8px 0;color:#8B717C;width:130px">' . $k . '</td><td style="padding:8px 0;font-weight:600;color:#3D2A32">' . e($v) . '</td></tr>';
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;background:#fdf1f4;padding:24px">'
          . '<div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:18px;padding:28px;border:1px solid #f4b6c6">'
          . '<h2 style="margin:0 0 4px;color:#C4657E">Your booking is approved ✅</h2>'
          . '<p style="color:#3D2A32">Hi ' . e($cust['fullname']) . ', good news! <b>' . e($therapist) . '</b> accepted your appointment.</p>'
          . '<table style="width:100%;border-collapse:collapse;border-top:1px solid #f4b6c6;border-bottom:1px solid #f4b6c6;margin:14px 0">'
          . $row('Service', $a['service']) . $row('When', $when) . $row('Duration', $a['duration'])
          . $row('Therapist', $therapist) . $row('Total', '₱' . number_format($a['price'])) . $row('Payment', $pay . ' · ' . $paySt)
          . '</table>'
          . '<p style="color:#3D2A32;font-size:14px">Please arrive about 10 minutes early. Need to change something? Log in to GlowBook and cancel or rebook.</p>'
          . '<p style="color:#8B717C;font-size:12px;margin-top:22px">GlowBook Spa · This is an automatic message.</p>'
          . '</div></div>';

    return sendMail($cust['email'], $cust['fullname'], 'Your GlowBook booking is approved', $html);
}
