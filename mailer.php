<?php
// mailer.php - tiny mail helper (send_mail, site_url, email_template)
//
// XAMPP / DEVELOPMENT SETUP
// XAMPP has no mail server, so PHP's mail() usually fails. That is fine in
// development: every message is also written, readable, to logs/mail.log
// (when mail() fails, when MAIL_LOG=1, or when the site runs on localhost),
// so you can open the file and click the confirmation / unsubscribe links.
// To send real mail, configure php.ini, e.g. on Windows/XAMPP:
//   [mail function]  SMTP=smtp.example.com  smtp_port=587  sendmail_from=you@example.com
// or on macOS/Linux point sendmail_path at sendmail/msmtp, then restart Apache.
// Environment variables (set in Apache SetEnv, .htaccess or the shell):
//   MAIL_FROM   sender, default "Noesis Ventures <noreply@noesis.vc>"
//   SITE_URL    absolute base URL for links, e.g. https://example.com/noesis-ventures
//   TEAM_EMAIL  team notification address, default contact@noesis.vc
//   MAIL_LOG    set to 1 to always write logs/mail.log
// logs/ is protected by logs/.htaccess (Require all denied).

/** True if the value contains a CR or LF (header injection attempt). */
function mail_has_crlf(string $v): bool {
    return (bool)preg_match('/[\r\n]/', $v);
}

/** Remove CR/LF (and control chars) from a value that will go into a header. */
function mail_clean_header(string $v): string {
    return trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v));
}

/** Absolute URL for a path inside this project. */
function site_url(string $path = ''): string {
    $path = ltrim($path, '/');
    $env = getenv('SITE_URL');
    if (is_string($env) && $env !== '') {
        return rtrim($env, '/') . '/' . $path;
    }
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (!is_string($host) || $host === '' || !preg_match('/^[A-Za-z0-9.\-:]+$/', $host)) {
        return 'http://localhost/' . $path;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $base = '';
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $here = realpath(__DIR__);
    if ($docRoot && $here && strpos($here, $docRoot) === 0) {
        $base = str_replace('\\', '/', substr($here, strlen($docRoot)));
    } else {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    }
    $base = '/' . trim($base, '/');
    $base = $base === '/' ? '' : $base;
    return ($https ? 'https' : 'http') . '://' . $host . $base . '/' . $path;
}

/** Branded HTML wrapper. $bodyHtml must already be escaped / trusted HTML. */
function email_template(string $title, string $bodyHtml): string {
    $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . $t . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f6f1e6;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f1e6;"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border:1px solid #e3dac4;">'
        . '<tr><td style="background:#0f1a30;padding:22px 28px;border-bottom:3px solid #b08d3e;font-family:Georgia,\'Times New Roman\',serif;font-size:20px;letter-spacing:2px;color:#ffffff;">NOESIS VENTURES</td></tr>'
        . '<tr><td style="padding:28px;font-family:Georgia,\'Times New Roman\',serif;font-size:16px;line-height:1.6;color:#0f1a30;">'
        . '<h2 style="margin:0 0 16px;font-size:22px;color:#0f1a30;">' . $t . '</h2>'
        . $bodyHtml
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;background:#f6f1e6;font-family:Arial,sans-serif;font-size:12px;color:#6b6552;">Noesis Ventures &middot; This is an automated message from a course-project website.</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** Append a readable copy of a message to logs/mail.log. */
function mail_dev_log(string $to, string $subject, string $text, string $note): void {
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $entry = '==== ' . date('Y-m-d H:i:s') . ' [' . $note . "] ====\n"
        . 'To: ' . $to . "\nSubject: " . $subject . "\n\n" . $text . "\n\n";
    @file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX);
}

function send_mail(string $to, string $subject, string $html, string $text): bool {
    $from = getenv('MAIL_FROM');
    if (!is_string($from) || trim($from) === '') {
        $from = 'Noesis Ventures <noreply@noesis.vc>';
    }
    foreach ([$to, $subject, $from] as $v) {
        if (mail_has_crlf($v)) {
            error_log('send_mail: refused header value containing CR/LF');
            return false;
        }
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('send_mail: invalid recipient');
        return false;
    }

    $boundary = 'nv_' . bin2hex(random_bytes(12));
    $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'From: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-Mailer: Noesis-PHP',
    ];
    $body = '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text)) . "\r\n"
        . '--' . $boundary . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html)) . "\r\n"
        . '--' . $boundary . "--\r\n";

    $ok = false;
    try {
        $ok = @mail($to, $encSubject, $body, implode("\r\n", $headers));
    } catch (Throwable $e) {
        error_log('send_mail: mail() threw: ' . $e->getMessage());
        $ok = false;
    }

    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host);
    $local = in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true) || PHP_SAPI === 'cli';
    $forceLog = getenv('MAIL_LOG') === '1';
    if (!$ok || $forceLog || $local) {
        mail_dev_log($to, $subject, $text, $ok ? 'sent' : 'mail() failed');
    }
    if (!$ok) {
        error_log('send_mail: mail() failed (see logs/mail.log in development)');
    }
    return $ok;
}

/** Render a simple page in the site's shell (used by confirm.php / unsubscribe.php). $bodyHtml is trusted HTML. */
function render_page(string $title, string $heading, string $bodyHtml, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $h = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8" />'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0" />'
        . '<meta name="robots" content="noindex" />'
        . '<title>' . $t . ' | Noesis Ventures</title>'
        . '<link rel="icon" type="image/png" href="Pictures/N_logo.png" />'
        . '<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Lora:wght@400;500;600&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="style.css" /><link rel="stylesheet" href="content.css" /></head><body>'
        . '<header class="navbar"><a href="index.html" class="logo"><img src="Pictures/N_logo.png" alt="Noesis Ventures Logo" class="logo-icon" /><h1>OESIS VENTURES</h1></a>'
        . '<nav class="nav-links"><ul>'
        . '<li><a href="about.html">About</a></li><li><a href="portfolio.html">Portfolio</a></li><li><a href="team.html">Team</a></li>'
        . '<li><a href="news.html">News</a></li><li><a href="careers.html">Careers</a></li><li><a href="contact.html">Application</a></li>'
        . '</ul></nav></header>'
        . '<main id="main" class="careers-main"><section class="careers-hero"><h2>' . $h . '</h2></section>'
        . '<section class="prose-section"><div class="prose">' . $bodyHtml . '<p><a href="index.html">Back to the home page</a></p></div></section></main>'
        . '<footer style="text-align:center;padding:24px 16px;"><p>&copy; ' . date('Y') . ' Noesis Ventures &middot; <a href="privacy.html">Privacy</a></p></footer>'
        . '</body></html>';
}

/** Valid token format check. */
function valid_token($t): bool {
    return is_string($t) && preg_match('/^[a-f0-9]{40}$/', $t) === 1;
}
