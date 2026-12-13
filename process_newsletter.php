<?php
// process_newsletter.php
require_once 'config.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json');

function respond(bool $ok, string $msg): void {
    echo json_encode(['success' => $ok, 'message' => $msg]);
    exit;
}

function field($v): string {
    return is_string($v) ? trim($v) : '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Invalid request method.');
}

// Honeypot: bots fill hidden fields; pretend success and store nothing
if (field($_POST['website_url'] ?? '') !== '') {
    respond(true, 'Thank you for subscribing!');
}

$firstName   = field($_POST['name'] ?? '');
$lastName    = field($_POST['surname'] ?? '');
$email       = field($_POST['email'] ?? '');
$companyName = field($_POST['company'] ?? '');
$role        = field($_POST['role'] ?? '');

if ($firstName === '' || $lastName === '' || $email === '' || $companyName === '' || $role === '') {
    respond(false, 'Please provide all required fields.');
}
if (mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100 || mb_strlen($companyName) > 255 || mb_strlen($role) > 100) {
    respond(false, 'One or more fields are too long.');
}
if (mb_strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, 'Please enter a valid email address.');
}

try {
    $token = bin2hex(random_bytes(20));
    $sendConfirmation = false;

    // INSERT IGNORE avoids crashes if they are already on your email lists
    $stmt = $pdo->prepare("INSERT IGNORE INTO Newsletter_Subscriber (first_name, last_name, email, company_name, role, is_confirmed, token) VALUES (?, ?, ?, ?, ?, 0, ?)");
    $stmt->execute([$firstName, $lastName, $email, $companyName, $role, $token]);

    if ($stmt->rowCount() > 0) {
        $sendConfirmation = true;
    } else {
        $stmt = $pdo->prepare("SELECT is_confirmed, unsubscribed_at FROM Newsletter_Subscriber WHERE email = ?");
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if ($row && (int)$row['is_confirmed'] === 1 && $row['unsubscribed_at'] === null) {
            respond(true, 'You are already on our newsletter list!');
        }
        // Unconfirmed or previously unsubscribed: fresh token, resend confirmation
        $stmt = $pdo->prepare("UPDATE Newsletter_Subscriber SET token = ?, is_confirmed = 0, unsubscribed_at = NULL, confirmed_at = NULL, first_name = ?, last_name = ? WHERE email = ?");
        $stmt->execute([$token, $firstName, $lastName, $email]);
        $sendConfirmation = true;
    }
} catch (Throwable $e) {
    error_log('process_newsletter.php error: ' . $e->getMessage());
    respond(false, 'Sorry, something went wrong. Please try again later.');
}

if ($sendConfirmation) {
    try {
        $link = site_url('confirm.php?token=' . $token);
        $safeName = htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8');
        $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $html = email_template('Confirm your subscription',
            '<p>Hi ' . $safeName . ',</p>'
            . '<p>Thanks for subscribing to the Noesis Ventures newsletter. Please confirm your email address to finish signing up.</p>'
            . '<p style="margin:24px 0;"><a href="' . $safeLink . '" style="background:#b08d3e;color:#0f1a30;text-decoration:none;padding:12px 24px;font-weight:bold;display:inline-block;">Confirm subscription</a></p>'
            . '<p style="font-size:13px;">Or copy this link: ' . $safeLink . '</p>'
            . '<p style="font-size:13px;">If you did not sign up, you can ignore this email.</p>');
        $text = "Hi $firstName,\n\nThanks for subscribing to the Noesis Ventures newsletter. Confirm your email address:\n$link\n\nIf you did not sign up, ignore this email.";
        if (!send_mail($email, 'Confirm your Noesis Ventures subscription', $html, $text)) {
            error_log('process_newsletter.php: confirmation email could not be sent');
        }
    } catch (Throwable $e) {
        error_log('process_newsletter.php mail error: ' . $e->getMessage());
    }
}

respond(true, 'Almost done! Check your email and click the link to confirm your subscription.');
