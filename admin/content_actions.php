<?php
// JSON endpoint for the content manager (Portfolio_Company, Team_Member, Article).
// Same security pattern as actions.php: session check, CSRF, prepared statements,
// UserError messages shown to the admin, everything else logged + generic message.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_content_defs.php';
start_admin_session();
header('Content-Type: application/json');

if (empty($_SESSION['admin_logged_in'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$sentToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$sessToken = $_SESSION['csrf_token'] ?? '';
if (!is_string($sentToken) || $sessToken === '' || !hash_equals($sessToken, $sentToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid or missing security token. Please reload the page.']);
    exit;
}

$action   = $_POST['action'] ?? '';
$entities = content_entities();
$entKey   = $_POST['entity'] ?? '';

try {
    if (!is_string($entKey) || !isset($entities[$entKey])) {
        throw new UserError('Unknown content type.');
    }
    $ent   = $entities[$entKey];
    $table = $ent['table'];   // from the fixed whitelist, never from user input
    $pk    = $ent['pk'];
    $id    = (int)($_POST['id'] ?? 0);

    switch ($action) {

        case 'save':
            $values = content_validate($pdo, $ent, $_POST);
            $values['is_published'] = (($_POST['is_published'] ?? '0') === '1') ? 1 : 0;
            $cols = array_keys($values);

            try {
                if ($id) {
                    $set = implode(', ', array_map(fn($c) => "`$c` = ?", $cols));
                    $stmt = $pdo->prepare("UPDATE `$table` SET $set WHERE `$pk` = ?");
                    $stmt->execute([...array_values($values), $id]);
                    $msg = 'Saved.';
                } else {
                    $colSql = implode(', ', array_map(fn($c) => "`$c`", $cols));
                    $ph = implode(', ', array_fill(0, count($cols), '?'));
                    $stmt = $pdo->prepare("INSERT INTO `$table` ($colSql) VALUES ($ph)");
                    $stmt->execute(array_values($values));
                    $msg = 'Created.';
                }
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000' && isset($values['slug'])) {
                    error_log('admin/content_actions.php duplicate slug: ' . $e->getMessage());
                    throw new UserError('That slug is already in use. Please choose a different one.');
                }
                throw $e;
            }
            echo json_encode(['success' => true, 'message' => $msg]);
            break;

        case 'toggle':
            if (!$id) throw new UserError('Missing ID.');
            $stmt = $pdo->prepare("UPDATE `$table` SET is_published = 1 - is_published WHERE `$pk` = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Publish state changed.']);
            break;

        case 'delete':
            if (!$id) throw new UserError('Missing ID.');
            $stmt = $pdo->prepare("DELETE FROM `$table` WHERE `$pk` = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Deleted.']);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    }

} catch (UserError $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('admin/content_actions.php error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.']);
}
