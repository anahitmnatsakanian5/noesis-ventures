<?php
// Authenticated CSV export: export.php?type=submissions|subscribers|applications|pageviews
require_once __DIR__ . '/_common.php'; // redirects to login if not authenticated

/** Neutralise CSV/formula injection: prefix risky leading characters with a single quote. */
function csv_cell($v): string {
    if ($v === null) return '';
    $s = (string)$v;
    if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s)) {
        return "'" . $s;
    }
    return $s;
}

$type = $_GET['type'] ?? '';
if (!is_string($type) || !in_array($type, ['submissions', 'subscribers', 'applications', 'pageviews'], true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Invalid export type.';
    exit;
}

try {
    if ($type === 'submissions') {
        [$where, $params] = submission_filters($_GET);
        $header = ['Submitted', 'Company', 'Website', 'Sector', 'Stage', 'Status', 'Status updated', 'Team size',
                   'HQ country', 'HQ city', 'Year founded', 'Founder', 'Founder email', 'Founder role', 'Elevator pitch', 'Notes'];
        $stmt = $pdo->prepare("
            SELECT s.submitted_at, c.name AS company, c.website,
                   COALESCE(sec.sector_name,'') AS sector, COALESCE(st.stage_name,'') AS stage,
                   s.status, s.status_updated_at, s.team_size,
                   hq.hq_country, hq.hq_city, hq.year_founded,
                   CONCAT(COALESCE(f.first_name,''), ' ', COALESCE(f.last_name,'')) AS founder,
                   f.email AS founder_email, f.role AS founder_role, s.elevator_pitch, s.notes
            FROM Submission s
            JOIN Company c ON c.company_id = s.company_id
            LEFT JOIN Stage st ON st.stage_id = s.stage_id
            LEFT JOIN Founder f ON f.founder_id = s.primary_contact_founder_id
            LEFT JOIN Company_HQ hq ON hq.company_id = s.company_id
            LEFT JOIN Company_Sector cs ON cs.company_id = c.company_id
            LEFT JOIN Sector sec ON sec.sector_id = cs.sector_id
            WHERE $where
            ORDER BY s.submitted_at DESC
        ");
        $stmt->execute($params);
    } elseif ($type === 'applications') {
        [$where, $params] = job_app_filters($_GET);
        $header = ['Submitted', 'Role', 'First name', 'Last name', 'Email', 'Phone', 'Link', 'Status', 'Status updated', 'Message', 'Notes'];
        $stmt = $pdo->prepare("
            SELECT submitted_at, role_title, first_name, last_name, email, phone, profile_url, status, status_updated_at, cover_note, notes
            FROM Job_Application
            WHERE $where
            ORDER BY submitted_at DESC
        ");
        $stmt->execute($params);
    } elseif ($type === 'subscribers') {
        [$where, $params] = subscriber_filters($_GET);
        $header = ['Subscribed', 'First name', 'Last name', 'Email', 'Company', 'Role', 'Status', 'Confirmed at', 'Unsubscribed at'];
        $stmt = $pdo->prepare("
            SELECT subscribed_at, first_name, last_name, email, company_name, role,
                   CASE WHEN unsubscribed_at IS NOT NULL THEN 'unsubscribed'
                        WHEN is_confirmed = 1 THEN 'confirmed' ELSE 'pending' END AS state,
                   confirmed_at, unsubscribed_at
            FROM Newsletter_Subscriber
            WHERE $where
            ORDER BY subscribed_at DESC
        ");
        $stmt->execute($params);
    } else {
        $from = clean_date($_GET['date_from'] ?? '');
        $to   = clean_date($_GET['date_to'] ?? '');
        $where = ['1=1'];
        $params = [];
        if ($from !== '') { $where[] = 'DATE(viewed_at) >= ?'; $params[] = $from; }
        if ($to !== '')   { $where[] = 'DATE(viewed_at) <= ?'; $params[] = $to; }
        $header = ['Viewed at', 'Path', 'Referrer host', 'Language'];
        $stmt = $pdo->prepare("SELECT viewed_at, path, referrer_host, lang FROM Page_View WHERE " . implode(' AND ', $where) . " ORDER BY viewed_at DESC LIMIT 200000");
        $stmt->execute($params);
    }
} catch (Throwable $e) {
    error_log('admin/export.php error: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Export failed. Please try again.';
    exit;
}

$filename = 'noesis-' . $type . '-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
fputcsv($out, $header, ',', '"', '\\');
while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
    fputcsv($out, array_map('csv_cell', $row), ',', '"', '\\');
}
fclose($out);
