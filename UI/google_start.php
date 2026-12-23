<?php
declare(strict_types=1);

require_once __DIR__ . '/ui_auth.php';

ui_no_cache_headers();

$cfg = ui_google_config();
if (!$cfg['configured']) {
    header('Location: login.php?error=google_not_configured');
    exit;
}

$state = bin2hex(random_bytes(32));
$nonce = bin2hex(random_bytes(32));

$_SESSION['ui_google_state'] = $state;
$_SESSION['ui_google_nonce'] = $nonce;

$params = [
    'client_id'     => $cfg['client_id'],
    'redirect_uri'  => $cfg['redirect_uri'],
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $state,
    'nonce'         => $nonce,
    'prompt'        => 'select_account',
];

$authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
header('Location: ' . $authUrl);
exit;
