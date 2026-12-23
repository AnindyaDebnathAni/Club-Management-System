<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const UI_PORTAL_HOME = '../index.php';
const UI_MAX_LOGIN_ATTEMPTS = 5;
const UI_LOCKOUT_SECONDS = 60;

function ui_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function ui_csrf_token(): string
{
    if (empty($_SESSION['ui_csrf_token'])) {
        $_SESSION['ui_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['ui_csrf_token'];
}

function ui_verify_csrf(?string $submitted): bool
{
    $stored = (string) ($_SESSION['ui_csrf_token'] ?? '');
    if ($stored === '' || $submitted === null || $submitted === '') {
        return false;
    }
    return hash_equals($stored, $submitted);
}

function ui_current_user(): ?array
{
    $uid = $_SESSION['user_id'] ?? $_SESSION['person_id'] ?? null;
    $role = strtoupper((string) ($_SESSION['role'] ?? ''));
    if (!$uid || $role === '') {
        return null;
    }
    return [
        'user_id' => (int) $uid,
        'role'    => $role,
        'club_id' => isset($_SESSION['club_id']) && $_SESSION['club_id'] !== null ? (int) $_SESSION['club_id'] : null,
    ];
}

function ui_no_cache_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
}

function ui_redirect_after_login(array $user): string
{
    // Both CLUB_MEMBER and OCA_STAFF enter the existing unified portal dashboard untouched.
    // The dashboard routes each role to its existing role-specific features.
    return UI_PORTAL_HOME;
}

function ui_establish_session(array $person): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']   = (int) $person['person_id'];
    $_SESSION['person_id'] = (int) $person['person_id'];
    $_SESSION['role']      = (string) $person['role'];
    $_SESSION['club_id']   = $person['club_id'] !== null ? (int) $person['club_id'] : null;
    $_SESSION['full_name'] = (string) $person['full_name'];
    $_SESSION['club_name'] = (string) ($person['club_name'] ?? 'OCA');
    unset($_SESSION['ui_login_attempts'], $_SESSION['ui_login_lock_until']);
}

function ui_check_rate_limit(): ?int
{
    $lockUntil = (int) ($_SESSION['ui_login_lock_until'] ?? 0);
    $now = time();
    if ($lockUntil > $now) {
        return $lockUntil - $now;
    }
    if ($lockUntil > 0 && $lockUntil <= $now) {
        unset($_SESSION['ui_login_attempts'], $_SESSION['ui_login_lock_until']);
    }
    return null;
}

function ui_record_failed_attempt(): void
{
    $count = (int) ($_SESSION['ui_login_attempts'] ?? 0) + 1;
    $_SESSION['ui_login_attempts'] = $count;
    if ($count >= UI_MAX_LOGIN_ATTEMPTS) {
        $_SESSION['ui_login_lock_until'] = time() + UI_LOCKOUT_SECONDS;
    }
}

