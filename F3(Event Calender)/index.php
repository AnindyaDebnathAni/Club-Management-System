<?php
declare(strict_types=1);

require_once __DIR__ . '/calendar_guard.php';

if (cal_current_user() === null) {
    header('Location: login.php');
    exit;
}

header('Location: calendar.php');
exit;
