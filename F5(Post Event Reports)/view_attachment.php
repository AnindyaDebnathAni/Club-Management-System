<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/report_guard.php';

$user = report_require_login();
$attachmentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$forceDownload = isset($_GET['download']) && $_GET['download'] === '1';

if ($attachmentId <= 0) {
    http_response_code(400);
    exit('Invalid attachment ID.');
}

$sql = "SELECT a.attachment_id, a.original_filename, a.stored_filename, a.mime_type, a.file_size,
               r.club_id, r.status AS report_status
        FROM Post_Event_Report_Attachment a
        INNER JOIN Post_Event_Report r ON r.report_id = a.report_id
        WHERE a.attachment_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    exit('Database query failed.');
}
$stmt->bind_param('i', $attachmentId);
$stmt->execute();
$att = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$att) {
    http_response_code(404);
    exit('Attachment not found.');
}

if (report_is_oca($user)) {
    if ($att['report_status'] === 'Draft') {
        http_response_code(403);
        exit('Draft report attachments cannot be accessed by OCA before submission.');
    }
} elseif (report_is_club_member($user)) {
    if ($user['club_id'] === null || (int) $att['club_id'] !== $user['club_id']) {
        http_response_code(403);
        exit('Access denied: you do not have permission to view another club\'s attachment.');
    }
} else {
    http_response_code(403);
    exit('Forbidden.');
}

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
$mime = (string) $att['mime_type'];
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(403);
    exit('Unsupported file type.');
}

$safeStored = basename((string) $att['stored_filename']);
$filePath = REPORT_UPLOAD_DIR . '/' . $safeStored;
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('Attachment file missing on server.');
}

$downloadName = preg_replace('/[^\w.\- ()]/', '_', (string) $att['original_filename']);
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
