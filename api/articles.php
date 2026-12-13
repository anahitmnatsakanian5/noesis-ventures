<?php
// Public JSON feed of published articles, newest first.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');

try {
    require __DIR__ . '/../config.php';
    $limit = 0;
    if (isset($_GET['limit']) && ctype_digit((string)$_GET['limit'])) {
        $limit = max(1, min(100, (int)$_GET['limit']));
    }
    $sql = 'SELECT slug, title, summary, image, external_url, tags, published_at
            FROM Article WHERE is_published = ? ORDER BY published_at DESC, article_id DESC';
    if ($limit > 0) { $sql .= ' LIMIT ' . $limit; } // integer already validated
    $stmt = $pdo->prepare($sql);
    $stmt->execute([1]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $ext = trim((string)($r['external_url'] ?? ''));
        $r['url'] = ($ext !== '' && preg_match('#^https?://#i', $ext))
            ? $ext
            : 'article.php?slug=' . rawurlencode($r['slug']);
    }
    unset($r);
    echo json_encode(['articles' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('api/articles.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load articles.']);
}
