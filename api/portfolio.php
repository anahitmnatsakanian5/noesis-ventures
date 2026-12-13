<?php
// Public JSON feed of published portfolio companies.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');

try {
    require __DIR__ . '/../config.php';

    $where = ['pc.is_published = 1'];
    $params = [];

    $sector = isset($_GET['sector']) ? trim((string)$_GET['sector']) : '';
    if ($sector !== '') { $where[] = 's.sector_name = ?'; $params[] = $sector; }
    $stage = isset($_GET['stage']) ? trim((string)$_GET['stage']) : '';
    if ($stage !== '') { $where[] = 'st.stage_name = ?'; $params[] = $stage; }
    $year = isset($_GET['year']) ? trim((string)$_GET['year']) : '';
    if ($year !== '' && ctype_digit($year)) { $where[] = 'pc.year_invested = ?'; $params[] = (int)$year; }
    $q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
    if ($q !== '') {
        $q = mb_substr($q, 0, 80);
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where[] = '(pc.name LIKE ? OR pc.short_description LIKE ? OR pc.description LIKE ? OR s.sector_name LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }

    $sql = 'SELECT pc.slug, pc.name, pc.logo, pc.short_description, pc.description, pc.website,
                   s.sector_name AS sector, st.stage_name AS stage, pc.hq_city, pc.hq_country,
                   pc.latitude, pc.longitude, pc.year_founded, pc.year_invested
            FROM Portfolio_Company pc
            LEFT JOIN Sector s ON s.sector_id = pc.sector_id
            LEFT JOIN Stage st ON st.stage_id = pc.stage_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY pc.sort_order, pc.portfolio_id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['latitude']      = $r['latitude'] !== null ? (float)$r['latitude'] : null;
        $r['longitude']     = $r['longitude'] !== null ? (float)$r['longitude'] : null;
        $r['year_founded']  = $r['year_founded'] !== null ? (int)$r['year_founded'] : null;
        $r['year_invested'] = $r['year_invested'] !== null ? (int)$r['year_invested'] : null;
    }
    unset($r);
    echo json_encode(['companies' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('api/portfolio.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load portfolio.']);
}
