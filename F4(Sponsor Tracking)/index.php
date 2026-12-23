<?php
declare(strict_types=1);

require_once __DIR__ . '/sponsor_guard.php';

$user = sp_current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

header('Location: ' . (sp_is_oca($user) ? 'oca_sponsors.php' : 'sponsors.php'));
exit;
