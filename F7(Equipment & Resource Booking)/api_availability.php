<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

header('Content-Type: application/json; charset=utf-8');

$user = res_current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
    exit;
}

$resourceId = isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : 0;
$startRaw = (string) ($_GET['start'] ?? '');
$endRaw = (string) ($_GET['end'] ?? '');
$excludeId = isset($_GET['exclude_booking_id']) && res_is_oca($user) ? (int) $_GET['exclude_booking_id'] : null;

if ($resourceId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Valid resource_id is required.']);
    exit;
}

$range = res_validate_datetime_range($startRaw, $endRaw);
if (!$range['ok']) {
    http_response_code(400);
    echo json_encode($range);
    exit;
}

$result = res_get_availability_breakdown($conn, $resourceId, $range['start'], $range['end'], $excludeId);
if (!$result['ok']) {
    http_response_code(404);
    echo json_encode($result);
    exit;
}

$result['start'] = $range['start'];
$result['end'] = $range['end'];
echo json_encode($result);
