<?php
// Shared bootstrap for admin pages: session + auth check, CSRF token,
// escape helpers, navigation and shared filter validation.
require_once __DIR__ . '/../config.php';
start_admin_session();

/** Authenticated pages redirect to login; $json=true returns 403 instead. */
function admin_require_auth(bool $redirect = true): void {
    if (empty($_SESSION['admin_logged_in'])) {
        if ($redirect) {
            header('Location: login.php');
        } else {
            http_response_code(403);
            echo 'Not authenticated.';
        }
        exit;
    }
}

admin_require_auth();

// If the database has not been updated with the latest schema.sql, say so clearly
// instead of crashing with a database error.
function admin_schema_ready(PDO $pdo): bool {
    $need = [['Submission', 'status'], ['Newsletter_Subscriber', 'is_confirmed'], ['Page_View', 'view_id'], ['Job_Application', 'application_id']];
    try {
        $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        foreach ($need as [$t, $col]) {
            $q->execute([$t, $col]);
            if ((int)$q->fetchColumn() === 0) return false;
        }
        return true;
    } catch (Throwable $e) {
        error_log('admin schema check failed: ' . $e->getMessage());
        return false;
    }
}
if (!admin_schema_ready($pdo)) {
    http_response_code(503);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Database update needed</title>'
       . '<style>body{font-family:Georgia,serif;background:#f6f1e6;color:#0f1a30;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:24px}'
       . '.box{max-width:560px;background:#fff;border:1px solid #dcd3bf;border-top:3px solid #b08d3e;padding:32px}h1{font-size:1.3rem;margin:0 0 12px}p{line-height:1.7;color:#5b6377}code{background:#f6f1e6;padding:2px 6px}</style></head>'
       . '<body><div class="box"><h1>Database update needed</h1>'
       . '<p>The admin panel needs the latest database tables. In phpMyAdmin, select <code>VC_database</code>, open the <strong>Import</strong> tab and import <code>schema.sql</code> from the project folder. It is safe to run again and keeps your existing data. Then reload this page.</p>'
       . '<p><a href="logout.php">Log out</a></p></div></body></html>';
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// JSON safe for use inside a single-quoted HTML attribute
function jattr($v): string { return json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE); }

const PIPELINE_STATUSES = ['new', 'reviewing', 'meeting', 'passed', 'invested'];
const SUBSCRIBER_STATES = ['confirmed', 'pending', 'unsubscribed'];
const JOB_APP_STATUSES = ['new', 'reviewing', 'interview', 'offer', 'rejected'];

/** Top navigation (Board, Analytics, Log out). $active: submissions|dashboard */
function admin_nav(string $active): void {
    $items = ['submissions' => ['index.php', 'Board'], 'dashboard' => ['dashboard.php', 'Analytics']];
    echo '<header class="adm-header"><div class="adm-brand">Noesis Ventures <span>· Admin</span></div><nav class="adm-nav" aria-label="Admin">';
    foreach ($items as $key => [$href, $label]) {
        echo '<a href="' . h($href) . '" class="adm-nav-link' . ($key === $active ? ' active' : '') . '">' . h($label) . '</a>';
    }
    echo '<a href="logout.php" class="adm-nav-link btn-logout">Log out</a></nav></header>';
}

/** Valid YYYY-MM-DD or ''. */
function clean_date($v): string {
    $v = is_string($v) ? trim($v) : '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        [$y, $m, $d] = array_map('intval', explode('-', $v));
        if (checkdate($m, $d, $y)) return $v;
    }
    return '';
}

function like_escape(string $s): string { return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s); }

/**
 * Validated submission filters from a query-string array.
 * Returns [whereSQL, params, cleanedFilters].
 */