function ui_find_person_by_email(mysqli $conn, string $email): ?array
{
    $sql = 'SELECT p.person_id, p.username, p.email, p.password_hash, p.full_name, p.role, p.club_id, c.club_name
            FROM Person p
            LEFT JOIN Club c ON c.club_id = p.club_id
            WHERE LOWER(p.email) = LOWER(?)
            LIMIT 1';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function ui_attempt_email_login(mysqli $conn, string $emailRaw, string $password): array
{
    $wait = ui_check_rate_limit();
    if ($wait !== null) {
        return ['ok' => false, 'error' => "Too many failed attempts. Please wait {$wait} seconds and try again."];
    }

    $email = trim($emailRaw);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if ($password === '') {
        return ['ok' => false, 'error' => 'Please enter your password.'];
    }

    $person = ui_find_person_by_email($conn, $email);
    // Use constant-time safe generic error (never reveals whether email exists)
    if (!$person || !password_verify($password, (string) $person['password_hash'])) {
        ui_record_failed_attempt();
        return ['ok' => false, 'error' => 'Invalid email address or password.'];
    }

    $role = strtoupper((string) $person['role']);
    if (!in_array($role, ['CLUB_MEMBER', 'OCA_STAFF'], true)) {
        return ['ok' => false, 'error' => 'Your account is not authorized to access this portal.'];
    }

    ui_establish_session($person);
    return ['ok' => true, 'redirect' => ui_redirect_after_login($person)];
}

/**
 * Loads Google OAuth configuration from UI/config/google_oauth.php or environment variables.
 */
function ui_google_config(): array
{
    $fileCfg = [];
    $cfgPath = __DIR__ . '/config/google_oauth.php';
    if (is_file($cfgPath)) {
        $loaded = require $cfgPath;
        if (is_array($loaded)) {
            $fileCfg = $loaded;
        }
    }

    $clientId     = trim((string) ($fileCfg['client_id'] ?? (getenv('GOOGLE_CLIENT_ID') ?: '')));
    $clientSecret = trim((string) ($fileCfg['client_secret'] ?? (getenv('GOOGLE_CLIENT_SECRET') ?: '')));
    $redirectUri  = trim((string) ($fileCfg['redirect_uri'] ?? (getenv('GOOGLE_REDIRECT_URI') ?: '')));

    $isPlaceholder = static function (string $val): bool {
        return $val === '' || str_contains($val, 'YOUR_GOOGLE_');
    };

    return [
        'client_id'     => $clientId,
        'client_secret' => $clientSecret,
        'redirect_uri'  => $redirectUri,
        'configured'    => !$isPlaceholder($clientId) && !$isPlaceholder($clientSecret) && !$isPlaceholder($redirectUri),
    ];
}

/**
 * Performs an HTTPS GET or POST request using cURL when available, or native PHP TLS streams.
 */
function ui_http_request(string $url, string $method = 'GET', ?array $postFields = null): array
{
    $method = strtoupper($method);
    $body = $postFields !== null ? http_build_query($postFields) : null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        }
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            error_log('Google OAuth cURL error: ' . $err);
            return ['ok' => false, 'status' => $status, 'body' => ''];
        }
        return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'body' => (string) $resp];
    }

    $opts = [
        'http' => [
            'method'        => $method,
            'timeout'       => 12,
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ];
    if ($method === 'POST') {
        $opts['http']['header'] = "Content-Type: application/x-www-form-urlencoded\r\n";
        $opts['http']['content'] = (string) $body;
    }

    $ctx = stream_context_create($opts);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp === false) {
        error_log('Google OAuth stream request failed for ' . $url);
        return ['ok' => false, 'status' => 0, 'body' => ''];
    }
    $status = 200;
    if (function_exists('http_get_last_response_headers')) {
        $respHeaders = http_get_last_response_headers() ?? [];
    } else {
        $respHeaders = $http_response_header ?? [];
    }
    if (isset($respHeaders[0]) && preg_match('#\s(\d{3})\s#', $respHeaders[0], $m)) {
        $status = (int) $m[1];
    }
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'body' => (string) $resp];
}

function ui_base64url_decode(string $input): string
{
    $rem = strlen($input) % 4;
    if ($rem > 0) {
        $input .= str_repeat('=', 4 - $rem);
    }
    $decoded = base64_decode(strtr($input, '-_', '+/'), true);
    return $decoded === false ? '' : $decoded;
}

/**
 * Pure Core-PHP ASN.1 DER helper to convert a Google RSA JWK (n, e) into a PEM public key.
 */
function ui_der_length(int $length): string
{
    if ($length < 128) {
        return chr($length);
    }
    $hex = dechex($length);
    if (strlen($hex) % 2 !== 0) {
        $hex = '0' . $hex;
    }
    $bytes = hex2bin($hex);
    return chr(0x80 | strlen($bytes)) . $bytes;
}

function ui_der_int(string $rawBytes): string
{
    $rawBytes = ltrim($rawBytes, "\x00");
    if ($rawBytes === '') {
        $rawBytes = "\x00";
    }
    if (ord($rawBytes[0]) >= 0x80) {
        $rawBytes = "\x00" . $rawBytes;
    }
    return "\x02" . ui_der_length(strlen($rawBytes)) . $rawBytes;
}

