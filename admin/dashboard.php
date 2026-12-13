<?php
require_once __DIR__ . '/_common.php';

$errorMsg = '';
$tiles = ['total' => 0, 'pipeline' => 0, 'invested' => 0, 'confirmed' => 0, 'views' => 0];
$bySector = $byStage = $byMonth = $funnel = $growth = $viewsDaily = [];
$topPages = [];

// Month labels for the last 12 months (oldest first)
$months = [];
for ($i = 11; $i >= 0; $i--) {
    $months[] = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
}
$monthStart = $months[0] . '-01';
// Day labels for the last 30 days
$days = [];
for ($i = 29; $i >= 0; $i--) {
    $days[] = date('Y-m-d', strtotime("-$i days"));
}
$dayStart = $days[0];

try {
    $tiles['total']    = (int)$pdo->query("SELECT COUNT(*) FROM Submission")->fetchColumn();
    $tiles['pipeline'] = (int)$pdo->query("SELECT COUNT(*) FROM Submission WHERE status IN ('new','reviewing','meeting')")->fetchColumn();
    $tiles['invested'] = (int)$pdo->query("SELECT COUNT(*) FROM Submission WHERE status = 'invested'")->fetchColumn();
    $tiles['confirmed'] = (int)$pdo->query("SELECT COUNT(*) FROM Newsletter_Subscriber WHERE is_confirmed = 1 AND unsubscribed_at IS NULL")->fetchColumn();
    $q = $pdo->prepare("SELECT COUNT(*) FROM Page_View WHERE viewed_at >= ?");
    $q->execute([$dayStart . ' 00:00:00']);
    $tiles['views'] = (int)$q->fetchColumn();

    // Per sector
    $bySector = $pdo->query("
        SELECT sec.sector_name AS label, COUNT(DISTINCT s.submission_id) AS n
        FROM Submission s
        JOIN Company_Sector cs ON cs.company_id = s.company_id
        JOIN Sector sec ON sec.sector_id = cs.sector_id
        GROUP BY sec.sector_id, sec.sector_name
        ORDER BY n DESC, sec.sector_name
    ")->fetchAll();

    // Per stage
    $byStage = $pdo->query("
        SELECT COALESCE(st.stage_name, 'Unspecified') AS label, COUNT(*) AS n
        FROM Submission s
        LEFT JOIN Stage st ON st.stage_id = s.stage_id
        GROUP BY st.stage_id, st.stage_name
        ORDER BY n DESC
    ")->fetchAll();

    // Per month (last 12)
    $q = $pdo->prepare("SELECT DATE_FORMAT(submitted_at, '%Y-%m') AS ym, COUNT(*) AS n FROM Submission WHERE submitted_at >= ? GROUP BY ym");
    $q->execute([$monthStart . ' 00:00:00']);
    $m = array_column($q->fetchAll(), 'n', 'ym');
    foreach ($months as $ym) $byMonth[] = ['label' => $ym, 'n' => (int)($m[$ym] ?? 0)];

    // Funnel
    $f = array_column($pdo->query("SELECT status, COUNT(*) AS n FROM Submission GROUP BY status")->fetchAll(), 'n', 'status');
    foreach (PIPELINE_STATUSES as $st) $funnel[] = ['label' => ucfirst($st), 'n' => (int)($f[$st] ?? 0)];

    // Newsletter growth (cumulative, confirmed vs pending; unsubscribed excluded)
    $base = $pdo->prepare("
        SELECT SUM(is_confirmed = 1) AS c, SUM(is_confirmed = 0) AS p
        FROM Newsletter_Subscriber WHERE unsubscribed_at IS NULL AND subscribed_at < ?");
    $base->execute([$monthStart . ' 00:00:00']);
    $b = $base->fetch();
    $cumC = (int)($b['c'] ?? 0);
    $cumP = (int)($b['p'] ?? 0);
    $q = $pdo->prepare("
        SELECT DATE_FORMAT(subscribed_at, '%Y-%m') AS ym, SUM(is_confirmed = 1) AS c, SUM(is_confirmed = 0) AS p
        FROM Newsletter_Subscriber WHERE unsubscribed_at IS NULL AND subscribed_at >= ? GROUP BY ym");
    $q->execute([$monthStart . ' 00:00:00']);
    $g = [];
    foreach ($q->fetchAll() as $r) $g[$r['ym']] = $r;
    foreach ($months as $ym) {
        $cumC += (int)($g[$ym]['c'] ?? 0);
        $cumP += (int)($g[$ym]['p'] ?? 0);
        $growth[] = ['label' => $ym, 'confirmed' => $cumC, 'pending' => $cumP];
    }

    // Page views per day (last 30 days)
    $q = $pdo->prepare("SELECT DATE(viewed_at) AS d, COUNT(*) AS n FROM Page_View WHERE viewed_at >= ? GROUP BY d");
    $q->execute([$dayStart . ' 00:00:00']);
    $v = array_column($q->fetchAll(), 'n', 'd');
    foreach ($days as $d) $viewsDaily[] = ['label' => $d, 'n' => (int)($v[$d] ?? 0)];

    // Top pages
    $q = $pdo->prepare("SELECT path, COUNT(*) AS n FROM Page_View WHERE viewed_at >= ? GROUP BY path ORDER BY n DESC, path LIMIT 10");
    $q->execute([$dayStart . ' 00:00:00']);
    $topPages = $q->fetchAll();
} catch (Throwable $e) {
    error_log('admin/dashboard.php error: ' . $e->getMessage());
    $errorMsg = 'Some analytics could not be loaded. Has schema.sql (Version 2) been applied?';
}

function has_data(array $rows, array $keys = ['n']): bool {
    foreach ($rows as $r) foreach ($keys as $k) if ((int)($r[$k] ?? 0) > 0) return true;
    return false;
}

/** Plain-text table used inside <noscript> as a no-JS fallback. */
function fallback_table(array $rows, array $cols): void {
    echo '<noscript><table class="fallback-table"><thead><tr><th>Label</th>';
    foreach ($cols as $title) echo '<th>' . h($title) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td>' . h($r['label']) . '</td>';
        foreach (array_keys($cols) as $k) echo '<td>' . (int)$r[$k] . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></noscript>';
}

function chart_card(string $id, string $title, array $rows, array $cols, bool $hasData): void {
    echo '<section class="card"><h2>' . h($title) . '</h2>';
    if (!$hasData) {
        echo '<div class="empty-state">No data yet.</div>';
    } else {
        echo '<div class="chart-box"><canvas id="' . h($id) . '" role="img" aria-label="' . h($title) . '"></canvas></div>';
        fallback_table($rows, $cols);
    }
    echo '</section>';
}

$chartData = [
    'sector' => $bySector, 'stage' => $byStage, 'month' => $byMonth,
    'funnel' => $funnel, 'growth' => $growth, 'views' => $viewsDaily,
];
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard — Noesis Ventures Admin</title>
  <link rel="stylesheet" href="admin.css" />
</head>
<body>
<?php admin_nav('dashboard'); ?>
<main class="adm-main">
  <div class="section-header">
    <div class="section-title">Analytics Dashboard</div>
    <div class="header-actions">
      <a class="btn-export" href="export.php?type=pageviews">Export page views CSV</a>
      <a class="btn-export" href="export.php?type=submissions">Export submissions CSV</a>
    </div>
  </div>

  <?php if ($errorMsg): ?>
    <div class="card" style="margin-bottom:16px;border-color:#f5c6cb;color:#b83232;"><?= h($errorMsg) ?></div>
  <?php endif; ?>

  <div class="tiles">
    <div class="tile"><div class="tile-label">Total pitches</div><div class="tile-value"><?= (int)$tiles['total'] ?></div></div>
    <div class="tile"><div class="tile-label">In pipeline</div><div class="tile-value"><?= (int)$tiles['pipeline'] ?></div></div>
    <div class="tile"><div class="tile-label">Invested</div><div class="tile-value"><?= (int)$tiles['invested'] ?></div></div>
    <div class="tile"><div class="tile-label">Confirmed subscribers</div><div class="tile-value"><?= (int)$tiles['confirmed'] ?></div></div>
    <div class="tile"><div class="tile-label">Views (30 days)</div><div class="tile-value"><?= (int)$tiles['views'] ?></div></div>
  </div>

  <div class="chart-grid">
    <?php
    chart_card('chSector', 'Submissions per sector', $bySector, ['n' => 'Submissions'], has_data($bySector));
    chart_card('chStage', 'Submissions per stage', $byStage, ['n' => 'Submissions'], has_data($byStage));
    chart_card('chMonth', 'Submissions per month (last 12)', $byMonth, ['n' => 'Submissions'], has_data($byMonth));
    chart_card('chFunnel', 'Pipeline funnel by status', $funnel, ['n' => 'Submissions'], has_data($funnel));
    chart_card('chGrowth', 'Newsletter subscribers (cumulative)', $growth, ['confirmed' => 'Confirmed', 'pending' => 'Pending'], has_data($growth, ['confirmed', 'pending']));
    chart_card('chViews', 'Page views per day (last 30 days)', $viewsDaily, ['n' => 'Views'], has_data($viewsDaily));
    ?>
  </div>

  <section class="card">
    <h2>Top pages (last 30 days)</h2>
    <?php if (!$topPages): ?>
      <div class="empty-state">No page views recorded yet.</div>
    <?php else: ?>
      <div class="tbl-wrap" style="border:none;">
        <table>
          <thead><tr><th>Path</th><th>Views</th></tr></thead>
          <tbody>
            <?php foreach ($topPages as $p): ?>
              <tr><td><?= h($p['path']) ?></td><td><?= (int)$p['n'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</main>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
const DATA = <?= json_encode($chartData, $flags) ?>;
(function () {
  if (!window.Chart) return;
  const NAVY = '#1a1a2e', PURPLE = '#3d30a0', GOLD = '#c4963c', GREEN = '#1a7a4a', GREY = '#9ea4c0';
  const PALETTE = [PURPLE, GOLD, GREEN, '#5b9bd5', '#b83232', GREY, '#8e6bbf', '#2e8b9a'];
  const labels = rows => rows.map(r => r.label);
  const nums = (rows, k) => rows.map(r => Number(r[k]) || 0);
  const grid = { color: '#eceef3' };
  const intAxis = { beginAtZero: true, ticks: { precision: 0 }, grid };
  function make(id, cfg) {
    const el = document.getElementById(id);
    if (el) new Chart(el, cfg);
  }
  const base = { responsive: true, maintainAspectRatio: false };

  make('chSector', { type: 'bar', data: { labels: labels(DATA.sector), datasets: [{ label: 'Submissions', data: nums(DATA.sector, 'n'), backgroundColor: PURPLE }] },
    options: { ...base, indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: intAxis, y: { grid: { display: false } } } } });
  make('chStage', { type: 'doughnut', data: { labels: labels(DATA.stage), datasets: [{ data: nums(DATA.stage, 'n'), backgroundColor: PALETTE }] },
    options: { ...base, plugins: { legend: { position: 'right' } } } });
  make('chMonth', { type: 'bar', data: { labels: labels(DATA.month), datasets: [{ label: 'Submissions', data: nums(DATA.month, 'n'), backgroundColor: GOLD }] },
    options: { ...base, plugins: { legend: { display: false } }, scales: { y: intAxis, x: { grid: { display: false } } } } });
  make('chFunnel', { type: 'bar', data: { labels: labels(DATA.funnel), datasets: [{ label: 'Submissions', data: nums(DATA.funnel, 'n'), backgroundColor: ['#1a56c4', GOLD, '#5b3fb8', GREY, GREEN] }] },
    options: { ...base, indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: intAxis, y: { grid: { display: false } } } } });
  make('chGrowth', { type: 'line', data: { labels: labels(DATA.growth), datasets: [
      { label: 'Confirmed', data: nums(DATA.growth, 'confirmed'), borderColor: GREEN, backgroundColor: 'rgba(26,122,74,0.15)', fill: true, tension: 0.25 },
      { label: 'Pending', data: nums(DATA.growth, 'pending'), borderColor: GOLD, backgroundColor: 'rgba(196,150,60,0.15)', fill: true, tension: 0.25 } ] },
    options: { ...base, scales: { y: intAxis, x: { grid: { display: false } } } } });
  make('chViews', { type: 'line', data: { labels: labels(DATA.views), datasets: [{ label: 'Views', data: nums(DATA.views, 'n'), borderColor: PURPLE, backgroundColor: 'rgba(61,48,160,0.12)', fill: true, tension: 0.25, pointRadius: 2 }] },
    options: { ...base, plugins: { legend: { display: false } }, scales: { y: intAxis, x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } } } } });
})();
</script>
</body>
</html>
