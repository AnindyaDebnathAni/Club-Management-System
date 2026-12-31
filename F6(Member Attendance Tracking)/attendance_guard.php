<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!ini_get('date.timezone')) {
    date_default_timezone_set('Asia/Dhaka');
}

function att_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function att_csrf_token(): string
{
    if (empty($_SESSION['f6_csrf_token'])) {
        $_SESSION['f6_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['f6_csrf_token'];
}

function att_verify_csrf(?string $submitted): bool
{
    $stored = (string) ($_SESSION['f6_csrf_token'] ?? '');
    if ($stored === '' || $submitted === null || $submitted === '') {
        return false;
    }
    return hash_equals($stored, $submitted);
}

function att_set_flash(string $type, string $message): void
{
    $_SESSION['f6_flash'] = ['type' => $type, 'message' => $message];
}

function att_get_flash(): ?array
{
    if (empty($_SESSION['f6_flash'])) {
        return null;
    }
    $flash = $_SESSION['f6_flash'];
    unset($_SESSION['f6_flash']);
    return $flash;
}

function att_current_user(): ?array
{
    $uid = $_SESSION['user_id'] ?? $_SESSION['person_id'] ?? null;
    $role = strtoupper((string) ($_SESSION['role'] ?? ''));

    if (!$uid || $role === '') {
        return null;
    }

    return [
        'user_id'   => (int) $uid,
        'role'      => $role,
        'club_id'   => isset($_SESSION['club_id']) && $_SESSION['club_id'] !== null ? (int) $_SESSION['club_id'] : null,
        'full_name' => (string) ($_SESSION['full_name'] ?? 'Portal User'),
        'club_name' => (string) ($_SESSION['club_name'] ?? ''),
    ];
}

function att_is_oca(array $user): bool
{
    return $user['role'] === 'OCA_STAFF' || $user['role'] === 'OCA';
}

function att_is_club_member(array $user): bool
{
    return $user['role'] === 'CLUB_MEMBER' || $user['role'] === 'CLUB';
}

function att_render_error_page(int $statusCode, string $heading, string $message, string $backHref = 'index.php', string $backLabel = 'Go Back'): void
{
    http_response_code($statusCode);
    att_render_header($heading, '');
    echo '<div class="card error-card">';
    echo '<h2>' . att_e($heading) . '</h2>';
    echo '<p>' . att_e($message) . '</p>';
    echo '<a class="btn btn-primary" href="' . att_e($backHref) . '">' . att_e($backLabel) . '</a>';
    echo '</div>';
    att_render_footer();
    exit;
}

function att_require_login(): array
{
    $user = att_current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function att_require_club_member(): array
{
    $user = att_require_login();
    if (!att_is_club_member($user)) {
        att_render_error_page(
            403,
            '403 - Access Denied',
            'Only authorised club members can record or update club event attendance.',
            'oca_attendance.php',
            'Go to OCA Attendance View'
        );
    }
    if ($user['club_id'] === null || $user['club_id'] <= 0) {
        att_render_error_page(
            403,
            '403 - No Club Assigned',
            'Your account is not linked to any university club.',
            '../logout.php',
            'Switch Account'
        );
    }
    return $user;
}

function att_require_oca(): array
{
    $user = att_require_login();
    if (!att_is_oca($user)) {
        att_render_error_page(
            403,
            '403 - OCA Authorisation Required',
            'Only authorised OCA staff can view attendance summaries across all university clubs.',
            'events.php',
            'Back to My Club Events'
        );
    }
    return $user;
}

/**
 * Seeds ONLY demo login accounts if Person is empty (matches F2, F3, F4, F5, F7, F8).
 * Does NOT insert fictional attendance records.
 */
function att_ensure_login_accounts_only(mysqli $db): void
{
    $chkClub = $db->query("SHOW TABLES LIKE 'Club'");
    $chkPerson = $db->query("SHOW TABLES LIKE 'Person'");
    if (!$chkClub || $chkClub->num_rows === 0 || !$chkPerson || $chkPerson->num_rows === 0) {
        return;
    }
    $cnt = (int) ($db->query('SELECT COUNT(*) AS cnt FROM Person')->fetch_assoc()['cnt'] ?? 0);
    if ($cnt > 0) {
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
        error_log('F6 login account bootstrap failed: ' . $e->getMessage());
    }
}

function att_render_header(string $pageTitle, string $activeNav = ''): void
{
    $user = att_current_user();
    $isOca = $user !== null && att_is_oca($user);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo att_e($pageTitle); ?> - Member Attendance Tracking</title>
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
          <a href="../index.php" class="brand"><span class="brand-dot" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/><path d="M9 12l2 2 4-4"/></svg></span><span>Attendance</span></a>
          <a href="../index.php" class="nav-home-link">&larr; Portal Home</a>
          <?php if (!$isOca): ?>
            <a href="events.php" class="<?php echo $activeNav === 'events' ? 'active' : ''; ?>">Completed Events</a>
            <a href="active_members.php" class="<?php echo $activeNav === 'active' ? 'active' : ''; ?>">Most Active &amp; Counts</a>
          <?php else: ?>
            <a href="oca_attendance.php" class="<?php echo $activeNav === 'oca' ? 'active' : ''; ?>">Club Attendance Oversight</a>
          <?php endif; ?>
        </div>
        <div class="user-bar">
          <span class="user-pill">
            <?php echo att_e($user['full_name']); ?>
            (<?php echo $isOca ? 'OCA Staff' : att_e($user['club_name'] !== '' ? $user['club_name'] : 'Club #' . $user['club_id']); ?>)
          </span>
          <a href="../logout.php" class="btn-logout">Logout</a>
        </div>
      </div>
    </header>
  <?php endif; ?>
  <main class="container">
    <?php
    $flash = att_get_flash();
    if ($flash !== null):
        $cls = $flash['type'] === 'success' ? 'alert-success' : ($flash['type'] === 'warning' ? 'alert-warning' : 'alert-error');
        ?>
      <div class="alert <?php echo $cls; ?>" role="status"><?php echo att_e($flash['message']); ?></div>
    <?php endif;
}

function att_render_footer(): void
{
    ?>
  </main>
</body>
</html>
    <?php
}
