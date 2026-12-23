<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/panel_guard.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$user = pan_current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
    exit;
}
if (!pan_is_oca($user)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'OCA authorisation required.']);
    exit;
}

$clubId = isset($_GET['club_id']) ? (int) $_GET['club_id'] : 0;
if ($clubId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Valid club_id is required.']);
    exit;
}

$stmt = $conn->prepare(
    "SELECT person_id, full_name, username, email
     FROM Person
     WHERE club_id = ? AND role = 'CLUB_MEMBER'
     ORDER BY full_name ASC, person_id ASC"
);
$stmt->bind_param('i', $clubId);
$stmt->execute();
$members = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

echo json_encode(['ok' => true, 'members' => $members]);
