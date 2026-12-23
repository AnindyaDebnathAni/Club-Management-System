<?php
declare(strict_types=1);

require_once __DIR__ . '/ui_auth.php';

$user = ui_current_user();
if ($user !== null) {
    header('Location: ' . ui_redirect_after_login($user));
    exit;
}

header('Location: login.php');
exit;
