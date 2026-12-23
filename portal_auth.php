<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function portal_e(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function portal_csrf_token(): string
{
    if (empty($_SESSION['portal_csrf_token'])) {
        $_SESSION['portal_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['portal_csrf_token'];
}

function portal_verify_csrf(?string $submitted): bool
{
    $stored = (string) ($_SESSION['portal_csrf_token'] ?? '');
    if ($stored === '' || $submitted === null || $submitted === '') {
        return false;
    }
    return hash_equals($stored, $submitted);
}

function portal_set_flash(string $type, string $message): void
{
    $_SESSION['portal_flash'] = ['type' => $type, 'message' => $message];
}

function portal_get_flash(): ?array
{
    if (empty($_SESSION['portal_flash'])) {
        return null;
    }
    $flash = $_SESSION['portal_flash'];
    unset($_SESSION['portal_flash']);
    return $flash;
}

function portal_current_user(): ?array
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

function portal_is_oca(array $user): bool
{
    return $user['role'] === 'OCA_STAFF' || $user['role'] === 'OCA';
}

function portal_require_login(string $loginUrl = 'login.php'): array
{
    $user = portal_current_user();
    if ($user === null) {
        header('Location: ' . $loginUrl);
        exit;
    }
    return $user;
}

function portal_require_oca(string $loginUrl = 'login.php', string $homeUrl = 'index.php'): array
{
    $user = portal_require_login($loginUrl);
    if (!portal_is_oca($user)) {
        http_response_code(403);
        portal_render_header('Access Denied', '', $homeUrl === 'index.php' ? '' : '../');
        echo '<div class="card" style="max-width:520px;margin:40px auto;text-align:center;">';
        echo '<h2>403 - OCA Authorisation Required</h2>';
        echo '<p>Only authorised OCA staff can access this page.</p>';
        echo '<a class="btn btn-primary" href="' . portal_e($homeUrl) . '">Back to Portal Home</a>';
        echo '</div>';
        portal_render_footer();
        exit;
    }
    return $user;
}

/**
 * Seeds ONLY demo login accounts (Club & Person) if Person is empty.
 * Does NOT insert fictional inventory, bookings, or expenses.
 */
function portal_ensure_demo_accounts(mysqli $db): void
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
        error_log('Portal demo account seed failed: ' . $e->getMessage());
    }
}

function portal_render_header(string $title, string $active = '', string $base = ''): void
{
    $user = portal_current_user();
    $isOca = $user !== null && portal_is_oca($user);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo portal_e($title); ?> - University Club Management Portal</title>
  <link rel="stylesheet" href="<?php echo portal_e($base); ?>assets/portal.css">
</head>
<body>
  <?php if ($user !== null): ?>
    <header class="topbar">
      <div class="topbar-inner">
        <div class="nav-links">
          <a class="brand" href="<?php echo portal_e($base); ?>index.php">Club Portal</a>
          <a href="<?php echo portal_e($base); ?>index.php" class="<?php echo $active === 'home' ? 'active' : ''; ?>">Dashboard</a>
          <a href="<?php echo portal_e($base); ?>portal/event_proposals.php" class="<?php echo $active === 'events' ? 'active' : ''; ?>">Events</a>
          <a href="<?php echo portal_e($base); ?>F3(Event%20Calender)/calendar.php">Calendar</a>
          <?php if ($isOca): ?>
            <a href="<?php echo portal_e($base); ?>portal/event_oca.php" class="<?php echo $active === 'event_oca' ? 'active' : ''; ?>">Approve Events</a>
            <a href="<?php echo portal_e($base); ?>F2(Budget%20Requests)/budget_review.php">Budgets</a>
            <a href="<?php echo portal_e($base); ?>F4(Sponsor%20Tracking)/oca_sponsors.php">Sponsors</a>
            <a href="<?php echo portal_e($base); ?>F5(Post%20Event%20Reports)/oca_reports.php">Reports</a>
            <a href="<?php echo portal_e($base); ?>F6(Member%20Attendance%20Tracking)/oca_attendance.php">Attendance</a>
            <a href="<?php echo portal_e($base); ?>F7(Equipment%20%26%20Resource%20Booking)/oca_bookings.php">Resources</a>
            <a href="<?php echo portal_e($base); ?>F8(Expense%20%26%20Receipt%20Tracking)/oca_expenses.php">Expenses</a>
            <a href="<?php echo portal_e($base); ?>F9(Executive%20Panel%20%26%20Role%20History)/oca_panels.php">Panels</a>
          <?php else: ?>
            <a href="<?php echo portal_e($base); ?>F2(Budget%20Requests)/approved.php">Budgets</a>
            <a href="<?php echo portal_e($base); ?>F4(Sponsor%20Tracking)/sponsors.php">Sponsors</a>
            <a href="<?php echo portal_e($base); ?>F5(Post%20Event%20Reports)/eligible_events.php">Reports</a>
            <a href="<?php echo portal_e($base); ?>F6(Member%20Attendance%20Tracking)/events.php">Attendance</a>
            <a href="<?php echo portal_e($base); ?>F7(Equipment%20%26%20Resource%20Booking)/available_resources.php">Resources</a>
            <a href="<?php echo portal_e($base); ?>F8(Expense%20%26%20Receipt%20Tracking)/budget_overview.php">Expenses</a>
            <a href="<?php echo portal_e($base); ?>F9(Executive%20Panel%20%26%20Role%20History)/club_panel.php">Panels</a>
          <?php endif; ?>
        </div>
        <div class="user-bar">
          <span class="user-pill">
            <?php echo portal_e($user['full_name']); ?>
            (<?php echo $isOca ? 'OCA Staff' : portal_e($user['club_name']); ?>)
          </span>
          <a class="btn-logout" href="<?php echo portal_e($base); ?>logout.php">Logout</a>
        </div>
      </div>
    </header>
  <?php endif; ?>
  <main class="container">
    <?php
    $flash = portal_get_flash();
    if ($flash !== null):
        $cls = $flash['type'] === 'success' ? 'alert-success' : ($flash['type'] === 'warning' ? 'alert-warning' : 'alert-error');
        ?>
      <div class="alert <?php echo $cls; ?>" role="status"><?php echo portal_e($flash['message']); ?></div>
    <?php endif;
}

function portal_render_footer(): void
{
    ?>
  </main>
</body>
</html>
    <?php
}
