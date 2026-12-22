<?php
// Public JSON feed of open roles for careers.html.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');

try {
    require __DIR__ . '/../config.php';
    $stmt = $pdo->prepare('SELECT slug, title, category, employment_type, location, description
                           FROM Job_Opening WHERE is_open = ? ORDER BY sort_order, job_id');
    $stmt->execute([1]);
    echo json_encode(['jobs' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('api/jobs.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load roles.']);
}
