<?php
declare(strict_types=1);

require_once __DIR__ . '/resource_guard.php';

$user = res_current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

header('Location: ' . (res_is_oca($user) ? 'oca_resources.php' : 'available_resources.php'));
exit;
