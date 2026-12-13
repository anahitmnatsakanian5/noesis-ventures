<?php
require_once __DIR__ . '/_common.php'; // session, auth check, CSRF token, h(), jattr(), filters

// ─── Active tab ─────────────────────────────────────────────────────────────
$tab = $_GET['tab'] ?? 'submissions';
if (!in_array($tab, ['submissions', 'newsletter', 'sectors', 'stages'], true)) {
    $tab = 'submissions';
}

// ─── Fetch all stages & sectors for filter dropdowns ────────────────────────
$allStages  = $pdo->query("SELECT * FROM Stage  ORDER BY stage_name")->fetchAll();
$allSectors = $pdo->query("SELECT * FROM Sector ORDER BY sector_name")->fetchAll();

// ─── SUBMISSIONS query with (validated) filters ─────────────────────────────
[$whereSQL, $params, $sf] = submission_filters($_GET);

$sql = "
    SELECT
        s.submission_id, s.team_size, s.elevator_pitch, s.status, s.notes,
        DATE_FORMAT(s.status_updated_at, '%d %b %Y %H:%i') AS status_updated_at,
        DATE_FORMAT(s.submitted_at, '%d %b %Y') AS submitted_at,
        c.company_id, c.name AS company_name, c.website,
        COALESCE(st.stage_name, '') AS stage_name,
        COALESCE(sec.sector_name,'')  AS sector_name,
        hq.hq_country, hq.hq_city, hq.year_founded,
        f.founder_id,
        CONCAT(COALESCE(f.first_name,''), ' ', COALESCE(f.last_name,'')) AS founder_name,
        COALESCE(f.email,'')  AS founder_email,
        COALESCE(f.role,'')   AS founder_role,
        COALESCE(f.country,'') AS founder_country,
        COALESCE(f.city,'')    AS founder_city
    FROM Submission s
    JOIN  Company     c   ON c.company_id  = s.company_id
    LEFT JOIN Stage   st  ON st.stage_id   = s.stage_id
    LEFT JOIN Founder f   ON f.founder_id  = s.primary_contact_founder_id
    LEFT JOIN Company_HQ hq ON hq.company_id = s.company_id
    LEFT JOIN Company_Sector cs  ON cs.company_id  = c.company_id
    LEFT JOIN Sector  sec ON sec.sector_id  = cs.sector_id
    WHERE $whereSQL
    ORDER BY s.submitted_at DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$submissions = $stmt->fetchAll();

// Pipeline status counts (all submissions, unfiltered)
$statusCounts = array_fill_keys(PIPELINE_STATUSES, 0);
foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM Submission GROUP BY status")->fetchAll() as $r) {
    if (isset($statusCounts[$r['status']])) $statusCounts[$r['status']] = (int)$r['n'];
}

// ─── NEWSLETTER query with (validated) filters ──────────────────────────────
[$nWhereSQL, $nParams, $nf] = subscriber_filters($_GET);
$nStmt = $pdo->prepare("SELECT * FROM Newsletter_Subscriber WHERE $nWhereSQL ORDER BY subscribed_at DESC");
$nStmt->execute($nParams);
$subscribers = $nStmt->fetchAll();

function subscriber_state(array $s): string {
    if (!empty($s['unsubscribed_at'])) return 'unsubscribed';
    return !empty($s['is_confirmed']) ? 'confirmed' : 'pending';
}

// ─── SECTORS ────────────────────────────────────────────────────────────────
$sectors = $pdo->query("
    SELECT sec.sector_id, sec.sector_name,
           COUNT(cs.company_id) AS company_count
    FROM Sector sec
    LEFT JOIN Company_Sector cs ON cs.sector_id = sec.sector_id
    GROUP BY sec.sector_id
    ORDER BY sec.sector_name
")->fetchAll();

// ─── STAGES ─────────────────────────────────────────────────────────────────
$stages = $pdo->query("
    SELECT st.stage_id, st.stage_name,
           COUNT(s.submission_id) AS submission_count
    FROM Stage st
    LEFT JOIN Submission s ON s.stage_id = st.stage_id
    GROUP BY st.stage_id
    ORDER BY st.stage_name
")->fetchAll();

// Helper to keep current GET params when building filter URLs
function filterUrl(array $override = []): string {
    $params = array_merge($_GET, $override);
    return '?' . http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));
}

