<?php
// Public JSON feed of published team members.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');

try {
    require __DIR__ . '/../config.php';
    $stmt = $pdo->prepare('SELECT name, role, bio, photo, linkedin_url
                           FROM Team_Member WHERE is_published = ? ORDER BY sort_order, member_id');
    $stmt->execute([1]);
    echo json_encode(['members' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('api/team.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load team.']);
}