function ui_jwk_rsa_to_pem(array $jwk): ?string
{
    if (($jwk['kty'] ?? '') !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) {
        return null;
    }
    $mod = ui_base64url_decode((string) $jwk['n']);
    $exp = ui_base64url_decode((string) $jwk['e']);
    if ($mod === '' || $exp === '') {
        return null;
    }

    $rsaPub = ui_der_int($mod) . ui_der_int($exp);
    $rsaPubSeq = "\x30" . ui_der_length(strlen($rsaPub)) . $rsaPub;

    $bitString = "\x00" . $rsaPubSeq;
    $bitStringEnc = "\x03" . ui_der_length(strlen($bitString)) . $bitString;

    // AlgorithmIdentifier for rsaEncryption (1.2.840.113549.1.1.1) + NULL
    $algId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
    $spkiInner = $algId . $bitStringEnc;
    $spki = "\x30" . ui_der_length(strlen($spkiInner)) . $spkiInner;

    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/**
 * Cryptographically verifies a Google OpenID Connect ID token (RS256 signature + claims).
 */
function ui_verify_google_id_token(string $idToken, string $expectedClientId, string $expectedNonce): array
{
    if (!function_exists('openssl_verify')) {
        return ['ok' => false, 'error' => 'Server OpenSSL extension is required to verify Google sign-in tokens.'];
    }

    $parts = explode('.', $idToken);
    if (count($parts) !== 3) {
        return ['ok' => false, 'error' => 'Malformed Google ID token.'];
    }
    [$headB64, $bodyB64, $sigB64] = $parts;

    $header = json_decode(ui_base64url_decode($headB64), true);
    $claims = json_decode(ui_base64url_decode($bodyB64), true);
    $signature = ui_base64url_decode($sigB64);

    if (!is_array($header) || !is_array($claims) || $signature === '') {
        return ['ok' => false, 'error' => 'Could not decode Google ID token.'];
    }
    if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
        return ['ok' => false, 'error' => 'Unsupported Google token signing algorithm.'];
    }

    // Fetch Google's official JWKS keys
    $jwksResp = ui_http_request('https://www.googleapis.com/oauth2/v3/certs', 'GET');
    if (!$jwksResp['ok']) {
        return ['ok' => false, 'error' => 'Unable to reach Google certificate service to verify your sign-in.'];
    }
    $jwks = json_decode($jwksResp['body'], true);
    if (!is_array($jwks) || empty($jwks['keys']) || !is_array($jwks['keys'])) {
        return ['ok' => false, 'error' => 'Invalid Google certificate response.'];
    }

    $pem = null;
    foreach ($jwks['keys'] as $key) {
        if (($key['kid'] ?? '') === $header['kid']) {
            $pem = ui_jwk_rsa_to_pem($key);
            break;
        }
    }
    if ($pem === null) {
        return ['ok' => false, 'error' => 'Matching Google signing key not found.'];
    }

    $pubKey = openssl_pkey_get_public($pem);
    if ($pubKey === false) {
        return ['ok' => false, 'error' => 'Could not parse Google public key.'];
    }

    $sigOk = openssl_verify($headB64 . '.' . $bodyB64, $signature, $pubKey, OPENSSL_ALGO_SHA256);
    if ($sigOk !== 1) {
        return ['ok' => false, 'error' => 'Google ID token signature verification failed.'];
    }

    // Validate standard OIDC claims
    $now = time();
    $iss = (string) ($claims['iss'] ?? '');
    if (!in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
        return ['ok' => false, 'error' => 'Invalid Google token issuer.'];
    }
    if (($claims['aud'] ?? '') !== $expectedClientId) {
        return ['ok' => false, 'error' => 'Google token audience does not match this portal.'];
    }
    if (!isset($claims['exp']) || (int) $claims['exp'] <= $now) {
        return ['ok' => false, 'error' => 'Google sign-in token has expired. Please try again.'];
    }
    if (isset($claims['iat']) && (int) $claims['iat'] > $now + 60) {
        return ['ok' => false, 'error' => 'Google sign-in token issued-at time is invalid.'];
    }
    if ($expectedNonce === '' || !hash_equals($expectedNonce, (string) ($claims['nonce'] ?? ''))) {
        return ['ok' => false, 'error' => 'Google sign-in nonce verification failed.'];
    }
    if (($claims['email_verified'] ?? false) !== true) {
        return ['ok' => false, 'error' => 'Your Google account email address must be verified.'];
    }

    $email = trim((string) ($claims['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Verified Google email address is missing.'];
    }

    return [
        'ok'    => true,
        'email' => $email,
        'name'  => (string) ($claims['name'] ?? ''),
        'sub'   => (string) ($claims['sub'] ?? ''),
    ];
}
