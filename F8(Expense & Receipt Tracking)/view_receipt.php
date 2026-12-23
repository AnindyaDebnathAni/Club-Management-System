<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';

$user = exp_require_login();
$expenseId = isset($_GET['expense_id']) ? (int) $_GET['expense_id'] : 0;
$forceDownload = isset($_GET['download']) && $_GET['download'] === '1';

if ($expenseId <= 0) {
    http_response_code(400);
    exit('Invalid expense ID.');
}

$sql = "SELECT ex.receipt_original_name, ex.receipt_stored_name, ex.receipt_mime_type,
               e.club_id
        FROM Expense ex
        INNER JOIN Budget_Request br ON br.budget_id = ex.budget_id
        INNER JOIN Event e ON e.event_id = br.event_id
        WHERE ex.expense_id = ? AND ex.entry_type = 'ACTUAL'
        LIMIT 1";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    exit('Database query failed.');
}
$stmt->bind_param('i', $expenseId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || empty($row['receipt_stored_name'])) {
    http_response_code(404);
    exit('Receipt not found.');
}

// Strict authorization: OCA or owning club member only
if (!exp_is_oca($user)) {
    if (!exp_is_club_member($user) || $user['club_id'] === null || (int) $row['club_id'] !== $user['club_id']) {
        http_response_code(403);
        exit('Access denied: you do not have permission to view this receipt.');
    }
}

$allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];
$mime = (string) ($row['receipt_mime_type'] ?? '');
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(403);
    exit('Unsupported receipt file type.');
}

// Never trust paths; resolve strictly via basename inside EXP_RECEIPT_DIR
$safeStored = basename((string) $row['receipt_stored_name']);
$filePath = EXP_RECEIPT_DIR . '/' . $safeStored;
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('Receipt file is missing from server storage.');
}

$downloadName = preg_replace('/[^\w.\- ()]/', '_', (string) ($row['receipt_original_name'] ?: $safeStored));
if ($downloadName === null || $downloadName === '') {
    $downloadName = $safeStored;
}

if (ob_get_level() > 0) {
    ob_end_clean();
}

$disposition = $forceDownload ? 'attachment' : 'inline';
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($filePath));
header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName . '"');
header('Cache-Control: private, max-age=300');

readfile($filePath);
exit;
