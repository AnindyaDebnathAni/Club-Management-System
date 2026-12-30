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

function portal_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach ($parts as $p) {
        if ($p !== '') {
            $initials .= strtoupper($p[0]);
            if (strlen($initials) >= 2) {
                break;
            }
        }
    }
    return $initials !== '' ? $initials : 'U';
}

function portal_render_header(string $title, string $active = '', string $base = ''): void
{
    $user = portal_current_user();
    $isOca = $user !== null && portal_is_oca($user);
    $bodyClass = $user === null ? ' class="login-page"' : '';
    $initials = $user !== null ? portal_initials($user['full_name']) : 'U';
    $roleLabel = $isOca ? 'OCA Staff' : ($user !== null ? (string) ($user['club_name'] ?: 'Club Member') : '');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo portal_e($title); ?> - University Club Management Portal</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo portal_e($base); ?>assets/portal.css">
</head>
<body<?php echo $bodyClass; ?>>
  <?php if ($user !== null): ?>
    <div class="app-shell">
      <div class="sidebar-overlay" id="sidebarOverlay"></div>
      <aside class="sidebar" id="appSidebar" aria-label="Primary navigation">
        <a class="sidebar-brand" href="<?php echo portal_e($base); ?>index.php">
          <span class="brand-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/>
              <path d="M9 12l2 2 4-4"/>
            </svg>
          </span>
          <span class="brand-text">
            <span class="brand-name">Club Portal</span>
            <span class="brand-tag">CSE370 Workspace</span>
          </span>
        </a>

        <nav class="sidebar-nav">
          <div class="nav-section">
            <div class="nav-section-label">Overview</div>
            <a href="<?php echo portal_e($base); ?>index.php" class="sidebar-link <?php echo $active === 'home' ? 'active' : ''; ?>">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
              <span>Dashboard</span>
            </a>
            <a href="<?php echo portal_e($base); ?>F3(Event%20Calender)/calendar.php" class="sidebar-link">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <span>Event Calendar</span>
              <span class="nav-code">F3</span>
            </a>
          </div>

          <div class="nav-section">
            <div class="nav-section-label">Events &amp; Finance</div>
            <a href="<?php echo portal_e($base); ?>portal/event_proposals.php" class="sidebar-link <?php echo $active === 'events' ? 'active' : ''; ?>">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
              <span>Event Proposals</span>
              <span class="nav-code">F1</span>
            </a>
            <?php if ($isOca): ?>
              <a href="<?php echo portal_e($base); ?>portal/event_oca.php" class="sidebar-link <?php echo $active === 'event_oca' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                <span>Approve Events</span>
                <span class="nav-code">OCA</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F2(Budget%20Requests)/budget_review.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg>
                <span>Budget Review</span>
                <span class="nav-code">F2</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F4(Sponsor%20Tracking)/oca_sponsors.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Sponsors</span>
                <span class="nav-code">F4</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F8(Expense%20%26%20Receipt%20Tracking)/oca_expenses.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M14 8H8"/><path d="M16 12H8"/><path d="M13 16H8"/></svg>
                <span>Expenses</span>
                <span class="nav-code">F8</span>
              </a>
            <?php else: ?>
              <a href="<?php echo portal_e($base); ?>F2(Budget%20Requests)/approved.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg>
                <span>Budget Requests</span>
                <span class="nav-code">F2</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F4(Sponsor%20Tracking)/sponsors.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Sponsors</span>
                <span class="nav-code">F4</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F8(Expense%20%26%20Receipt%20Tracking)/budget_overview.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M14 8H8"/><path d="M16 12H8"/><path d="M13 16H8"/></svg>
                <span>Expenses</span>
                <span class="nav-code">F8</span>
              </a>
            <?php endif; ?>
          </div>

          <div class="nav-section">
            <div class="nav-section-label">Operations</div>
            <?php if ($isOca): ?>
              <a href="<?php echo portal_e($base); ?>F5(Post%20Event%20Reports)/oca_reports.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span>Post-Event Reports</span>
                <span class="nav-code">F5</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F6(Member%20Attendance%20Tracking)/oca_attendance.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/></svg>
                <span>Attendance</span>
                <span class="nav-code">F6</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F7(Equipment%20%26%20Resource%20Booking)/oca_bookings.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                <span>Resources</span>
                <span class="nav-code">F7</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F9(Executive%20Panel%20%26%20Role%20History)/oca_panels.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>Executive Panels</span>
                <span class="nav-code">F9</span>
              </a>
            <?php else: ?>
              <a href="<?php echo portal_e($base); ?>F5(Post%20Event%20Reports)/eligible_events.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span>Post-Event Reports</span>
                <span class="nav-code">F5</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F6(Member%20Attendance%20Tracking)/events.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/></svg>
                <span>Attendance</span>
                <span class="nav-code">F6</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F7(Equipment%20%26%20Resource%20Booking)/available_resources.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                <span>Resources</span>
                <span class="nav-code">F7</span>
              </a>
              <a href="<?php echo portal_e($base); ?>F9(Executive%20Panel%20%26%20Role%20History)/club_panel.php" class="sidebar-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>Executive Panels</span>
                <span class="nav-code">F9</span>
              </a>
            <?php endif; ?>
          </div>
        </nav>

        <div class="sidebar-footer">
          <div class="sidebar-user">
            <span class="avatar" aria-hidden="true"><?php echo portal_e($initials); ?></span>
            <div class="sidebar-user-meta">
              <div class="sidebar-user-name"><?php echo portal_e($user['full_name']); ?></div>
              <div class="sidebar-user-role"><?php echo portal_e($roleLabel); ?></div>
            </div>
          </div>
          <a class="sidebar-logout" href="<?php echo portal_e($base); ?>logout.php">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            <span>Sign Out</span>
          </a>
        </div>
      </aside>

      <div class="app-main">
        <header class="app-topbar">
          <div class="app-topbar-left">
            <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Open navigation menu" aria-expanded="false">
              <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <div class="topbar-title-group">
              <span class="topbar-crumb">Club Portal</span>
              <span class="topbar-sep">/</span>
              <span class="topbar-title"><?php echo portal_e($title); ?></span>
            </div>
          </div>
          <div class="app-topbar-right">
            <span class="role-chip <?php echo $isOca ? 'role-chip-oca' : ''; ?>">
              <span class="role-dot" aria-hidden="true"></span>
              <?php echo portal_e($roleLabel); ?>
            </span>
          </div>
        </header>

        <main class="container">
          <?php
          $flash = portal_get_flash();
          if ($flash !== null):
              $cls = $flash['type'] === 'success' ? 'alert-success' : ($flash['type'] === 'warning' ? 'alert-warning' : 'alert-error');
              ?>
            <div class="alert <?php echo $cls; ?>" role="status"><?php echo portal_e($flash['message']); ?></div>
          <?php endif; ?>
  <?php else: ?>
    <main>
  <?php endif;
}

function portal_render_footer(): void
{
    $user = portal_current_user();
    if ($user !== null): ?>
        </main>
      </div>
    </div>
    <script>
      (function () {
        var btn = document.getElementById('sidebarToggle');
        var sb = document.getElementById('appSidebar');
        var ov = document.getElementById('sidebarOverlay');
        if (!btn || !sb || !ov) return;
        function setOpen(open) {
          sb.classList.toggle('open', open);
          ov.classList.toggle('open', open);
          btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        btn.addEventListener('click', function () { setOpen(!sb.classList.contains('open')); });
        ov.addEventListener('click', function () { setOpen(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
      })();
    </script>
    <?php else: ?>
    </main>
    <?php endif; ?>
</body>
</html>
    <?php
}
