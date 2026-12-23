<?php
declare(strict_types=1);

require_once __DIR__ . '/panel_guard.php';

$user = pan_current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

header('Location: ' . (pan_is_oca($user) ? 'oca_panels.php' : 'club_panel.php'));
exit;
