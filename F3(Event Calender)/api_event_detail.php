<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/calendar_guard.php';
require_once __DIR__ . '/calendar_lib.php';

$user = cal_require_api_login();

$eventIdRaw = $_GET['event_id'] ?? '';
$eventId = filter_var($eventIdRaw, FILTER_VALIDATE_INT);
if ($eventId === false || $eventId <= 0) {
    cal_json(400, ['ok' => false, 'error' => 'Invalid event_id parameter.']);
}

$result = cal_fetch_event_detail($conn, $user, (int) $eventId);
if (!$result['ok']) {
    cal_json((int) ($result['code'] ?? 400), ['ok' => false, 'error' => $result['error']]);
}

$result['viewer_is_oca'] = cal_is_oca($user);
cal_json(200, $result);
