<?php
require_once __DIR__ . '/../auth_config.php';
start_admin_session();

const MAX_LOGIN_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 60;

// Already logged in
if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);
    if ($lockUntil > time()) {
        $error = 'Too many failed attempts. Please wait ' . ($lockUntil - time()) . ' seconds and try again.';
    } elseif (password_verify((string)($_POST['password'] ?? ''), ADMIN_PASSWORD_HASH)) {
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
        header('Location: index.php');
        exit;
    } else {
        $_SESSION['login_attempts'] = (int)($_SESSION['login_attempts'] ?? 0) + 1;
        sleep(1); // slow down guessing
        if ($_SESSION['login_attempts'] >= MAX_LOGIN_ATTEMPTS) {
            $_SESSION['login_lock_until'] = time() + LOGIN_LOCK_SECONDS;
            $_SESSION['login_attempts'] = 0;
            $error = 'Too many failed attempts. Please wait ' . LOGIN_LOCK_SECONDS . ' seconds and try again.';
        } else {
            $error = 'Incorrect password. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Login — Noesis Ventures</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: Arial, sans-serif;
      background: #f0f2f5;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
    }
    .login-card {
      background: #fff;
      border: 1px solid #dde1e7;
      border-radius: 6px;
      padding: 48px 40px;
      width: 100%;
      max-width: 380px;
      box-shadow: 0 2px 12px rgba(0,0,0,0.07);
    }
    .login-logo {
      font-size: 1.1rem;
      font-weight: 700;
      color: #1a1a2e;
      letter-spacing: 0.04em;
      margin-bottom: 6px;
    }
    .login-sub {
      font-size: 0.82rem;
      color: #888;
      margin-bottom: 32px;
      letter-spacing: 0.06em;
      text-transform: uppercase;
    }
    label {
      display: block;
      font-size: 0.82rem;
      font-weight: 600;
      color: #444;
      margin-bottom: 6px;
      letter-spacing: 0.04em;
      text-transform: uppercase;
    }
    input[type="password"] {
      width: 100%;
      padding: 11px 14px;
      border: 1px solid #ccc;
      border-radius: 4px;
      font-size: 0.95rem;
      outline: none;
      transition: border-color 0.2s;
    }
    input[type="password"]:focus { border-color: #3d30a0; }
    .btn-login {
      margin-top: 20px;
      width: 100%;
      padding: 12px;
      background: #3d30a0;
      color: #fff;
      border: none;
      border-radius: 4px;
      font-size: 0.88rem;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      cursor: pointer;
      transition: background 0.2s;
    }
    .btn-login:hover { background: #2e2378; }
    .error {
      margin-top: 14px;
      padding: 10px 14px;
      background: #fdecea;
      border: 1px solid #f5c6cb;
      border-radius: 4px;
      color: #b83232;
      font-size: 0.86rem;
    }
  </style>
</head>
<body>
  <div class="login-card">
    <div class="login-logo">Noesis Ventures</div>
    <div class="login-sub">Admin Panel</div>
    <form method="POST">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" autofocus placeholder="Enter admin password" />
      <button type="submit" class="btn-login">Sign In</button>
      <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
    </form>
  </div>
</body>
</html>
