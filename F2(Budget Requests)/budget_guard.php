<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function budget_json_response(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function budget_csrf_token(): string
{
    if (empty($_SESSION['budget_csrf_token'])) {
        $_SESSION['budget_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['budget_csrf_token'];
}

function budget_verify_csrf(?string $token = null): bool
{
    $sessionToken = (string) ($_SESSION['budget_csrf_token'] ?? '');
    $candidate = $token ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
    if ($sessionToken === '' || !is_string($candidate) || $candidate === '') {
        return false;
    }
    return hash_equals($sessionToken, $candidate);
}

function budget_current_user(): ?array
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
        'full_name' => (string) ($_SESSION['full_name'] ?? 'User'),
        'club_name' => (string) ($_SESSION['club_name'] ?? ''),
    ];
}

function budget_require_login(): array
{
    $user = budget_current_user();
    if ($user === null) {
        budget_json_response(401, ['ok' => false, 'error' => 'Authentication required. Please log in first.']);
    }
    return $user;
}

function budget_require_page_login(): array
{
    $user = budget_current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function budget_require_oca(array $user): void
{
    if ($user['role'] !== 'OCA_STAFF' && $user['role'] !== 'OCA') {
        budget_json_response(403, ['ok' => false, 'error' => 'OCA authorisation required.']);
    }
}

function budget_require_page_oca(): array
{
    $user = budget_require_page_login();
    if ($user['role'] !== 'OCA_STAFF' && $user['role'] !== 'OCA') {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Access Denied</title>';
        echo '<style>body{font-family:system-ui,sans-serif;background:#f8fafc;padding:40px;text-align:center;}';
        echo '.box{background:#fff;max-width:520px;margin:auto;padding:28px;border:1px solid #cbd5e1;border-radius:8px;}';
        echo 'a{display:inline-block;margin-top:14px;padding:8px 16px;background:#0f172a;color:#fff;text-decoration:none;border-radius:5px;}</style></head><body>';
        echo '<div class="box"><h2>403 - Access Denied</h2>';
        echo '<p>Only authorised OCA staff can access the OCA Budget Review page.</p>';
        echo '<a href="approved.php">Back to Club Budget Pages</a></div></body></html>';
        exit;
    }
    return $user;
}

function budget_is_club_member(array $user): bool
{
    return $user['role'] === 'CLUB_MEMBER' || $user['role'] === 'CLUB';
}

function budget_assert_club_owns_event(mysqli $db, array $user, int $eventId): array
{
    $sql = 'SELECT event_id, club_id, title, status FROM Event WHERE event_id = ? LIMIT 1';
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        budget_json_response(500, ['ok' => false, 'error' => 'Database query preparation failed.']);
    }

    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $result = $stmt->get_result();
    $event = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$event) {
        budget_json_response(404, ['ok' => false, 'error' => 'Event not found.']);
    }

    if (budget_is_club_member($user)) {
        if ($user['club_id'] === null || (int) $event['club_id'] !== $user['club_id']) {
            budget_json_response(403, ['ok' => false, 'error' => 'You can only access your own club events.']);
        }
    } elseif ($user['role'] !== 'OCA_STAFF' && $user['role'] !== 'OCA') {
        budget_json_response(403, ['ok' => false, 'error' => 'Forbidden.']);
    }

    return $event;
}

function budget_assert_event_approved(array $event): void
{
    $status = strtolower(trim((string) ($event['status'] ?? '')));
    if ($status !== 'approved') {
        budget_json_response(409, ['ok' => false, 'error' => 'Budget requests are only allowed for approved events.']);
    }
}

