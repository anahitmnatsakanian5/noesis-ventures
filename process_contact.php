<?php
// process_contact.php
require_once 'config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

try {
    // Start a database transaction so everything rolls back safely if any step fails
    $pdo->beginTransaction();

    // 1. Process and Insert the Company Info
    $companyName = $_POST['companyName'] ?? '';
    $companyWebsite = $_POST['companyWebsite'] ?? '';
    
    $stmt = $pdo->prepare("INSERT INTO Company (name, website) VALUES (?, ?)");
    $stmt->execute([$companyName, $companyWebsite]);
    $companyId = $pdo->lastInsertId();

    // 2. Insert Company HQ Context
    $hqCountry = $_POST['companyCountry'] ?? '';
    $hqCity = $_POST['companyCity'] ?? '';
    $yearFounded = !empty($_POST['companyYear']) ? (int)$_POST['companyYear'] : null;

    $stmt = $pdo->prepare("INSERT INTO Company_HQ (company_id, hq_country, hq_city, year_founded) VALUES (?, ?, ?, ?)");
    $stmt->execute([$companyId, $hqCountry, $hqCity, $yearFounded]);

    // 3. Look up or Insert the Sector ID
    $sectorName = trim($_POST['companySector'] ?? '');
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
    $stageName = trim($_POST['companyStage'] ?? '');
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

    // 5. Process Founders Map
    $foundersData = $_POST['founder'] ?? [];
    $primaryContactFounderId = null;

    foreach ($foundersData as $index => $founder) {
        $fname = $founder['name'] ?? '';
        $lname = $founder['surname'] ?? '';
        $email = $founder['email'] ?? '';
        $role = $founder['role'] ?? '';
        $country = $founder['country'] ?? '';
        $city = $founder['city'] ?? '';

        if (empty($email)) continue;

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
    $teamSize = !empty($_POST['teamSize']) ? (int)$_POST['teamSize'] : null;
    $pitch = $_POST['pitch'] ?? '';

    $stmt = $pdo->prepare("INSERT INTO Submission (company_id, primary_contact_founder_id, stage_id, team_size, elevator_pitch) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$companyId, $primaryContactFounderId, $stageId, $teamSize, $pitch]);

    // Commit changes to database
    $pdo->commit();

    echo json_encode(['success' => true, 'message' => 'Your submission has been captured successfully!']);

} catch (Exception $e) {
    // Rollback changes to prevent database corruption if anything crashes
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'System Error: ' . $e->getMessage()]);
}
?>