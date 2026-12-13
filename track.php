<?php
// track.php: privacy-friendly page-view endpoint (navigator.sendBeacon).
// POST only. Always answers 204 with no body. Stores only path, referrer host,
// language and time: never IP address, user agent or cookies.

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

// From here on the visitor always gets an empty 204, even if config.php dies
// (it prints an error on DB failure) or anything else goes wrong.
ob_start();
register_shutdown_function(function () {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(204);
});

try {
    // Respect Do Not Track
    if (($_SERVER['HTTP_DNT'] ?? '') === '1') exit;

    // Ignore obvious bots (the UA is inspected but never stored)
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/bot|crawl|spider/i', $ua)) exit;

    // ── path ──
    $path = $_POST['path'] ?? '';
    if (!is_string($path) || $path === '' || $path[0] !== '/') exit;
    $path = preg_split('/[?#]/', $path, 2)[0];
    $path = preg_replace('~/index\.html$~', '/', $path);
    if ($path === '' || strlen($path) > 255) exit;
    if (!preg_match('~^[A-Za-z0-9/_.\-]+$~', $path) || strpos($path, '..') !== false) exit;
    if (preg_match('~(^|/)admin(/|$)~i', $path)) exit; // never record admin pages

    // ── lang ──
    $lang = $_POST['lang'] ?? '';
    $lang = (is_string($lang) && preg_match('/^(en|hy)$/', $lang)) ? $lang : null;

    // ── referrer host only ──
    $refHost = null;
    $ref = $_POST['referrer'] ?? '';
    if (is_string($ref) && $ref !== '' && strlen($ref) <= 2048) {
        $host = strpos($ref, '://') !== false ? parse_url($ref, PHP_URL_HOST) : $ref;
        $host = is_string($host) ? strtolower(trim($host)) : '';
        $host = substr($host, 0, 255);
        $ownHost = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== '' && preg_match('/^[a-z0-9.\-]+$/', $host) && $host !== $ownHost) {
            $refHost = $host;
        }
    }

    require_once __DIR__ . '/config.php';
    $stmt = $pdo->prepare('INSERT INTO Page_View (path, referrer_host, lang) VALUES (?, ?, ?)');
    $stmt->execute([$path, $refHost, $lang]);
} catch (Throwable $e) {
    error_log('track.php error: ' . $e->getMessage());
}
exit;