function budget_ensure_demo_data(mysqli $db): void
{
    $chkClub = $db->query("SHOW TABLES LIKE 'Club'");
    $chkPerson = $db->query("SHOW TABLES LIKE 'Person'");
    $chkEvent = $db->query("SHOW TABLES LIKE 'Event'");
    if (!$chkClub || $chkClub->num_rows === 0 || !$chkPerson || $chkPerson->num_rows === 0 || !$chkEvent || $chkEvent->num_rows === 0) {
        return;
    }

    $cntRes = $db->query('SELECT COUNT(*) AS cnt FROM Person');
    $cntRow = $cntRes ? $cntRes->fetch_assoc() : null;
    if ((int) ($cntRow['cnt'] ?? 0) > 0) {
        return;
    }

    $db->begin_transaction();
    try {
        $db->query("INSERT IGNORE INTO Club (club_id, club_name, description) VALUES
            (1, 'Robotics Club', 'Engineering, robotics workshops, and tech competitions.'),
            (2, 'Cultural Club', 'Music, drama, and university cultural festivals.')");

        $insPerson = $db->prepare('INSERT IGNORE INTO Person (username, password_hash, full_name, email, role, club_id) VALUES (?, ?, ?, ?, ?, ?)');
        $users = [
            ['robotics_member', 'club123', 'Alex Rahman', 'alex@club.edu', 'CLUB_MEMBER', 1],
            ['cultural_member', 'club123', 'Sara Karim', 'sara@club.edu', 'CLUB_MEMBER', 2],
            ['oca_admin', 'oca123', 'OCA Officer', 'oca@university.edu', 'OCA_STAFF', null],
        ];
        foreach ($users as $u) {
            $hash = password_hash($u[1], PASSWORD_DEFAULT);
            $insPerson->bind_param('sssssi', $u[0], $hash, $u[2], $u[3], $u[4], $u[5]);
            $insPerson->execute();
        }
        $insPerson->close();

        $evCount = $db->query('SELECT COUNT(*) AS cnt FROM Event')->fetch_assoc();
        if ((int) ($evCount['cnt'] ?? 0) === 0) {
            $db->query("INSERT INTO Event (club_id, title, description, event_date, start_time, end_time, venue, status) VALUES
                (1, 'RoboFest 2026', 'Annual inter-university robotics competition.', DATE_ADD(CURDATE(), INTERVAL 14 DAY), '10:00:00', '17:00:00', 'Main Auditorium', 'Approved'),
                (1, 'Arduino Starter Workshop', 'Hands-on microcontroller workshop for beginners.', DATE_ADD(CURDATE(), INTERVAL 21 DAY), '14:00:00', '17:00:00', 'Lab 302', 'Approved'),
                (1, 'Pending Drone Demo', 'Pending approval showcase.', DATE_ADD(CURDATE(), INTERVAL 28 DAY), '11:00:00', '13:00:00', 'Open Field', 'Pending'),
                (2, 'Spring Cultural Night', 'Music and drama showcase.', DATE_ADD(CURDATE(), INTERVAL 18 DAY), '18:00:00', '21:00:00', 'Main Auditorium', 'Approved')");
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
    }
}

function budget_render_nav(string $active = ''): void
{
    $user = budget_current_user();
    if ($user === null) {
        return;
    }
    $isOca = ($user['role'] === 'OCA_STAFF' || $user['role'] === 'OCA');
    $roleLabel = $isOca ? 'OCA Staff' : ($user['club_name'] !== '' ? $user['club_name'] : 'Club #' . (int) $user['club_id']);
    ?>
    <nav style="background:#0f172a;color:#fff;padding:12px 18px;border-radius:6px;margin:16px auto;max-width:1100px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;font-family:system-ui,sans-serif;box-sizing:border-box;">
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
        <strong style="margin-right:8px;">Budget Requests (F2)</strong>
        <?php if (!$isOca): ?>
          <a href="approved.php" style="color:#fff;text-decoration:none;padding:6px 10px;border-radius:4px;<?php echo $active === 'approved' ? 'background:rgba(255,255,255,0.2);font-weight:700;' : ''; ?>">Approved Events</a>
          <a href="club_request.php" style="color:#fff;text-decoration:none;padding:6px 10px;border-radius:4px;<?php echo $active === 'club_request' ? 'background:rgba(255,255,255,0.2);font-weight:700;' : ''; ?>">My Club Requests</a>
        <?php else: ?>
          <a href="budget_review.php" style="color:#fff;text-decoration:none;padding:6px 10px;border-radius:4px;<?php echo $active === 'review' ? 'background:rgba(255,255,255,0.2);font-weight:700;' : ''; ?>">OCA Budget Review</a>
        <?php endif; ?>
      </div>
      <div style="display:flex;align-items:center;gap:12px;font-size:14px;flex-wrap:wrap;">
        <span><?php echo htmlspecialchars($user['full_name']); ?> (<?php echo htmlspecialchars($roleLabel); ?>)</span>
        <a href="logout.php" style="background:#fff;color:#0f172a;padding:5px 10px;border-radius:4px;text-decoration:none;font-weight:600;">Logout</a>
      </div>
    </nav>
    <?php
}
