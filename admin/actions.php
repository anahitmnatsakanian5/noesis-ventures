<?php
session_start();
if (empty($_SESSION['admin_logged_in'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

require_once '../config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$action = $_POST['action'] ?? '';

try {
    switch ($action) {

        // ============================================================
        // SUBMISSIONS
        // ============================================================

        case 'add_submission':
            $pdo->beginTransaction();

            $companyName    = trim($_POST['company_name']    ?? '');
            $companyWebsite = trim($_POST['company_website'] ?? '');
            $sector         = trim($_POST['sector_name']     ?? '');
            $stageName      = trim($_POST['stage_name']      ?? '');
            $hqCountry      = trim($_POST['hq_country']      ?? '');
            $hqCity         = trim($_POST['hq_city']         ?? '');
            $yearFounded    = !empty($_POST['year_founded'])  ? (int)$_POST['year_founded']  : null;
            $teamSize       = !empty($_POST['team_size'])     ? (int)$_POST['team_size']      : null;
            $pitch          = trim($_POST['elevator_pitch']  ?? '');
            $fnFirst        = trim($_POST['founder_first']   ?? '');
            $fnLast         = trim($_POST['founder_last']    ?? '');
            $fnEmail        = trim($_POST['founder_email']   ?? '');
            $fnRole         = trim($_POST['founder_role']    ?? '');
            $fnCountry      = trim($_POST['founder_country'] ?? '');
            $fnCity         = trim($_POST['founder_city']    ?? '');

            if (!$companyName || !$fnEmail) {
                throw new Exception('Company name and founder email are required.');
            }

            // Company
            $stmt = $pdo->prepare("INSERT INTO Company (name, website) VALUES (?, ?)");
            $stmt->execute([$companyName, $companyWebsite]);
            $companyId = $pdo->lastInsertId();

            // HQ
            $stmt = $pdo->prepare("INSERT INTO Company_HQ (company_id, hq_country, hq_city, year_founded) VALUES (?, ?, ?, ?)");
            $stmt->execute([$companyId, $hqCountry, $hqCity, $yearFounded]);

            // Sector
            $sectorId = null;
            if ($sector) {
                $stmt = $pdo->prepare("SELECT sector_id FROM Sector WHERE LOWER(sector_name) = LOWER(?)");
                $stmt->execute([$sector]);
                $row = $stmt->fetch();
                if ($row) {
                    $sectorId = $row['sector_id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO Sector (sector_name) VALUES (?)");
                    $stmt->execute([$sector]);
                    $sectorId = $pdo->lastInsertId();
                }
                $stmt = $pdo->prepare("INSERT IGNORE INTO Company_Sector (company_id, sector_id) VALUES (?, ?)");
                $stmt->execute([$companyId, $sectorId]);
            }

            // Stage
            $stageId = null;
            if ($stageName) {
                $stmt = $pdo->prepare("SELECT stage_id FROM Stage WHERE LOWER(stage_name) = LOWER(?)");
                $stmt->execute([$stageName]);
                $row = $stmt->fetch();
                if ($row) {
                    $stageId = $row['stage_id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO Stage (stage_name) VALUES (?)");
                    $stmt->execute([$stageName]);
                    $stageId = $pdo->lastInsertId();
                }
            }

            // Founder
            $stmt = $pdo->prepare("SELECT founder_id FROM Founder WHERE email = ?");
            $stmt->execute([$fnEmail]);
            $existingFounder = $stmt->fetch();
            if ($existingFounder) {
                $founderId = $existingFounder['founder_id'];
            } else {
                $stmt = $pdo->prepare("INSERT INTO Founder (first_name, last_name, email, role, country, city) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$fnFirst, $fnLast, $fnEmail, $fnRole, $fnCountry, $fnCity]);
                $founderId = $pdo->lastInsertId();
            }
            $stmt = $pdo->prepare("INSERT IGNORE INTO Company_Founder (company_id, founder_id) VALUES (?, ?)");
            $stmt->execute([$companyId, $founderId]);

            // Submission
            $stmt = $pdo->prepare("INSERT INTO Submission (company_id, primary_contact_founder_id, stage_id, team_size, elevator_pitch) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$companyId, $founderId, $stageId, $teamSize, $pitch]);

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Submission added successfully.']);
            break;

        // ────────────────────────────────────────────────────────────

        case 'edit_submission':
            $pdo->beginTransaction();

            $submissionId   = (int)($_POST['submission_id']  ?? 0);
            $companyId      = (int)($_POST['company_id']     ?? 0);
            $companyName    = trim($_POST['company_name']    ?? '');
            $companyWebsite = trim($_POST['company_website'] ?? '');
            $sectorName     = trim($_POST['sector_name']     ?? '');
            $stageName      = trim($_POST['stage_name']      ?? '');
            $hqCountry      = trim($_POST['hq_country']      ?? '');
            $hqCity         = trim($_POST['hq_city']         ?? '');
            $yearFounded    = !empty($_POST['year_founded'])  ? (int)$_POST['year_founded']  : null;
            $teamSize       = !empty($_POST['team_size'])     ? (int)$_POST['team_size']      : null;
            $pitch          = trim($_POST['elevator_pitch']  ?? '');

            if (!$submissionId || !$companyId) {
                throw new Exception('Missing required IDs.');
            }

            // Update Company
            $stmt = $pdo->prepare("UPDATE Company SET name = ?, website = ? WHERE company_id = ?");
            $stmt->execute([$companyName, $companyWebsite, $companyId]);

            // Update HQ
            $stmt = $pdo->prepare("UPDATE Company_HQ SET hq_country = ?, hq_city = ?, year_founded = ? WHERE company_id = ?");
            $stmt->execute([$hqCountry, $hqCity, $yearFounded, $companyId]);

            // Update Sector (replace link)
            if ($sectorName) {
                $stmt = $pdo->prepare("SELECT sector_id FROM Sector WHERE LOWER(sector_name) = LOWER(?)");
                $stmt->execute([$sectorName]);
                $row = $stmt->fetch();
                if ($row) {
                    $sectorId = $row['sector_id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO Sector (sector_name) VALUES (?)");
                    $stmt->execute([$sectorName]);
                    $sectorId = $pdo->lastInsertId();
                }
                $stmt = $pdo->prepare("DELETE FROM Company_Sector WHERE company_id = ?");
                $stmt->execute([$companyId]);
                $stmt = $pdo->prepare("INSERT INTO Company_Sector (company_id, sector_id) VALUES (?, ?)");
                $stmt->execute([$companyId, $sectorId]);
            }

            // Update Stage
            $stageId = null;
            if ($stageName) {
                $stmt = $pdo->prepare("SELECT stage_id FROM Stage WHERE LOWER(stage_name) = LOWER(?)");
                $stmt->execute([$stageName]);
                $row = $stmt->fetch();
                if ($row) {
                    $stageId = $row['stage_id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO Stage (stage_name) VALUES (?)");
                    $stmt->execute([$stageName]);
                    $stageId = $pdo->lastInsertId();
                }
            }

            // Update Submission
            $stmt = $pdo->prepare("UPDATE Submission SET stage_id = ?, team_size = ?, elevator_pitch = ? WHERE submission_id = ?");
            $stmt->execute([$stageId, $teamSize, $pitch, $submissionId]);

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Submission updated successfully.']);
            break;

        // ────────────────────────────────────────────────────────────

        case 'delete_submission':
            $companyId = (int)($_POST['company_id'] ?? 0);
            if (!$companyId) throw new Exception('Missing company ID.');
            // Deleting the company cascades to: Company_HQ, Company_Sector, Company_Founder, Submission
            $stmt = $pdo->prepare("DELETE FROM Company WHERE company_id = ?");
            $stmt->execute([$companyId]);
            echo json_encode(['success' => true, 'message' => 'Submission deleted.']);
            break;

        // ============================================================
        // NEWSLETTER SUBSCRIBERS
        // ============================================================

        case 'add_subscriber':
            $firstName   = trim($_POST['first_name']   ?? '');
            $lastName    = trim($_POST['last_name']    ?? '');
            $email       = trim($_POST['email']        ?? '');
            $companyName = trim($_POST['company_name'] ?? '');
            $role        = trim($_POST['role']         ?? '');

            if (!$firstName || !$lastName || !$email) {
                throw new Exception('First name, last name, and email are required.');
            }

            $stmt = $pdo->prepare("INSERT INTO Newsletter_Subscriber (first_name, last_name, email, company_name, role) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$firstName, $lastName, $email, $companyName, $role]);
            echo json_encode(['success' => true, 'message' => 'Subscriber added.']);
            break;

        case 'edit_subscriber':
            $id          = (int)($_POST['subscriber_id'] ?? 0);
            $firstName   = trim($_POST['first_name']     ?? '');
            $lastName    = trim($_POST['last_name']      ?? '');
            $email       = trim($_POST['email']          ?? '');
            $companyName = trim($_POST['company_name']   ?? '');
            $role        = trim($_POST['role']           ?? '');

            if (!$id) throw new Exception('Missing subscriber ID.');

            $stmt = $pdo->prepare("UPDATE Newsletter_Subscriber SET first_name=?, last_name=?, email=?, company_name=?, role=? WHERE subscriber_id=?");
            $stmt->execute([$firstName, $lastName, $email, $companyName, $role, $id]);
            echo json_encode(['success' => true, 'message' => 'Subscriber updated.']);
            break;

        case 'delete_subscriber':
            $id = (int)($_POST['subscriber_id'] ?? 0);
            if (!$id) throw new Exception('Missing subscriber ID.');
            $stmt = $pdo->prepare("DELETE FROM Newsletter_Subscriber WHERE subscriber_id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Subscriber deleted.']);
            break;

        // ============================================================
        // SECTORS
        // ============================================================

        case 'add_sector':
            $name = trim($_POST['sector_name'] ?? '');
            if (!$name) throw new Exception('Sector name is required.');
            $stmt = $pdo->prepare("INSERT INTO Sector (sector_name) VALUES (?)");
            $stmt->execute([$name]);
            echo json_encode(['success' => true, 'message' => 'Sector added.']);
            break;

        case 'edit_sector':
            $id   = (int)($_POST['sector_id']   ?? 0);
            $name = trim($_POST['sector_name']  ?? '');
            if (!$id || !$name) throw new Exception('Sector ID and name are required.');
            $stmt = $pdo->prepare("UPDATE Sector SET sector_name = ? WHERE sector_id = ?");
            $stmt->execute([$name, $id]);
            echo json_encode(['success' => true, 'message' => 'Sector updated.']);
            break;

        case 'delete_sector':
            $id = (int)($_POST['sector_id'] ?? 0);
            if (!$id) throw new Exception('Missing sector ID.');
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM Company_Sector WHERE sector_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) {
                echo json_encode(['success' => false, 'message' => 'Cannot delete: companies are linked to this sector.']);
                break;
            }
            $stmt = $pdo->prepare("DELETE FROM Sector WHERE sector_id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Sector deleted.']);
            break;

        // ============================================================
        // STAGES
        // ============================================================

        case 'add_stage':
            $name = trim($_POST['stage_name'] ?? '');
            if (!$name) throw new Exception('Stage name is required.');
            $stmt = $pdo->prepare("INSERT INTO Stage (stage_name) VALUES (?)");
            $stmt->execute([$name]);
            echo json_encode(['success' => true, 'message' => 'Stage added.']);
            break;

        case 'edit_stage':
            $id   = (int)($_POST['stage_id']   ?? 0);
            $name = trim($_POST['stage_name']  ?? '');
            if (!$id || !$name) throw new Exception('Stage ID and name are required.');
            $stmt = $pdo->prepare("UPDATE Stage SET stage_name = ? WHERE stage_id = ?");
            $stmt->execute([$name, $id]);
            echo json_encode(['success' => true, 'message' => 'Stage updated.']);
            break;

        case 'delete_stage':
            $id = (int)($_POST['stage_id'] ?? 0);
            if (!$id) throw new Exception('Missing stage ID.');
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM Submission WHERE stage_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) {
                echo json_encode(['success' => false, 'message' => 'Cannot delete: submissions are linked to this stage.']);
                break;
            }
            $stmt = $pdo->prepare("DELETE FROM Stage WHERE stage_id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Stage deleted.']);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