// Query string for CSV export links (validated filters only)
$subExportQs = http_build_query(array_filter(['type' => 'submissions'] + $sf, fn($v) => $v !== '' && $v !== null && $v !== 0));
$nlExportQs  = http_build_query(array_filter(['type' => 'subscribers'] + $nf, fn($v) => $v !== '' && $v !== null));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="<?= h($_SESSION['csrf_token']) ?>" />
  <title>Submissions — Noesis Ventures Admin</title>
  <link rel="stylesheet" href="admin.css" />
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: Arial, sans-serif;
      background: #f0f2f5;
      color: #1a1a1a;
      min-height: 100vh;
    }

    /* ── Tabs ── */
    .adm-tabs {
      background: #fff;
      border-bottom: 1px solid #dde1e7;
      display: flex;
      padding: 0 32px;
      gap: 0;
    }
    .adm-tab {
      display: block;
      padding: 14px 20px;
      font-size: 0.85rem;
      font-weight: 600;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      text-decoration: none;
      color: #666;
      border-bottom: 3px solid transparent;
      transition: color 0.2s, border-color 0.2s;
    }
    .adm-tab:hover { color: #1a1a2e; }
    .adm-tab.active { color: #3d30a0; border-bottom-color: #3d30a0; }

    /* ── Main content ── */
    .adm-main { padding: 28px 32px 60px; }

    /* ── Section header ── */
    .section-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 18px;
      flex-wrap: wrap;
      gap: 12px;
    }
    .section-title {
      font-size: 1.05rem;
      font-weight: 700;
      color: #1a1a2e;
    }
    .section-count {
      font-size: 0.8rem;
      color: #888;
      margin-left: 8px;
      font-weight: 400;
    }

    /* ── Filter bar ── */
    .filter-bar {
      background: #fff;
      border: 1px solid #dde1e7;
      border-radius: 5px;
      padding: 16px 20px;
      margin-bottom: 16px;
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: flex-end;
    }
    .filter-group {
      display: flex;
      flex-direction: column;
      gap: 4px;
      min-width: 130px;
    }
    .filter-group label {
      font-size: 0.72rem;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #888;
    }
    .filter-group input,
    .filter-group select {
      padding: 7px 10px;
      border: 1px solid #ccc;
      border-radius: 3px;
      font-size: 0.88rem;
      outline: none;
      background: #fff;
    }
    .filter-group input:focus,
    .filter-group select:focus { border-color: #3d30a0; }
    .filter-actions { display: flex; gap: 8px; align-self: flex-end; }
    .btn-filter {
      padding: 7px 18px;
      background: #3d30a0;
      color: #fff;
      border: none;
      border-radius: 3px;
      font-size: 0.82rem;
      font-weight: 600;
      cursor: pointer;
    }
    .btn-filter:hover { background: #2e2378; }
    .btn-reset {
      padding: 7px 14px;
      background: #fff;
      color: #666;
      border: 1px solid #ccc;
      border-radius: 3px;
      font-size: 0.82rem;
      text-decoration: none;
      cursor: pointer;
    }
    .btn-reset:hover { border-color: #888; color: #333; }

    /* ── Table ── */
    .tbl-wrap {
      background: #fff;
      border: 1px solid #dde1e7;
      border-radius: 5px;
      overflow: hidden;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.88rem;
    }
    th {
      background: #f8f8fc;
      padding: 11px 14px;
      text-align: left;
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #555;
      border-bottom: 1px solid #dde1e7;
      white-space: nowrap;
    }
    td {
      padding: 11px 14px;
      border-bottom: 1px solid #f0f0f0;
      vertical-align: middle;
      color: #222;
    }
    tr:last-child td { border-bottom: none; }
    tr:hover td { background: #fafafa; }

    .empty-row td {
      text-align: center;
      color: #aaa;
      padding: 32px;
      font-style: italic;
    }

    /* Expand button */
    .btn-expand {
      background: none;
      border: none;
      cursor: pointer;
      color: #888;
      font-size: 1rem;
      padding: 2px 6px;
      border-radius: 3px;
      transition: background 0.15s;
    }
    .btn-expand:hover { background: #eee; }

    /* Detail row */
    .detail-row { display: none; }
    .detail-row.open { display: table-row; }
    .detail-row td {
      background: #f9faff;
      padding: 14px 18px;
      border-bottom: 2px solid #e8e4ff;
      font-size: 0.85rem;
      color: #444;
      line-height: 1.7;
    }
    .detail-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
      gap: 10px 24px;
    }
    .detail-field strong {
      display: block;
      font-size: 0.72rem;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #999;
      margin-bottom: 2px;
    }
    .pitch-text {
      grid-column: 1 / -1;
      background: #fff;
      border: 1px solid #e0e0e0;
      border-radius: 3px;
      padding: 10px 14px;
      line-height: 1.7;
      white-space: pre-wrap;
    }

    /* Action buttons */
    .actions { display: flex; gap: 6px; white-space: nowrap; }
    .btn-edit {
      padding: 5px 12px;
      background: #3d30a0;
      color: #fff;
      border: none;
      border-radius: 3px;
      font-size: 0.78rem;
      font-weight: 600;
      cursor: pointer;
      transition: background 0.15s;
    }
    .btn-edit:hover { background: #2e2378; }
    .btn-delete {
      padding: 5px 12px;
      background: #fff;
      color: #b83232;
      border: 1px solid #e0b0b0;
      border-radius: 3px;
      font-size: 0.78rem;
      font-weight: 600;
      cursor: pointer;
      transition: background 0.15s, color 0.15s;
    }
    .btn-delete:hover { background: #fdecea; }

    /* Add button */
    .btn-add {
      padding: 8px 18px;
      background: #1a7a4a;
      color: #fff;
      border: none;
      border-radius: 3px;
      font-size: 0.82rem;
      font-weight: 600;
      cursor: pointer;
      letter-spacing: 0.04em;
      transition: background 0.15s;
    }
    .btn-add:hover { background: #145f38; }

    /* Badge */
    .badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 10px;
      font-size: 0.75rem;
      font-weight: 600;
      background: #eef0ff;
      color: #3d30a0;
    }
    .badge-gold {
      background: #fdf6e3;
      color: #a07820;
    }

    /* Toast notification */
    #toast {
      position: fixed;
      bottom: 24px;
      right: 24px;
      padding: 12px 22px;
      border-radius: 4px;
      font-size: 0.88rem;
      font-weight: 600;
      color: #fff;
      display: none;
      z-index: 9999;
      box-shadow: 0 4px 14px rgba(0,0,0,0.2);
    }
    #toast.success { background: #1a7a4a; }
    #toast.error   { background: #b83232; }

    /* ── Modal / Dialog ── */
    dialog {
      border: none;
      border-radius: 6px;
      padding: 0;
      box-shadow: 0 8px 40px rgba(0,0,0,0.22);
      max-width: 560px;
      width: calc(100% - 32px);
    }
    dialog::backdrop { background: rgba(0,0,0,0.45); }
    .modal-header {
      padding: 18px 24px 14px;
      border-bottom: 1px solid #eee;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .modal-title { font-size: 1rem; font-weight: 700; color: #1a1a2e; }
    .modal-close {
      background: none;
      border: none;
      font-size: 1.3rem;
      cursor: pointer;
      color: #888;
      line-height: 1;
      padding: 2px 6px;
    }
    .modal-close:hover { color: #333; }
    .modal-body { padding: 20px 24px; max-height: 70vh; overflow-y: auto; }
    .modal-footer {
      padding: 14px 24px;
      border-top: 1px solid #eee;
      display: flex;
      justify-content: flex-end;
      gap: 10px;
    }
    .form-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 14px;
      margin-bottom: 14px;
    }
    .form-row.full { grid-template-columns: 1fr; }
    .form-group {
      display: flex;
      flex-direction: column;
      gap: 5px;
    }
    .form-group label {
      font-size: 0.75rem;
      font-weight: 600;
      letter-spacing: 0.07em;
      text-transform: uppercase;
      color: #666;
    }
    .form-group input,
    .form-group select,
    .form-group textarea {
      padding: 8px 11px;
      border: 1px solid #ccc;
      border-radius: 3px;
      font-size: 0.9rem;
      font-family: inherit;
      outline: none;
    }
    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus { border-color: #3d30a0; }
    .form-group textarea { resize: vertical; min-height: 90px; }
    .form-section-label {
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.12em;
      text-transform: uppercase;
      color: #3d30a0;
      margin: 18px 0 10px;
      padding-bottom: 4px;
      border-bottom: 1px solid #e8e4ff;
    }
    .btn-cancel {
      padding: 9px 18px;
      background: #fff;
      color: #555;
      border: 1px solid #ccc;
      border-radius: 3px;
      font-size: 0.85rem;
      cursor: pointer;
    }
    .btn-save {
      padding: 9px 22px;
      background: #3d30a0;
      color: #fff;
      border: none;
      border-radius: 3px;
      font-size: 0.85rem;
      font-weight: 600;
      cursor: pointer;
    }
    .btn-save:hover { background: #2e2378; }

    @media (max-width: 700px) {
      .adm-main { padding: 16px; }
      .form-row { grid-template-columns: 1fr; }
      .adm-tabs { padding: 0 12px; }
      .filter-bar { flex-direction: column; }
    }
  </style>
</head>
<body>

<?php admin_nav('submissions'); ?>

<!-- ── Section tabs ── -->
<nav class="adm-tabs">
  <a href="?tab=submissions" class="adm-tab <?= $tab==='submissions' ? 'active' : '' ?>">Submissions</a>
  <a href="?tab=newsletter"  class="adm-tab <?= $tab==='newsletter'  ? 'active' : '' ?>">Newsletter</a>
  <a href="?tab=sectors"     class="adm-tab <?= $tab==='sectors'     ? 'active' : '' ?>">Sectors</a>
  <a href="?tab=stages"      class="adm-tab <?= $tab==='stages'      ? 'active' : '' ?>">Stages</a>
</nav>

<main class="adm-main">

<?php /* ═══════════════ SUBMISSIONS ═══════════════ */ if ($tab === 'submissions'): ?>

  <div class="section-header">
    <div class="section-title">Startup Submissions <span class="section-count"><?= count($submissions) ?> result<?= count($submissions) !== 1 ? 's' : '' ?></span></div>
    <div class="header-actions">
      <a class="btn-export" href="export.php?<?= h($subExportQs) ?>">Export CSV</a>
      <button class="btn-add" onclick="openAddSubmission()">+ Add Submission</button>
    </div>
  </div>

  <!-- Pipeline status counts (click to filter) -->
  <div class="status-counts">
    <?php foreach (PIPELINE_STATUSES as $stKey): ?>
      <a class="status-count st-<?= h($stKey) ?> <?= $sf['status'] === $stKey ? 'active' : '' ?>" href="<?= h(filterUrl(['tab' => 'submissions', 'status' => $sf['status'] === $stKey ? '' : $stKey])) ?>"><?= h(ucfirst($stKey)) ?>: <?= (int)$statusCounts[$stKey] ?></a>
    <?php endforeach; ?>
  </div>

  <!-- Filters -->
  <form method="GET" action="">
    <input type="hidden" name="tab" value="submissions" />
    <div class="filter-bar">
      <div class="filter-group" style="min-width:180px;">
        <label>Company Name</label>
        <input type="text" name="search" value="<?= h($sf['search']) ?>" placeholder="Search…" />
      </div>
      <div class="filter-group">
        <label>Stage</label>
        <select name="stage">
          <option value="">All Stages</option>
          <?php foreach ($allStages as $st): ?>
            <option value="<?= (int)$st['stage_id'] ?>" <?= ($sf['stage'] === (int)$st['stage_id']) ? 'selected' : '' ?>><?= h($st['stage_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group">
        <label>Sector</label>
        <select name="sector">
          <option value="">All Sectors</option>
          <?php foreach ($allSectors as $sec): ?>
            <option value="<?= (int)$sec['sector_id'] ?>" <?= ($sf['sector'] === (int)$sec['sector_id']) ? 'selected' : '' ?>><?= h($sec['sector_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group">
        <label>Status</label>
        <select name="status">
          <option value="">All Statuses</option>
          <?php foreach (PIPELINE_STATUSES as $stKey): ?>
            <option value="<?= h($stKey) ?>" <?= $sf['status'] === $stKey ? 'selected' : '' ?>><?= h(ucfirst($stKey)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group" style="min-width:90px;">
        <label>Team Min</label>
        <input type="number" name="team_min" min="1" value="<?= h($sf['team_min'] ?? '') ?>" placeholder="e.g. 5" />
      </div>
      <div class="filter-group" style="min-width:90px;">
        <label>Team Max</label>
        <input type="number" name="team_max" min="1" value="<?= h($sf['team_max'] ?? '') ?>" placeholder="e.g. 50" />
      </div>
      <div class="filter-group">
        <label>Date From</label>
        <input type="date" name="date_from" value="<?= h($sf['date_from']) ?>" />
      </div>
      <div class="filter-group">
        <label>Date To</label>
        <input type="date" name="date_to" value="<?= h($sf['date_to']) ?>" />
      </div>
      <div class="filter-actions">
        <button type="submit" class="btn-filter">Apply</button>
        <a href="?tab=submissions" class="btn-reset">Reset</a>
      </div>
    </div>
  </form>

  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th style="width:32px;"></th>
          <th>Company</th>
          <th>Sector</th>
          <th>Stage</th>
          <th>Status</th>
          <th>Team Size</th>
          <th>Primary Contact</th>
          <th>Submitted</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$submissions): ?>
          <tr class="empty-row"><td colspan="9">No submissions found.</td></tr>
        <?php else: ?>
          <?php foreach ($submissions as $i => $row): ?>
          <tr>
            <td><button class="btn-expand" onclick="toggleDetail(<?= (int)$i ?>)" title="Show details">▸</button></td>
            <td><strong><?= h($row['company_name']) ?></strong><?php if ($row['website']): ?><br><a href="<?= h(preg_match('~^https?://~i', $row['website']) ? $row['website'] : '#') ?>" target="_blank" rel="noopener noreferrer" style="font-size:0.78rem;color:#3d30a0;"><?= h($row['website']) ?></a><?php endif; ?></td>
            <td><?php if ($row['sector_name']): ?><span class="badge"><?= h($row['sector_name']) ?></span><?php else: ?><span style="color:#bbb">—</span><?php endif; ?></td>
            <td><?php if ($row['stage_name']): ?><span class="badge badge-gold"><?= h($row['stage_name']) ?></span><?php else: ?><span style="color:#bbb">—</span><?php endif; ?></td>
            <td>
              <span class="badge st-<?= h($row['status']) ?>" id="stbadge-<?= (int)$row['submission_id'] ?>"><?= h($row['status']) ?></span>
              <select class="status-select" onchange="updateStatus(<?= (int)$row['submission_id'] ?>, this)" aria-label="Change status">
                <?php foreach (PIPELINE_STATUSES as $stKey): ?>
                  <option value="<?= h($stKey) ?>" <?= $row['status'] === $stKey ? 'selected' : '' ?>><?= h(ucfirst($stKey)) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <td><?= $row['team_size'] ? h($row['team_size']) : '<span style="color:#bbb">—</span>' ?></td>
            <td><?= h($row['founder_name']) ?><?php if ($row['founder_email']): ?><br><span style="font-size:0.8rem;color:#666"><?= h($row['founder_email']) ?></span><?php endif; ?></td>
            <td style="white-space:nowrap;color:#666;font-size:0.84rem;"><?= h($row['submitted_at']) ?></td>
            <td>
              <div class="actions">
                <button class="btn-edit" onclick='openEditSubmission(<?= jattr($row) ?>)'>Edit</button>
                <button class="btn-delete" onclick="deleteSubmission(<?= (int)$row['company_id'] ?>, this)">Delete</button>
              </div>
            </td>
          </tr>
          <tr class="detail-row" id="detail-<?= (int)$i ?>">
            <td colspan="9">
              <div class="detail-grid">
                <div class="detail-field"><strong>HQ</strong><?= h($row['hq_city'] . ', ' . $row['hq_country']) ?></div>
                <div class="detail-field"><strong>Year Founded</strong><?= h($row['year_founded'] ?? '—') ?></div>
                <div class="detail-field"><strong>Founder Role</strong><?= h($row['founder_role'] ?: '—') ?></div>
                <div class="detail-field"><strong>Founder Location</strong><?= h($row['founder_city'] . ', ' . $row['founder_country']) ?></div>
                <div class="detail-field"><strong>Status Updated</strong><span id="stupd-<?= (int)$row['submission_id'] ?>"><?= h($row['status_updated_at'] ?: '—') ?></span></div>
                <div class="detail-field pitch-text"><strong>Elevator Pitch</strong><?= h($row['elevator_pitch'] ?: '—') ?></div>
                <div class="detail-field notes-box">
                  <strong>Internal Notes</strong>
                  <textarea id="notes-<?= (int)$row['submission_id'] ?>" maxlength="5000" placeholder="Private notes (not visible to founders)"><?= h($row['notes'] ?? '') ?></textarea>
                  <button class="btn-edit" onclick="saveNotes(<?= (int)$row['submission_id'] ?>, this)">Save Notes</button>
                </div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

<?php /* ═══════════════ NEWSLETTER ═══════════════ */ elseif ($tab === 'newsletter'): ?>

  <div class="section-header">
    <div class="section-title">Newsletter Subscribers <span class="section-count"><?= count($subscribers) ?> result<?= count($subscribers) !== 1 ? 's' : '' ?></span></div>
    <div class="header-actions">
      <a class="btn-export" href="export.php?<?= h($nlExportQs) ?>">Export CSV</a>
      <button class="btn-add" onclick="openAddSubscriber()">+ Add Subscriber</button>
    </div>
  </div>

  <form method="GET" action="">
    <input type="hidden" name="tab" value="newsletter" />
    <div class="filter-bar">
      <div class="filter-group" style="min-width:220px;">
        <label>Search (name, email, company)</label>
        <input type="text" name="nsearch" value="<?= h($nf['nsearch']) ?>" placeholder="Search…" />
      </div>
      <div class="filter-group">
        <label>Status</label>
        <select name="nstate">
          <option value="">All</option>
          <?php foreach (SUBSCRIBER_STATES as $stKey): ?>
            <option value="<?= h($stKey) ?>" <?= $nf['nstate'] === $stKey ? 'selected' : '' ?>><?= h(ucfirst($stKey)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group">
        <label>Date From</label>
        <input type="date" name="ndate_from" value="<?= h($nf['ndate_from']) ?>" />
      </div>
      <div class="filter-group">
        <label>Date To</label>
        <input type="date" name="ndate_to" value="<?= h($nf['ndate_to']) ?>" />
      </div>
      <div class="filter-actions">
        <button type="submit" class="btn-filter">Apply</button>
        <a href="?tab=newsletter" class="btn-reset">Reset</a>
      </div>
    </div>
  </form>

  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Company</th>
          <th>Role</th>
          <th>Status</th>
          <th>Subscribed</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$subscribers): ?>
          <tr class="empty-row"><td colspan="7">No subscribers found.</td></tr>
        <?php else: ?>
          <?php foreach ($subscribers as $sub): ?>
          <tr>
            <td><?= h($sub['first_name'] . ' ' . $sub['last_name']) ?></td>
            <td><?= h($sub['email']) ?></td>
            <td><?= h($sub['company_name'] ?: '—') ?></td>
            <td><?= h($sub['role'] ?: '—') ?></td>
            <?php $subState = subscriber_state($sub); ?>
            <td><span class="badge stu-<?= h($subState) ?>"><?= h(ucfirst($subState)) ?></span></td>
            <td style="color:#666;font-size:0.84rem;white-space:nowrap;"><?= h(date('d M Y', strtotime($sub['subscribed_at']))) ?></td>
            <td>
              <div class="actions">
                <button class="btn-edit" onclick='openEditSubscriber(<?= jattr(array_diff_key($sub, ["token" => 1])) ?>)'>Edit</button>
                <button class="btn-delete" onclick="deleteSubscriber(<?= (int)$sub['subscriber_id'] ?>, this)">Delete</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

<?php /* ═══════════════ SECTORS ═══════════════ */ elseif ($tab === 'sectors'): ?>

  <div class="section-header">
    <div class="section-title">Sectors <span class="section-count"><?= count($sectors) ?> total</span></div>
    <button class="btn-add" onclick="openAddSector()">+ Add Sector</button>
  </div>

  <div style="margin-bottom:12px;">
    <input type="text" id="sectorSearch" placeholder="Search sectors…" oninput="filterTable('sectorTable', this.value)"
      style="padding:8px 12px;border:1px solid #ccc;border-radius:3px;font-size:0.88rem;width:260px;outline:none;" />
  </div>

  <div class="tbl-wrap">
    <table id="sectorTable">
      <thead>
        <tr><th>Sector Name</th><th>Companies Linked</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$sectors): ?>
          <tr class="empty-row"><td colspan="3">No sectors yet.</td></tr>
        <?php else: ?>
          <?php foreach ($sectors as $sec): ?>
          <tr>
            <td><?= h($sec['sector_name']) ?></td>
            <td><span class="badge"><?= (int)$sec['company_count'] ?></span></td>
            <td>
              <div class="actions">
                <button class="btn-edit" onclick='openEditSector(<?= (int)$sec['sector_id'] ?>, <?= jattr($sec['sector_name']) ?>)'>Rename</button>
                <button class="btn-delete" onclick="deleteSector(<?= (int)$sec['sector_id'] ?>, this)">Delete</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

<?php /* ═══════════════ STAGES ═══════════════ */ elseif ($tab === 'stages'): ?>

  <div class="section-header">
    <div class="section-title">Investment Stages <span class="section-count"><?= count($stages) ?> total</span></div>
    <button class="btn-add" onclick="openAddStage()">+ Add Stage</button>
  </div>

  <div style="margin-bottom:12px;">
    <input type="text" id="stageSearch" placeholder="Search stages…" oninput="filterTable('stageTable', this.value)"
      style="padding:8px 12px;border:1px solid #ccc;border-radius:3px;font-size:0.88rem;width:260px;outline:none;" />
  </div>

  <div class="tbl-wrap">
    <table id="stageTable">
      <thead>
        <tr><th>Stage Name</th><th>Submissions</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$stages): ?>
          <tr class="empty-row"><td colspan="3">No stages yet.</td></tr>
        <?php else: ?>
          <?php foreach ($stages as $st): ?>
          <tr>
            <td><?= h($st['stage_name']) ?></td>
            <td><span class="badge badge-gold"><?= (int)$st['submission_count'] ?></span></td>
            <td>
              <div class="actions">
                <button class="btn-edit" onclick='openEditStage(<?= (int)$st['stage_id'] ?>, <?= jattr($st['stage_name']) ?>)'>Rename</button>
                <button class="btn-delete" onclick="deleteStage(<?= (int)$st['stage_id'] ?>, this)">Delete</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

<?php endif; ?>
</main>

<!-- ══════════ TOAST ══════════ -->
<div id="toast"></div>

<!-- ══════════════════════════════════════════════════════════════
     MODALS
═══════════════════════════════════════════════════════════════ -->

<!-- Add / Edit Submission -->
<dialog id="dlgSubmission">
  <div class="modal-header">
    <span class="modal-title" id="dlgSubmissionTitle">Add Submission</span>
    <button class="modal-close" onclick="document.getElementById('dlgSubmission').close()">×</button>
  </div>
  <div class="modal-body">
    <input type="hidden" id="sSubmissionId" />
    <input type="hidden" id="sCompanyId" />
    <div class="form-section-label">Company</div>
    <div class="form-row">
      <div class="form-group"><label>Company Name *</label><input type="text" id="sCompanyName" /></div>
      <div class="form-group"><label>Website</label><input type="url" id="sCompanyWebsite" placeholder="https://" /></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Sector</label><input type="text" id="sSectorName" placeholder="e.g. HealthTech" /></div>
      <div class="form-group">
        <label>Stage</label>
        <select id="sStageName">
          <option value="">Select stage…</option>
          <?php foreach ($allStages as $st): ?>
            <option value="<?= h($st['stage_name']) ?>"><?= h($st['stage_name']) ?></option>
          <?php endforeach; ?>
          <option value="__custom__">Other (type below)</option>
        </select>
        <input type="text" id="sStageCustom" placeholder="Custom stage name" style="display:none;margin-top:6px;" />
      </div>
    </div>
    <div class="form-section-label">Headquarters</div>
    <div class="form-row">
      <div class="form-group"><label>Country</label><input type="text" id="sHqCountry" /></div>
      <div class="form-group"><label>City</label><input type="text" id="sHqCity" /></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Year Founded</label><input type="number" id="sYearFounded" min="1900" max="2100" /></div>
      <div class="form-group"><label>Team Size</label><input type="number" id="sTeamSize" min="1" /></div>
    </div>
    <div class="form-section-label">Primary Founder</div>
    <div class="form-row" id="founderFields">
      <div class="form-group"><label>First Name</label><input type="text" id="sFounderFirst" /></div>
      <div class="form-group"><label>Last Name</label><input type="text" id="sFounderLast" /></div>
    </div>
    <div class="form-row" id="founderFields2">
      <div class="form-group"><label>Email *</label><input type="email" id="sFounderEmail" /></div>
      <div class="form-group"><label>Role</label><input type="text" id="sFounderRole" /></div>
    </div>
    <div class="form-row" id="founderFields3">
      <div class="form-group"><label>Country</label><input type="text" id="sFounderCountry" /></div>
      <div class="form-group"><label>City</label><input type="text" id="sFounderCity" /></div>
    </div>
    <div class="form-section-label">Pitch</div>
    <div class="form-row full">
      <div class="form-group"><label>Elevator Pitch</label><textarea id="sElevatorPitch" rows="4"></textarea></div>
    </div>
  </div>
  <div class="modal-footer">
    <button class="btn-cancel" onclick="document.getElementById('dlgSubmission').close()">Cancel</button>
    <button class="btn-save" onclick="saveSubmission()">Save</button>
  </div>
</dialog>

<!-- Add / Edit Subscriber -->
<dialog id="dlgSubscriber">
  <div class="modal-header">
    <span class="modal-title" id="dlgSubscriberTitle">Add Subscriber</span>
    <button class="modal-close" onclick="document.getElementById('dlgSubscriber').close()">×</button>
  </div>
  <div class="modal-body">
    <input type="hidden" id="nSubscriberId" />
    <div class="form-row">
      <div class="form-group"><label>First Name *</label><input type="text" id="nFirstName" /></div>
      <div class="form-group"><label>Last Name *</label><input type="text" id="nLastName" /></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Email *</label><input type="email" id="nEmail" /></div>
      <div class="form-group"><label>Role</label><input type="text" id="nRole" /></div>
    </div>
    <div class="form-row full">
      <div class="form-group"><label>Company</label><input type="text" id="nCompanyName" /></div>
    </div>
  </div>
  <div class="modal-footer">
    <button class="btn-cancel" onclick="document.getElementById('dlgSubscriber').close()">Cancel</button>
    <button class="btn-save" onclick="saveSubscriber()">Save</button>
  </div>
</dialog>

<!-- Add / Edit Sector -->
<dialog id="dlgSector">
  <div class="modal-header">
    <span class="modal-title" id="dlgSectorTitle">Add Sector</span>
    <button class="modal-close" onclick="document.getElementById('dlgSector').close()">×</button>
  </div>
  <div class="modal-body">
    <input type="hidden" id="secId" />
    <div class="form-row full">
      <div class="form-group"><label>Sector Name *</label><input type="text" id="secName" /></div>
    </div>
  </div>
  <div class="modal-footer">
    <button class="btn-cancel" onclick="document.getElementById('dlgSector').close()">Cancel</button>
    <button class="btn-save" onclick="saveSector()">Save</button>
  </div>
</dialog>

<!-- Add / Edit Stage -->
<dialog id="dlgStage">
  <div class="modal-header">
    <span class="modal-title" id="dlgStageTitle">Add Stage</span>
    <button class="modal-close" onclick="document.getElementById('dlgStage').close()">×</button>
  </div>
  <div class="modal-body">
    <input type="hidden" id="stgId" />
    <div class="form-row full">
      <div class="form-group"><label>Stage Name *</label><input type="text" id="stgName" /></div>
    </div>
  </div>
  <div class="modal-footer">
    <button class="btn-cancel" onclick="document.getElementById('dlgStage').close()">Cancel</button>
    <button class="btn-save" onclick="saveStage()">Save</button>
  </div>
</dialog>

<!-- ══════════════════════════════════════════════════════════════
     JAVASCRIPT
═══════════════════════════════════════════════════════════════ -->
<script>
// ── Toast ─────────────────────────────────────────────────────────
function toast(msg, type='success') {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.className = type;
  el.style.display = 'block';
  setTimeout(() => { el.style.display = 'none'; }, 3000);
}

// ── Detail row toggle ─────────────────────────────────────────────
function toggleDetail(i) {
  const row = document.getElementById('detail-' + i);
  const btn = row.previousElementSibling.querySelector('.btn-expand');
  const open = row.classList.toggle('open');
  btn.textContent = open ? '▾' : '▸';
}

// ── Client-side table search (sectors / stages) ───────────────────
function filterTable(tableId, query) {
  const q = query.toLowerCase();
  document.querySelectorAll('#' + tableId + ' tbody tr').forEach(tr => {
    tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}

// ── Generic AJAX post to actions.php ─────────────────────────────
async function postAction(data) {
  const fd = new FormData();
  fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
  for (const [k, v] of Object.entries(data)) fd.append(k, v ?? '');
  const res = await fetch('actions.php', { method: 'POST', body: fd });
  return res.json();
}

// ─────────────────────────────────────────────────────────────────
// SUBMISSIONS
// ─────────────────────────────────────────────────────────────────

function openAddSubmission() {
  document.getElementById('dlgSubmissionTitle').textContent = 'Add Submission';
  document.getElementById('sSubmissionId').value = '';
  document.getElementById('sCompanyId').value    = '';
  ['sCompanyName','sCompanyWebsite','sSectorName','sHqCountry','sHqCity',
   'sYearFounded','sTeamSize','sFounderFirst','sFounderLast','sFounderEmail',
   'sFounderRole','sFounderCountry','sFounderCity','sElevatorPitch'].forEach(id => {
    document.getElementById(id).value = '';
  });
  document.getElementById('sStageName').value = '';
  document.getElementById('sStageCustom').style.display = 'none';
  // Show founder fields for add mode
  ['founderFields','founderFields2','founderFields3'].forEach(id => {
    document.getElementById(id).style.display = '';
  });
  document.getElementById('dlgSubmission').showModal();
}

function openEditSubmission(row) {
  document.getElementById('dlgSubmissionTitle').textContent = 'Edit Submission';
  document.getElementById('sSubmissionId').value  = row.submission_id;
  document.getElementById('sCompanyId').value     = row.company_id;
  document.getElementById('sCompanyName').value   = row.company_name   || '';
  document.getElementById('sCompanyWebsite').value= row.website        || '';
  document.getElementById('sSectorName').value    = row.sector_name    || '';
  document.getElementById('sHqCountry').value     = row.hq_country     || '';
  document.getElementById('sHqCity').value        = row.hq_city        || '';
  document.getElementById('sYearFounded').value   = row.year_founded   || '';
  document.getElementById('sTeamSize').value      = row.team_size      || '';
  document.getElementById('sElevatorPitch').value = row.elevator_pitch || '';

  // Set stage dropdown
  const stageSelect = document.getElementById('sStageName');
  let stageFound = false;
  for (let opt of stageSelect.options) {
    if (opt.value === row.stage_name) { opt.selected = true; stageFound = true; break; }
  }
  if (!stageFound) {
    stageSelect.value = '';
  }

  // Hide founder fields in edit mode (founder editing is more complex — shown separately)
  ['founderFields','founderFields2','founderFields3'].forEach(id => {
    document.getElementById(id).style.display = 'none';
  });
  document.getElementById('dlgSubmission').showModal();
}

document.getElementById('sStageName').addEventListener('change', function() {
  document.getElementById('sStageCustom').style.display = this.value === '__custom__' ? '' : 'none';
});

async function saveSubmission() {
  const submissionId = document.getElementById('sSubmissionId').value;
  const stageSelect  = document.getElementById('sStageName');
  const stageName    = stageSelect.value === '__custom__'
    ? document.getElementById('sStageCustom').value.trim()
    : stageSelect.value;

  const data = {
    action:          submissionId ? 'edit_submission' : 'add_submission',
    submission_id:   submissionId,
    company_id:      document.getElementById('sCompanyId').value,
    company_name:    document.getElementById('sCompanyName').value,
    company_website: document.getElementById('sCompanyWebsite').value,
    sector_name:     document.getElementById('sSectorName').value,
    stage_name:      stageName,
    hq_country:      document.getElementById('sHqCountry').value,
    hq_city:         document.getElementById('sHqCity').value,
    year_founded:    document.getElementById('sYearFounded').value,
    team_size:       document.getElementById('sTeamSize').value,
    elevator_pitch:  document.getElementById('sElevatorPitch').value,
    founder_first:   document.getElementById('sFounderFirst').value,
    founder_last:    document.getElementById('sFounderLast').value,
    founder_email:   document.getElementById('sFounderEmail').value,
    founder_role:    document.getElementById('sFounderRole').value,
    founder_country: document.getElementById('sFounderCountry').value,
    founder_city:    document.getElementById('sFounderCity').value,
  };
  const res = await postAction(data);
  if (res.success) {
    document.getElementById('dlgSubmission').close();
    toast(res.message);
    setTimeout(() => location.reload(), 900);
  } else {
    toast(res.message, 'error');
  }
}

async function deleteSubmission(companyId, btn) {
  if (!confirm('Delete this submission and all related data? This cannot be undone.')) return;
  const res = await postAction({ action: 'delete_submission', company_id: companyId });
  if (res.success) {
    btn.closest('tr').remove();
    toast('Submission deleted.');
  } else {
    toast(res.message, 'error');
  }
}

// Pipeline status + notes
async function updateStatus(id, sel) {
  const prev = sel.dataset.prev || sel.querySelector('option[selected]')?.value;
  try {
    const res = await postAction({ action: 'update_status', submission_id: id, status: sel.value });
    if (res.success) {
      const badge = document.getElementById('stbadge-' + id);
      badge.className = 'badge st-' + sel.value;
      badge.textContent = sel.value;
      const upd = document.getElementById('stupd-' + id);
      if (upd && res.updated_at) upd.textContent = res.updated_at;
      toast('Status updated.');
      setTimeout(() => location.reload(), 700); // refresh counts
    } else {
      toast(res.message, 'error');
      if (prev) sel.value = prev;
    }
  } catch (e) { toast('Network error. Please try again.', 'error'); }
}

async function saveNotes(id, btn) {
  btn.disabled = true;
  try {
    const res = await postAction({ action: 'save_notes', submission_id: id, notes: document.getElementById('notes-' + id).value });
    toast(res.message, res.success ? 'success' : 'error');
  } catch (e) { toast('Network error. Please try again.', 'error'); }
  btn.disabled = false;
}

// ─────────────────────────────────────────────────────────────────
// NEWSLETTER
// ─────────────────────────────────────────────────────────────────

function openAddSubscriber() {
  document.getElementById('dlgSubscriberTitle').textContent = 'Add Subscriber';
  document.getElementById('nSubscriberId').value = '';
  ['nFirstName','nLastName','nEmail','nRole','nCompanyName'].forEach(id => {
    document.getElementById(id).value = '';
  });
  document.getElementById('dlgSubscriber').showModal();
}

function openEditSubscriber(sub) {
  document.getElementById('dlgSubscriberTitle').textContent = 'Edit Subscriber';
  document.getElementById('nSubscriberId').value = sub.subscriber_id;
  document.getElementById('nFirstName').value    = sub.first_name   || '';
  document.getElementById('nLastName').value     = sub.last_name    || '';
  document.getElementById('nEmail').value        = sub.email        || '';
  document.getElementById('nRole').value         = sub.role         || '';
  document.getElementById('nCompanyName').value  = sub.company_name || '';
  document.getElementById('dlgSubscriber').showModal();
}

async function saveSubscriber() {
  const id = document.getElementById('nSubscriberId').value;
  const data = {
    action:        id ? 'edit_subscriber' : 'add_subscriber',
    subscriber_id: id,
    first_name:    document.getElementById('nFirstName').value,
    last_name:     document.getElementById('nLastName').value,
    email:         document.getElementById('nEmail').value,
    role:          document.getElementById('nRole').value,
    company_name:  document.getElementById('nCompanyName').value,
  };
  const res = await postAction(data);
  if (res.success) {
    document.getElementById('dlgSubscriber').close();
    toast(res.message);
    setTimeout(() => location.reload(), 900);
  } else {
    toast(res.message, 'error');
  }
}

async function deleteSubscriber(id, btn) {
  if (!confirm('Delete this subscriber?')) return;
  const res = await postAction({ action: 'delete_subscriber', subscriber_id: id });
  if (res.success) {
    btn.closest('tr').remove();
    toast('Subscriber deleted.');
  } else {
    toast(res.message, 'error');
  }
}

// ─────────────────────────────────────────────────────────────────
// SECTORS
// ─────────────────────────────────────────────────────────────────

function openAddSector() {
  document.getElementById('dlgSectorTitle').textContent = 'Add Sector';
  document.getElementById('secId').value   = '';
  document.getElementById('secName').value = '';
  document.getElementById('dlgSector').showModal();
}

function openEditSector(id, name) {
  document.getElementById('dlgSectorTitle').textContent = 'Rename Sector';
  document.getElementById('secId').value   = id;
  document.getElementById('secName').value = name;
  document.getElementById('dlgSector').showModal();
}

async function saveSector() {
  const id = document.getElementById('secId').value;
  const data = {
    action:      id ? 'edit_sector' : 'add_sector',
    sector_id:   id,
    sector_name: document.getElementById('secName').value,
  };
  const res = await postAction(data);
  if (res.success) {
    document.getElementById('dlgSector').close();
    toast(res.message);
    setTimeout(() => location.reload(), 900);
  } else {
    toast(res.message, 'error');
  }
}

async function deleteSector(id, btn) {
  if (!confirm('Delete this sector?')) return;
  const res = await postAction({ action: 'delete_sector', sector_id: id });
  if (res.success) {
    btn.closest('tr').remove();
    toast('Sector deleted.');
  } else {
    toast(res.message, 'error');
  }
}

// ─────────────────────────────────────────────────────────────────
// STAGES
// ─────────────────────────────────────────────────────────────────

function openAddStage() {
  document.getElementById('dlgStageTitle').textContent = 'Add Stage';
  document.getElementById('stgId').value   = '';
  document.getElementById('stgName').value = '';
  document.getElementById('dlgStage').showModal();
}

function openEditStage(id, name) {
  document.getElementById('dlgStageTitle').textContent = 'Rename Stage';
  document.getElementById('stgId').value   = id;
  document.getElementById('stgName').value = name;
  document.getElementById('dlgStage').showModal();
}

async function saveStage() {
  const id = document.getElementById('stgId').value;
  const data = {
    action:     id ? 'edit_stage' : 'add_stage',
    stage_id:   id,
    stage_name: document.getElementById('stgName').value,
  };
  const res = await postAction(data);
  if (res.success) {
    document.getElementById('dlgStage').close();
    toast(res.message);
    setTimeout(() => location.reload(), 900);
  } else {
    toast(res.message, 'error');
  }
}

async function deleteStage(id, btn) {
  if (!confirm('Delete this stage?')) return;
  const res = await postAction({ action: 'delete_stage', stage_id: id });
  if (res.success) {
    btn.closest('tr').remove();
    toast('Stage deleted.');
  } else {
    toast(res.message, 'error');
  }
}
</script>
</body>
</html>
