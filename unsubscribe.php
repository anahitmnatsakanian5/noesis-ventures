<?php
// unsubscribe.php?token=... - GET shows a confirm form, POST performs the unsubscribe
require_once 'config.php';
require_once __DIR__ . '/mailer.php';

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$token = $isPost ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');

if (!valid_token($token)) {
    render_page('Link invalid', 'LINK NOT VALID',
        '<p>This unsubscribe link is not valid. If you still want to stop receiving our emails, contact us via the <a href="contact.html">contact page</a>.</p>', 400);
    exit;
}

try {
    if ($isPost) {
        $stmt = $pdo->prepare("UPDATE Newsletter_Subscriber SET unsubscribed_at = NOW() WHERE token = ? AND unsubscribed_at IS NULL");
        $stmt->execute([$token]);
        // Neutral wording: same response whether or not the token matched
        render_page('Unsubscribed', 'YOU HAVE BEEN UNSUBSCRIBED',
            '<p>If this link belonged to a subscription, it has been cancelled and you will no longer receive our newsletter.</p>');
    } else {
        $safe = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
        render_page('Unsubscribe', 'UNSUBSCRIBE',
            '<p>Click the button below to stop receiving the Noesis Ventures newsletter.</p>'
            . '<form method="post" action="unsubscribe.php"><input type="hidden" name="token" value="' . $safe . '" />'
            . '<button type="submit" class="btn">Unsubscribe</button></form>');
    }
} catch (Throwable $e) {
    error_log('unsubscribe.php error: ' . $e->getMessage());
    render_page('Error', 'SOMETHING WENT WRONG', '<p>Sorry, something went wrong. Please try again later.</p>', 500);
}
