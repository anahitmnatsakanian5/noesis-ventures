<?php
// auth_config.php
// Admin login settings. Kept separate from config.php so the login page works
// even when the database is down or not yet set up.

// Admin password (bcrypt hash only; the plain-text password is not stored).
// To generate a new hash, run:
//   php -r 'echo password_hash("your-new-password", PASSWORD_DEFAULT), PHP_EOL;'
// and paste the output below (keep it in single quotes), or set the
// ADMIN_PASSWORD_HASH environment variable.
if (!defined('ADMIN_PASSWORD_HASH')) {
    define('ADMIN_PASSWORD_HASH', getenv('ADMIN_PASSWORD_HASH') ?: '$2y$10$PLwEaVHW.TQmz/.0EeliA.W9gKRMM4zfoBJADhDketCdzI3X7ti9e');
}

/**
 * Start the admin session with hardened cookie flags.
 * Must be called instead of a bare session_start().
 */
function start_admin_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
