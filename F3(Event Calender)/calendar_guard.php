<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Consistent server timezone used for "Today" and upcoming event checks.
// Change if your university uses a different timezone.
if (!ini_get('date.timezone')) {
    date_default_timezone_set('Asia/Dhaka');
}

function cal_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function cal_csrf_token(): string
{
    if (empty($_SESSION['f3_csrf_token'])) {
        $_SESSION['f3_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['f3_csrf_token'];
}

function cal_verify_csrf(?string $submitted): bool
{
    $stored = (string) ($_SESSION['f3_csrf_token'] ?? '');
    if ($stored === '' || $submitted === null || $submitted === '') {
        return false;
    }
    return hash_equals($stored, $submitted);
}

function cal_json(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload);
    exit;
}

function cal_current_user(): ?array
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

function cal_is_oca(array $user): bool
{
    return $user['role'] === 'OCA_STAFF' || $user['role'] === 'OCA';
}

function cal_is_club_member(array $user): bool
{
    return $user['role'] === 'CLUB_MEMBER' || $user['role'] === 'CLUB';
}

function cal_require_page_login(): array
{
    $user = cal_current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function cal_require_api_login(): array
{
    $user = cal_current_user();
    if ($user === null) {
        cal_json(401, ['ok' => false, 'error' => 'Authentication required. Please log in first.']);
    }
    return $user;
}

function cal_render_error_page(int $statusCode, string $heading, string $message, string $backHref = 'calendar.php', string $backLabel = 'Back to Event Calendar'): void
{
    http_response_code($statusCode);
    cal_render_header($heading, '');
    echo '<div class="card error-card">';
    echo '<h2>' . cal_e($heading) . '</h2>';
    echo '<p>' . cal_e($message) . '</p>';
    echo '<a class="btn btn-primary" href="' . cal_e($backHref) . '">' . cal_e($backLabel) . '</a>';
    echo '</div>';
    cal_render_footer();
    exit;
}

/**
 * Seeds ONLY demo login accounts if Person is empty (matches F2, F5, F7, F8).
 * Does NOT create duplicate event tables or fictional events.
 */
function cal_ensure_login_accounts_only(mysqli $db): void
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
        error_log('F3 login account bootstrap failed: ' . $e->getMessage());
    }
}

function cal_render_header(string $pageTitle, string $activeNav = 'calendar'): void
{
    $user = cal_current_user();
    $isOca = $user !== null && cal_is_oca($user);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo cal_e($pageTitle); ?> - Event Calendar</title>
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
          <a href="../index.php" class="brand"><span class="brand-dot" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/><path d="M9 12l2 2 4-4"/></svg></span><span>Event Calendar</span></a>
          <a href="../index.php" class="nav-home-link">&larr; Portal Home</a>
          <a href="calendar.php" class="<?php echo $activeNav === 'calendar' ? 'active' : ''; ?>">Event Calendar</a>
        </div>
        <div class="user-bar">
          <span class="user-pill">
            <?php echo cal_e($user['full_name']); ?>
            (<?php echo $isOca ? 'OCA Staff' : cal_e($user['club_name'] !== '' ? $user['club_name'] : 'Club #' . $user['club_id']); ?>)
          </span>
          <a href="../logout.php" class="btn-logout">Logout</a>
        </div>
      </div>
    </header>
  <?php endif; ?>
  <main class="container">
    <?php
}

function cal_render_footer(): void
{
    ?>
  </main>
</body>
</html>
    <?php
}
