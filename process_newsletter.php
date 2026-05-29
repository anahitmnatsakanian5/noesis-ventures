<?php
// process_newsletter.php
require_once 'config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$firstName = $_POST['name'] ?? '';
$lastName = $_POST['surname'] ?? '';
$email = $_POST['email'] ?? '';
$companyName = $_POST['company'] ?? '';
$role = $_POST['role'] ?? '';

if (empty($firstName) || empty($lastName) || empty($email)) {
    echo json_encode(['success' => false, 'message' => 'Please provide all required fields.']);
    exit;
}

try {
    // INSERT IGNORE avoids crashes if they are already on your email lists
    $stmt = $pdo->prepare("INSERT IGNORE INTO Newsletter_Subscriber (first_name, last_name, email, company_name, role) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$firstName, $lastName, $email, $companyName, $role]);

    if ($stmt->rowCount() === 0) {
        echo json_encode(['success' => true, 'message' => 'You are already on our newsletter list!']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Thank you for subscribing!']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'System Error: ' . $e->getMessage()]);
}
?>



