<?php
// process_contact.php
require_once 'config.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json');

function respond(bool $ok, string $msg): void {
    echo json_encode(['success' => $ok, 'message' => $msg]);
    exit;
}

// Read a trimmed string field (arrays / missing become '')
function field($v): string {
    return is_string($v) ? trim($v) : '';
}

// Validation failure: caught below and shown to the visitor
class ValidationError extends Exception {}

function need(string $v, string $label, int $max): string {
    if ($v === '') throw new ValidationError("Please fill in: $label.");
    if (mb_strlen($v) > $max) throw new ValidationError("$label is too long (max $max characters).");
    return $v;
}

function optional(string $v, string $label, int $max): string {
    if (mb_strlen($v) > $max) throw new ValidationError("$label is too long (max $max characters).");
    return $v;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Invalid request method.');
}

// Honeypot: bots fill hidden fields; pretend success and store nothing
if (field($_POST['website_url'] ?? '') !== '') {
    respond(true, 'Your submission has been captured successfully!');
}

try {
    // ---- Validate all input before touching the database ----
    $companyName    = need(field($_POST['companyName'] ?? ''), 'Company name', 255);
    $companyWebsite = optional(field($_POST['companyWebsite'] ?? ''), 'Website', 255);
    if ($companyWebsite !== '' && (!filter_var($companyWebsite, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $companyWebsite))) {
        throw new ValidationError('Please enter a valid website URL (starting with http:// or https://).');
    }
    $hqCountry  = need(field($_POST['companyCountry'] ?? ''), 'Country', 100);
    $hqCity     = need(field($_POST['companyCity'] ?? ''), 'City', 100);
    $sectorName = need(field($_POST['companySector'] ?? ''), 'Sector', 100);
    $stageName  = need(field($_POST['companyStage'] ?? ''), 'Stage', 100);
    $pitch      = need(field($_POST['pitch'] ?? ''), 'Elevator pitch', 1000);

    $yearRaw = field($_POST['companyYear'] ?? '');
    $yearFounded = null;
    if ($yearRaw !== '') {
        $yearFounded = filter_var($yearRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1800, 'max_range' => (int)date('Y') + 1]]);
        if ($yearFounded === false) throw new ValidationError('Please enter a valid year founded.');
    }
    $teamRaw = field($_POST['teamSize'] ?? '');
    $teamSize = null;
    if ($teamRaw !== '') {
        $teamSize = filter_var($teamRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($teamSize === false) throw new ValidationError('Please enter a valid team size.');
    }

    // Founders: at most 4; entries without an email are ignored (as before)
    $foundersData = is_array($_POST['founder'] ?? null) ? $_POST['founder'] : [];
    $founders = [];
    foreach ($foundersData as $index => $founder) {
        if (!is_array($founder)) continue;
        $email = field($founder['email'] ?? '');
        if ($email === '') continue;
        if (count($founders) >= 4) break;
        if (mb_strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationError('Please enter a valid founder email address.');
        }
        $founders[] = [
            'index'   => (int)$index,
            'email'   => $email,
            'name'    => need(field($founder['name'] ?? ''), 'Founder first name', 100),
            'surname' => need(field($founder['surname'] ?? ''), 'Founder surname', 100),
            'role'    => optional(field($founder['role'] ?? ''), 'Founder role', 100),
            'country' => optional(field($founder['country'] ?? ''), 'Founder country', 100),
            'city'    => optional(field($founder['city'] ?? ''), 'Founder city', 100),
        ];
    }
    if (!$founders) {
        throw new ValidationError('Please provide at least one founder with a valid email address.');
    }

    // Start a database transaction so everything rolls back safely if any step fails
    $pdo->beginTransaction();

    // 1. Company
    $stmt = $pdo->prepare("INSERT INTO Company (name, website) VALUES (?, ?)");
    $stmt->execute([$companyName, $companyWebsite]);
    $companyId = $pdo->lastInsertId();

    // 2. Company HQ
    $stmt = $pdo->prepare("INSERT INTO Company_HQ (company_id, hq_country, hq_city, year_founded) VALUES (?, ?, ?, ?)");
    $stmt->execute([$companyId, $hqCountry, $hqCity, $yearFounded]);

    // 3. Look up or Insert the Sector ID
    $stmt = $pdo->prepare("SELECT sector_id FROM Sector WHERE LOWER(sector_name) = LOWER(?)");
    $stmt->execute([$sectorName]);
    $sector = $stmt->fetch();

    if ($sector) {
        $sectorId = $sector['sector_id'];
    } else {
        $stmt = $pdo->prepare("INSERT INTO Sector (sector_name) VALUES (?)");
        $stmt->execute([$sectorName]);
        $sectorId = $pdo->lastInsertId();
    }

    // Connect Company to Sector inside the many-to-many bridge table
    $stmt = $pdo->prepare("INSERT INTO Company_Sector (company_id, sector_id) VALUES (?, ?)");
    $stmt->execute([$companyId, $sectorId]);

    // 4. Look up or Insert the Investment Stage ID
    $stmt = $pdo->prepare("SELECT stage_id FROM Stage WHERE LOWER(stage_name) = LOWER(?)");
    $stmt->execute([$stageName]);
    $stage = $stmt->fetch();

    if ($stage) {
        $stageId = $stage['stage_id'];
    } else {
        $stmt = $pdo->prepare("INSERT INTO Stage (stage_name) VALUES (?)");
        $stmt->execute([$stageName]);
        $stageId = $pdo->lastInsertId();
    }

    // 5. Process Founders
    $primaryContactFounderId = null;

    foreach ($founders as $f) {
        $fname = $f['name'];
        $lname = $f['surname'];
        $email = $f['email'];
        $role = $f['role'];
        $country = $f['country'];
        $city = $f['city'];
        $index = $f['index'];

        // Check if founder already exists by unique email
        $stmt = $pdo->prepare("SELECT founder_id FROM Founder WHERE email = ?");
        $stmt->execute([$email]);
        $existingFounder = $stmt->fetch();

        if ($existingFounder) {
            $founderId = $existingFounder['founder_id'];
        } else {
            $stmt = $pdo->prepare("INSERT INTO Founder (first_name, last_name, email, role, country, city) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$fname, $lname, $email, $role, $country, $city]);
            $founderId = $pdo->lastInsertId();
        }

        // Link founder to company in bridge table if not already linked
        $stmt = $pdo->prepare("INSERT IGNORE INTO Company_Founder (company_id, founder_id) VALUES (?, ?)");
        $stmt->execute([$companyId, $founderId]);

        // Keep track of Founder 1 to map as the main execution contact
        if ((int)$index === 1) {
            $primaryContactFounderId = $founderId;
        }
    }

    // 6. Complete the Final Submission Hub Record

    $stmt = $pdo->prepare("INSERT INTO Submission (company_id, primary_contact_founder_id, stage_id, team_size, elevator_pitch) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$companyId, $primaryContactFounderId, $stageId, $teamSize, $pitch]);

    // Commit changes to database
    $pdo->commit();

    // Emails (after commit): failures are logged and never change the response
    try {
        $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $primary = $founders[0];
        foreach ($founders as $f) {
            if ((int)$f['index'] === 1) { $primary = $f; break; }
        }
        $pName = mail_clean_header($primary['name']);

        $html = email_template('Thank you for your pitch',
            '<p>Hi ' . $e($primary['name']) . ',</p>'
            . '<p>Thank you for sending us the pitch for <strong>' . $e($companyName) . '</strong>. Our team will review it and get back to you.</p>'
            . '<p style="margin:16px 0 4px;"><strong>Your pitch</strong></p>'
            . '<blockquote style="margin:0;padding:8px 16px;border-left:3px solid #b08d3e;background:#f6f1e6;">' . nl2br($e($pitch)) . '</blockquote>');
        $text = "Hi {$primary['name']},\n\nThank you for sending us the pitch for $companyName. Our team will review it and get back to you.\n\nYour pitch:\n$pitch\n";
        if (!send_mail($primary['email'], 'We received your pitch for ' . mail_clean_header($companyName), $html, $text)) {
            error_log('process_contact.php: founder confirmation email not sent');
        }

        $team = getenv('TEAM_EMAIL');
        if (!is_string($team) || !filter_var($team, FILTER_VALIDATE_EMAIL)) $team = 'contact@noesis.vc';
        $rows = [
            'Company' => $companyName, 'Website' => $companyWebsite,
            'HQ' => $hqCity . ', ' . $hqCountry, 'Sector' => $sectorName, 'Stage' => $stageName,
            'Year founded' => $yearFounded ?? '', 'Team size' => $teamSize ?? '',
            'Primary contact' => $primary['name'] . ' ' . $primary['surname'] . ' <' . $primary['email'] . '>',
        ];
        $tHtml = '<table cellpadding="6" cellspacing="0" style="font-size:15px;">';
        $tText = '';
        foreach ($rows as $k => $v) {
            $tHtml .= '<tr><td style="color:#6b6552;">' . $e($k) . '</td><td>' . $e($v) . '</td></tr>';
            $tText .= "$k: $v\n";
        }
        $tHtml .= '</table><p><strong>Pitch</strong></p><p>' . nl2br($e($pitch)) . '</p>';
        $tText .= "\nPitch:\n$pitch\n";
        if (!send_mail($team, 'New pitch: ' . mail_clean_header($companyName), email_template('New pitch submission', $tHtml), $tText)) {
            error_log('process_contact.php: team notification email not sent');
        }
    } catch (Throwable $mailErr) {
        error_log('process_contact.php mail error: ' . $mailErr->getMessage());
    }

    echo json_encode(['success' => true, 'message' => 'Your submission has been captured successfully!']);

} catch (ValidationError $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(false, $e->getMessage());
} catch (Throwable $e) {
    // Rollback changes to prevent database corruption if anything crashes
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('process_contact.php error: ' . $e->getMessage());
    respond(false, 'Sorry, something went wrong while saving your submission. Please try again later.');
}
