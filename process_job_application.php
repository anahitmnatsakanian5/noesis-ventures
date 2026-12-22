<?php
// process_job_application.php: application form on careers.html (one form per role, or a general application)
require_once 'config.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json');

function respond(bool $ok, string $msg): void {
    echo json_encode(['success' => $ok, 'message' => $msg]);
    exit;
}
function field($v): string { return is_string($v) ? trim($v) : ''; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(false, 'Invalid request method.');

// Honeypot: bots fill hidden fields; pretend success and store nothing
if (field($_POST['website_url'] ?? '') !== '') respond(true, 'Thank you! Your application has been received.');

$first = field($_POST['name'] ?? '');
$last  = field($_POST['surname'] ?? '');
$email = field($_POST['email'] ?? '');
$phone = field($_POST['phone'] ?? '');
$url   = field($_POST['profile_url'] ?? '');
$note  = field($_POST['note'] ?? '');
$slug  = field($_POST['role'] ?? '');

if ($first === '' || $last === '' || $email === '') respond(false, 'Please fill in your name, surname and email.');
if (mb_strlen($first) > 100 || mb_strlen($last) > 100) respond(false, 'Name or surname is too long.');
if (mb_strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) respond(false, 'Please enter a valid email address.');
if (mb_strlen($phone) > 50) respond(false, 'The phone number is too long.');
if ($url !== '' && (mb_strlen($url) > 255 || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
    respond(false, 'Please enter a valid link starting with http:// or https://.');
}
if (mb_strlen($note) > 3000) respond(false, 'The message is too long (max 3000 characters).');

try {
    $jobId = null;
    $roleTitle = 'General application';
    if ($slug !== '') {
        if (strlen($slug) > 120) respond(false, 'This role is not available.');
        $q = $pdo->prepare('SELECT job_id, title FROM Job_Opening WHERE slug = ? AND is_open = 1');
        $q->execute([$slug]);
        $job = $q->fetch();
        if (!$job) respond(false, 'This role is no longer open.');
        $jobId = (int)$job['job_id'];
        $roleTitle = $job['title'];
    }

    // The same person applying to the same role twice in a day is stored once
    $dup = $pdo->prepare('SELECT COUNT(*) FROM Job_Application WHERE email = ? AND role_title = ? AND submitted_at > (NOW() - INTERVAL 1 DAY)');
    $dup->execute([$email, $roleTitle]);
    if ((int)$dup->fetchColumn() > 0) respond(true, 'We have already received your application. Thank you!');

    $ins = $pdo->prepare('INSERT INTO Job_Application (job_id, role_title, first_name, last_name, email, phone, profile_url, cover_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([$jobId, $roleTitle, $first, $last, $email, $phone ?: null, $url ?: null, $note ?: null]);
} catch (Throwable $e) {
    error_log('process_job_application.php error: ' . $e->getMessage());
    respond(false, 'Sorry, something went wrong. Please try again later.');
}

// Emails (after saving): failures are logged and never change the response
try {
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $html = email_template('We received your application',
        '<p>Hi ' . $e($first) . ',</p>'
        . '<p>Thank you for applying for <strong>' . $e($roleTitle) . '</strong> at Noesis Ventures. Our team will read your application and get back to you.</p>');
    $text = "Hi $first,\n\nThank you for applying for $roleTitle at Noesis Ventures. Our team will read your application and get back to you.";
    if (!send_mail($email, 'We received your application: ' . mail_clean_header($roleTitle), $html, $text)) {
        error_log('process_job_application.php: applicant confirmation not sent');
    }

    $team = getenv('TEAM_EMAIL');
    if (!is_string($team) || !filter_var($team, FILTER_VALIDATE_EMAIL)) $team = 'contact@noesis.vc';
    $rows = ['Role' => $roleTitle, 'Name' => "$first $last", 'Email' => $email, 'Phone' => $phone, 'Link' => $url];
    $tHtml = '<table cellpadding="6" cellspacing="0" style="font-size:15px;">';
    $tText = '';
    foreach ($rows as $k => $v) {
        $tHtml .= '<tr><td style="color:#6b6552;">' . $e($k) . '</td><td>' . $e($v) . '</td></tr>';
        $tText .= "$k: $v\n";
    }
    $tHtml .= '</table><p><strong>Message</strong></p><p>' . nl2br($e($note)) . '</p>';
    $tText .= "\nMessage:\n$note\n";
    if (!send_mail($team, 'New job application: ' . mail_clean_header($roleTitle), email_template('New job application', $tHtml), $tText)) {
        error_log('process_job_application.php: team notification not sent');
    }
} catch (Throwable $mailErr) {
    error_log('process_job_application.php mail error: ' . $mailErr->getMessage());
}

respond(true, 'Thank you! Your application has been received.');
