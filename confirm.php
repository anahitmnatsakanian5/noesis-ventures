<?php
// confirm.php?token=... - newsletter double opt-in confirmation
require_once 'config.php';
require_once __DIR__ . '/mailer.php';

$token = $_GET['token'] ?? '';
$invalid = function (): void {
    render_page('Link invalid', 'LINK INVALID OR EXPIRED',
        '<p>This confirmation link is invalid or has expired. Please subscribe again from our <a href="newsletter.html">newsletter page</a>.</p>', 400);
};

if (!valid_token($token)) { $invalid(); exit; }

try {
    $stmt = $pdo->prepare("SELECT subscriber_id, first_name, email, is_confirmed, unsubscribed_at FROM Newsletter_Subscriber WHERE token = ?");
    $stmt->execute([$token]);
    $sub = $stmt->fetch();
    if (!$sub) { $invalid(); exit; }

    $alreadyActive = (int)$sub['is_confirmed'] === 1 && $sub['unsubscribed_at'] === null;
    if (!$alreadyActive) {
        $stmt = $pdo->prepare("UPDATE Newsletter_Subscriber SET is_confirmed = 1, confirmed_at = NOW(), unsubscribed_at = NULL WHERE subscriber_id = ?");
        $stmt->execute([$sub['subscriber_id']]);

        try {
            $unsub = site_url('unsubscribe.php?token=' . $token);
            $safeUnsub = htmlspecialchars($unsub, ENT_QUOTES, 'UTF-8');
            $html = email_template('Welcome to Noesis Ventures',
                '<p>Hi ' . htmlspecialchars($sub['first_name'], ENT_QUOTES, 'UTF-8') . ',</p>'
                . '<p>Your subscription is confirmed. You will now receive our newsletter.</p>'
                . '<p style="font-size:13px;">Changed your mind? <a href="' . $safeUnsub . '">Unsubscribe</a> at any time.</p>');
            $text = "Hi {$sub['first_name']},\n\nYour subscription is confirmed. You will now receive our newsletter.\n\nUnsubscribe any time: $unsub\n";
            if (!send_mail($sub['email'], 'Welcome to the Noesis Ventures newsletter', $html, $text)) {
                error_log('confirm.php: welcome email not sent');
            }
        } catch (Throwable $e) {
            error_log('confirm.php mail error: ' . $e->getMessage());
        }
    }

    render_page('Subscription confirmed', 'YOU ARE SUBSCRIBED',
        '<p>Thank you! Your email address is confirmed and you are on the Noesis Ventures newsletter list.</p>');
} catch (Throwable $e) {
    error_log('confirm.php error: ' . $e->getMessage());
    render_page('Error', 'SOMETHING WENT WRONG', '<p>Sorry, something went wrong. Please try again later.</p>', 500);
}
