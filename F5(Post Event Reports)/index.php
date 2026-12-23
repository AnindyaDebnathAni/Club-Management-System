<?php
declare(strict_types=1);

require_once __DIR__ . '/report_guard.php';

$user = report_current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

header('Location: ' . (report_is_oca($user) ? 'oca_reports.php' : 'eligible_events.php'));
exit;