function submission_filters(array $src): array {
    $f = [
        'search'    => mb_substr(trim((string)($src['search'] ?? '')), 0, 100),
        'stage'     => max(0, (int)($src['stage'] ?? 0)),
        'sector'    => max(0, (int)($src['sector'] ?? 0)),
        'status'    => in_array($src['status'] ?? '', PIPELINE_STATUSES, true) ? $src['status'] : '',
        'team_min'  => (($src['team_min'] ?? '') !== '' && is_numeric($src['team_min'])) ? (int)$src['team_min'] : null,
        'team_max'  => (($src['team_max'] ?? '') !== '' && is_numeric($src['team_max'])) ? (int)$src['team_max'] : null,
        'date_from' => clean_date($src['date_from'] ?? ''),
        'date_to'   => clean_date($src['date_to'] ?? ''),
    ];
    $where = ['1=1'];
    $p = [];
    if ($f['search'] !== '')    { $where[] = 'c.name LIKE ?';              $p[] = '%' . like_escape($f['search']) . '%'; }
    if ($f['stage'])            { $where[] = 'st.stage_id = ?';            $p[] = $f['stage']; }
    if ($f['sector'])           { $where[] = 'sec.sector_id = ?';          $p[] = $f['sector']; }
    if ($f['status'] !== '')    { $where[] = 's.status = ?';               $p[] = $f['status']; }
    if ($f['team_min'] !== null){ $where[] = 's.team_size >= ?';           $p[] = $f['team_min']; }
    if ($f['team_max'] !== null){ $where[] = 's.team_size <= ?';           $p[] = $f['team_max']; }
    if ($f['date_from'] !== '') { $where[] = 'DATE(s.submitted_at) >= ?';  $p[] = $f['date_from']; }
    if ($f['date_to'] !== '')   { $where[] = 'DATE(s.submitted_at) <= ?';  $p[] = $f['date_to']; }
    return [implode(' AND ', $where), $p, $f];
}

/** Validated newsletter filters. Returns [whereSQL, params, cleanedFilters]. */
function subscriber_filters(array $src): array {
    $f = [
        'nsearch'    => mb_substr(trim((string)($src['nsearch'] ?? '')), 0, 100),
        'nstate'     => in_array($src['nstate'] ?? '', SUBSCRIBER_STATES, true) ? $src['nstate'] : '',
        'ndate_from' => clean_date($src['ndate_from'] ?? ''),
        'ndate_to'   => clean_date($src['ndate_to'] ?? ''),
    ];
    $where = ['1=1'];
    $p = [];
    if ($f['nsearch'] !== '') {
        $like = '%' . like_escape($f['nsearch']) . '%';
        $where[] = '(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR company_name LIKE ?)';
        array_push($p, $like, $like, $like, $like);
    }
    if ($f['nstate'] === 'confirmed')        $where[] = '(is_confirmed = 1 AND unsubscribed_at IS NULL)';
    elseif ($f['nstate'] === 'pending')      $where[] = '(is_confirmed = 0 AND unsubscribed_at IS NULL)';
    elseif ($f['nstate'] === 'unsubscribed') $where[] = 'unsubscribed_at IS NOT NULL';
    if ($f['ndate_from'] !== '') { $where[] = 'DATE(subscribed_at) >= ?'; $p[] = $f['ndate_from']; }
    if ($f['ndate_to'] !== '')   { $where[] = 'DATE(subscribed_at) <= ?'; $p[] = $f['ndate_to']; }
    return [implode(' AND ', $where), $p, $f];
}

/** Shared CSS for the new admin pages (dashboard, content). */
function admin_css_link(): void { echo '<link rel="stylesheet" href="admin.css" />'; }

/** Validated job-application filters. Returns [whereSQL, params, cleanedFilters]. */
function job_app_filters(array $src): array {
    $f = [
        'asearch'    => mb_substr(trim((string)($src['asearch'] ?? '')), 0, 100),
        'astatus'    => in_array($src['astatus'] ?? '', JOB_APP_STATUSES, true) ? $src['astatus'] : '',
        'arole'      => mb_substr(trim((string)($src['arole'] ?? '')), 0, 150),
        'adate_from' => clean_date($src['adate_from'] ?? ''),
        'adate_to'   => clean_date($src['adate_to'] ?? ''),
    ];
    $where = ['1=1'];
    $p = [];
    if ($f['asearch'] !== '') {
        $like = '%' . like_escape($f['asearch']) . '%';
        $where[] = '(first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)';
        array_push($p, $like, $like, $like);
    }
    if ($f['astatus'] !== '')    { $where[] = 'status = ?';                $p[] = $f['astatus']; }
    if ($f['arole'] !== '')      { $where[] = 'role_title = ?';            $p[] = $f['arole']; }
    if ($f['adate_from'] !== '') { $where[] = 'DATE(submitted_at) >= ?';   $p[] = $f['adate_from']; }
    if ($f['adate_to'] !== '')   { $where[] = 'DATE(submitted_at) <= ?';   $p[] = $f['adate_to']; }
    return [implode(' AND ', $where), $p, $f];
}
