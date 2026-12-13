<?php
// config.php
// Database settings. Defaults suit a local XAMPP install; on any other machine
// override them with environment variables (DB_HOST, DB_NAME, DB_USER, DB_PASS)
// instead of editing this file, so no real credentials end up in the repo.
$host = getenv('DB_HOST') !== false ? getenv('DB_HOST') : 'localhost';
$db   = getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'VC_database';
$user = getenv('DB_USER') !== false ? getenv('DB_USER') : 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
$charset = 'utf8mb4';

// Admin password hash and session helper live in auth_config.php (no database needed).
require_once __DIR__ . '/auth_config.php';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     error_log('Database connection failed: ' . $e->getMessage());
     http_response_code(500);
     die('Service temporarily unavailable. Please try again later.');
}
