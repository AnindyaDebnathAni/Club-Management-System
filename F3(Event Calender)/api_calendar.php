<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/calendar_guard.php';
require_once __DIR__ . '/calendar_lib.php';

$user = cal_require_api_login();

$validated = cal_validate_month_year($_GET['month'] ?? null, $_GET['year'] ?? null);
if (!$validated['ok']) {
    cal_json(400, ['ok' => false, 'error' => $validated['error']]);
}

$data = cal_fetch_month_events($conn, $user, $validated['month'], $validated['year']);
if (!$data['ok']) {
    cal_json(500, ['ok' => false, 'error' => $data['error']]);
}

$data['viewer_is_oca'] = cal_is_oca($user);
cal_json(200, $data);
