<?php
declare(strict_types=1);

require_once __DIR__ . '/attendance_guard.php';

$user = att_current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

header('Location: ' . (att_is_oca($user) ? 'oca_attendance.php' : 'events.php'));
exit;
