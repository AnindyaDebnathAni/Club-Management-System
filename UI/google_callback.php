<?php
declare(strict_types=1);

require_once __DIR__ . '/ui_auth.php';

ui_no_cache_headers();

$cfg = ui_google_config();
if (!$cfg['configured']) {
    header('Location: login.php?error=google_not_configured');
    exit;
}

if (!empty($_GET['error'])) {
    unset($_SESSION['ui_google_state'], $_SESSION['ui_google_nonce']);
    header('Location: login.php?error=google_denied');
    exit;
}

$returnedState = (string) ($_GET['state'] ?? '');
$expectedState = (string) ($_SESSION['ui_google_state'] ?? '');
$expectedNonce = (string) ($_SESSION['ui_google_nonce'] ?? '');

// One-time state and nonce consumption
unset($_SESSION['ui_google_state'], $_SESSION['ui_google_nonce']);

if ($expectedState === '' || $returnedState === '' || !hash_equals($expectedState, $returnedState)) {
    header('Location: login.php?error=google_state');
    exit;
}

$code = trim((string) ($_GET['code'] ?? ''));
if ($code === '') {
    header('Location: login.php?error=google_token');
    exit;
}

// Exchange authorization code for tokens
$tokenResp = ui_http_request('https://oauth2.googleapis.com/token', 'POST', [
    'code'          => $code,
    'client_id'     => $cfg['client_id'],
    'client_secret' => $cfg['client_secret'],
    'redirect_uri'  => $cfg['redirect_uri'],
    'grant_type'    => 'authorization_code',
]);

if (!$tokenResp['ok']) {
    header('Location: login.php?error=google_token');
    exit;
}

$tokenData = json_decode($tokenResp['body'], true);
$idToken = is_array($tokenData) ? (string) ($tokenData['id_token'] ?? '') : '';
if ($idToken === '') {
    header('Location: login.php?error=google_token');
    exit;
}

// Cryptographically verify RS256 signature & OIDC claims
$verified = ui_verify_google_id_token($idToken, $cfg['client_id'], $expectedNonce);
if (!$verified['ok']) {
    $_SESSION['ui_oauth_error'] = $verified['error'];
    header('Location: login.php?error=google_custom');
    exit;
}

// Match strictly against existing authorized accounts in Person (never auto-create or escalate role)
try {
    require_once __DIR__ . '/../db_connect.php';
    $person = ui_find_person_by_email($conn, $verified['email']);
} catch (Throwable $e) {
    error_log('UI Google callback DB error: ' . $e->getMessage());
    $_SESSION['ui_oauth_error'] = 'Unable to connect to the database. Please ensure MySQL Server is running and try again.';
    header('Location: login.php?error=google_custom');
    exit;
}
if (!$person) {
    header('Location: login.php?error=google_unauthorized');
    exit;
}

$role = strtoupper((string) $person['role']);
if (!in_array($role, ['CLUB_MEMBER', 'OCA_STAFF'], true)) {
    header('Location: login.php?error=google_unauthorized');
    exit;
}

ui_establish_session($person);
header('Location: ' . ui_redirect_after_login($person));
exit;
