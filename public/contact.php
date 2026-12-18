<?php
// Contact form handler. Verifies a Cloudflare Turnstile token, then emails the enquiry.
// Secrets and the destination address live OUTSIDE the web root and the repo:
//   /home/hmttcouk/contact-config.php   (see contact-config.sample.php in the repo root)

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, string $msg): never {
    http_response_code($code);
    echo json_encode(['ok' => $code === 200, 'message' => $msg]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405, 'Method not allowed.');

// Same-origin only
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && !preg_match('#^https://(www\.)?hmtt\.co\.uk$#', $origin)) reply(403, 'Forbidden.');

$configPath = dirname($_SERVER['DOCUMENT_ROOT']) . '/contact-config.php';
if (!is_readable($configPath)) { error_log('contact.php: config missing'); reply(500, 'Contact form is not configured yet.'); }
$cfg = require $configPath;

// Honeypot: real users never fill this in. Pretend success to bots.
if (trim((string)($_POST['website'] ?? '')) !== '') reply(200, 'Thanks, your message has been sent.');

$name    = trim((string)($_POST['name'] ?? ''));
$email   = trim((string)($_POST['email'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));
$token   = (string)($_POST['cf-turnstile-response'] ?? '');

if ($name === '' || mb_strlen($name) > 100)            reply(422, 'Please enter your name.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) reply(422, 'Please enter a valid email address.');
if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) reply(422, 'Please enter a message (10 to 5000 characters).');
if ($token === '')                                      reply(422, 'Please complete the captcha.');

// Verify the captcha with Cloudflare
$ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'secret'   => $cfg['turnstile_secret'],
        'response' => $token,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 8,
]);
$raw = curl_exec($ch);
$curlErr = curl_error($ch);
curl_close($ch);
$verdict = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($verdict)) {
    error_log('contact.php: Turnstile unreachable: ' . $curlErr);
    reply(502, 'Could not reach the captcha service. Please try again.');
}
if (empty($verdict['success'])) {
    // e.g. invalid-input-secret (wrong secret key), timeout-or-duplicate (token reused)
    error_log('contact.php: Turnstile rejected: ' . implode(',', $verdict['error-codes'] ?? ['unknown']));
    reply(400, 'Captcha check failed. Please try again.');
}

// Build the email. Strip CR/LF from anything that goes into a header.
$strip   = fn(string $s): string => trim(preg_replace('/[\r\n]+/', ' ', $s));
$subject = 'Website enquiry from ' . $strip($name);
$body    = "Name:  $name\nEmail: $email\nIP:    " . ($_SERVER['REMOTE_ADDR'] ?? '') . "\n\n$message\n";
$headers = [
    'From: HMTT website <' . $cfg['from'] . '>',
    'Reply-To: ' . $strip($name !== '' ? str_replace(['"', '<', '>'], '', $name) : '') . ' <' . $email . '>',
    'Content-Type: text/plain; charset=utf-8',
    'X-Mailer: hmtt-contact-form',
];

$sent = mail($cfg['to'], '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers), '-f' . $cfg['from']);
if (!$sent) { error_log('contact.php: mail() failed'); reply(500, 'Sorry, the message could not be sent. Please try again later.'); }

reply(200, 'Thanks, your message has been sent.');
