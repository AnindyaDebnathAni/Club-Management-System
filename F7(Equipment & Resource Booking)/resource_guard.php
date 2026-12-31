<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function res_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function res_csrf_token(): string
{
    if (empty($_SESSION['f7_csrf_token'])) {
        $_SESSION['f7_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['f7_csrf_token'];
}

function res_verify_csrf(?string $submittedToken): bool
{
    $sessionToken = (string) ($_SESSION['f7_csrf_token'] ?? '');
    if ($sessionToken === '' || $submittedToken === null || $submittedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

/**
 * Generates a one-time nonce to prevent duplicate booking submissions on double-click.
 */
function res_issue_form_nonce(string $formKey): string
{
    $nonce = bin2hex(random_bytes(16));
    if (!isset($_SESSION['f7_nonces']) || !is_array($_SESSION['f7_nonces'])) {
        $_SESSION['f7_nonces'] = [];
    }
    $_SESSION['f7_nonces'][$formKey] = $nonce;
    return $nonce;
}

function res_consume_form_nonce(string $formKey, ?string $submittedNonce): bool
{
    $stored = (string) ($_SESSION['f7_nonces'][$formKey] ?? '');
    unset($_SESSION['f7_nonces'][$formKey]);
    if ($stored === '' || $submittedNonce === null || $submittedNonce === '') {
        return false;
    }
    return hash_equals($stored, $submittedNonce);
}

function res_set_flash(string $type, string $message): void
{
    $_SESSION['f7_flash'] = ['type' => $type, 'message' => $message];
}

function res_get_flash(): ?array
{
    if (empty($_SESSION['f7_flash'])) {
        return null;
    }
    $flash = $_SESSION['f7_flash'];
    unset($_SESSION['f7_flash']);
    return $flash;
}

function res_current_user(): ?array
{
    $userId = $_SESSION['user_id'] ?? $_SESSION['person_id'] ?? null;
    $role = strtoupper((string) ($_SESSION['role'] ?? ''));

    if (!$userId || $role === '') {
        return null;
    }

    return [
        'user_id'   => (int) $userId,
        'role'      => $role,
        'club_id'   => isset($_SESSION['club_id']) && $_SESSION['club_id'] !== null ? (int) $_SESSION['club_id'] : null,
        'full_name' => (string) ($_SESSION['full_name'] ?? 'Portal User'),
        'club_name' => (string) ($_SESSION['club_name'] ?? ''),
    ];
}

function res_is_oca(array $user): bool
{
    return $user['role'] === 'OCA_STAFF' || $user['role'] === 'OCA';
}

function res_is_club_member(array $user): bool
{
    return $user['role'] === 'CLUB_MEMBER' || $user['role'] === 'CLUB';
}

function res_status_badge(string $status): string
{
    $symbols = [
        'Pending'   => '[Pending]',
        'Approved'  => '[Approved]',
        'Rejected'  => '[Rejected]',
        'Cancelled' => '[Cancelled]',
        'Active'    => '[Active]',
        'Inactive'  => '[Inactive]',
    ];
    $safe = res_e($status);
    $label = res_e($symbols[$status] ?? $status);
    return '<span class="badge badge-' . $safe . '">' . $label . '</span>';
}

function res_render_error_page(int $statusCode, string $heading, string $message, string $backHref = 'index.php', string $backLabel = 'Go Back'): void
{
    http_response_code($statusCode);
    res_render_header($heading);
    echo '<div class="card error-card">';
    echo '<h2>' . res_e($heading) . '</h2>';
    echo '<p>' . res_e($message) . '</p>';
    echo '<a class="btn btn-primary" href="' . res_e($backHref) . '">' . res_e($backLabel) . '</a>';
    echo '</div>';
    res_render_footer();
    exit;
}

function res_require_login(): array
{
    $user = res_current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function res_require_club_member(): array
{
    $user = res_require_login();
    if (!res_is_club_member($user)) {
        res_render_error_page(
            403,
            '403 - Access Denied',
            'Only authorised club members can submit club resource booking requests.',
            'oca_bookings.php',
            'Go to OCA Booking Requests'
        );
    }
    if ($user['club_id'] === null || $user['club_id'] <= 0) {
        res_render_error_page(
            403,
            '403 - No Club Assigned',
            'Your account is not linked to any university club.',
            '../logout.php',
            'Switch Account'
        );
    }
    return $user;
}

function res_require_oca(): array
{
    $user = res_require_login();
    if (!res_is_oca($user)) {
        res_render_error_page(
            403,
            '403 - OCA Authorisation Required',
            'Only authorised OCA staff can manage shared resource inventory and approve or reject bookings.',
            'available_resources.php',
            'Back to Available Resources'
        );
    }
    return $user;
}

/**
 * Ensures demo login accounts exist ONLY if Person is empty (matching F2/F5).
 * Does NOT insert any fictional Resource inventory or Event_Resource bookings.
 */
function res_ensure_login_accounts_only(mysqli $db): void
{
    $chkClub = $db->query("SHOW TABLES LIKE 'Club'");
    $chkPerson = $db->query("SHOW TABLES LIKE 'Person'");
    if (!$chkClub || $chkClub->num_rows === 0 || !$chkPerson || $chkPerson->num_rows === 0) {
        return;
    }

    $personCnt = (int) ($db->query('SELECT COUNT(*) AS cnt FROM Person')->fetch_assoc()['cnt'] ?? 0);
    if ($personCnt > 0) {
        return;
    }

    $db->begin_transaction();
    try {
        $db->query("INSERT IGNORE INTO Club (club_id, club_name, description) VALUES
            (1, 'Robotics Club', 'Engineering, robotics workshops, and tech competitions.'),
            (2, 'Cultural Club', 'Music, drama, and university cultural festivals.')");

        $ins = $db->prepare('INSERT IGNORE INTO Person (username, password_hash, full_name, email, role, club_id) VALUES (?, ?, ?, ?, ?, ?)');
        $accounts = [
            ['robotics_member', 'club123', 'Alex Rahman', 'alex@club.edu', 'CLUB_MEMBER', 1],
            ['cultural_member', 'club123', 'Sara Karim', 'sara@club.edu', 'CLUB_MEMBER', 2],
            ['oca_admin', 'oca123', 'OCA Officer', 'oca@university.edu', 'OCA_STAFF', null],
        ];
        foreach ($accounts as $a) {
            $hash = password_hash($a[1], PASSWORD_DEFAULT);
            $ins->bind_param('sssssi', $a[0], $hash, $a[2], $a[3], $a[4], $a[5]);
            $ins->execute();
        }
        $ins->close();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        error_log('F7 account bootstrap failed: ' . $e->getMessage());
    }
}

function res_format_datetime(?string $dt): string
{
    if ($dt === null || $dt === '') {
        return '-';
    }
    $ts = strtotime($dt);
    return $ts ? date('Y-m-d h:i A', $ts) : $dt;
}

function res_to_datetime_local(?string $dt): string
{
    if ($dt === null || $dt === '') {
        return '';
    }
    $ts = strtotime($dt);
    return $ts ? date('Y-m-d\TH:i', $ts) : '';
}

function res_render_header(string $pageTitle, string $activeNav = ''): void
{
    $user = res_current_user();
    $isOca = $user !== null && res_is_oca($user);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo res_e($pageTitle); ?> - Equipment &amp; Resource Booking</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
</head>
<body>
  <?php if ($user !== null): ?>
    <header class="topbar">
      <div class="topbar-inner">
        <div class="nav-links">
          <a href="../index.php" class="brand"><span class="brand-dot" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/><path d="M9 12l2 2 4-4"/></svg></span><span>Resource Booking</span></a>
          <a href="../index.php" class="nav-home-link">&larr; Portal Home</a>
          <?php if (!$isOca): ?>
            <a href="available_resources.php" class="<?php echo $activeNav === 'resources' ? 'active' : ''; ?>">Available Resources</a>
            <a href="request_resource.php" class="<?php echo $activeNav === 'request' ? 'active' : ''; ?>">Request Resource</a>
            <a href="my_requests.php" class="<?php echo $activeNav === 'my_requests' ? 'active' : ''; ?>">My Requests</a>
          <?php else: ?>
            <a href="oca_resources.php" class="<?php echo $activeNav === 'oca_resources' ? 'active' : ''; ?>">Resource Inventory</a>
            <a href="oca_bookings.php" class="<?php echo $activeNav === 'oca_bookings' ? 'active' : ''; ?>">Booking Requests &amp; History</a>
          <?php endif; ?>
        </div>
        <div class="user-bar">
          <span class="user-pill">
            <?php echo res_e($user['full_name']); ?>
            (<?php echo $isOca ? 'OCA Staff' : res_e($user['club_name'] !== '' ? $user['club_name'] : 'Club #' . $user['club_id']); ?>)
          </span>
          <a href="../logout.php" class="btn-logout">Logout</a>
        </div>
      </div>
    </header>
  <?php endif; ?>
  <main class="container">
    <?php
    $flash = res_get_flash();
    if ($flash !== null):
        $cls = $flash['type'] === 'success' ? 'alert-success' : ($flash['type'] === 'warning' ? 'alert-warning' : 'alert-error');
        ?>
      <div class="alert <?php echo $cls; ?>" role="status">
        <?php echo res_e($flash['message']); ?>
      </div>
    <?php endif;
}

function res_render_footer(): void
{
    ?>
  </main>
</body>
</html>
    <?php
}
