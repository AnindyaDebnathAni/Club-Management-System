<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Seeds default demo accounts into `users` if the table exists and is empty.
 */
function ensure_f1_demo_users(mysqli $conn): void
{
    $tableCheck = $conn->query("SHOW TABLES LIKE 'users'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return;
    }

    $countRes = $conn->query("SELECT COUNT(*) AS cnt FROM users");
    if (!$countRes) {
        return;
    }
    $row = $countRes->fetch_assoc();
    if ((int)($row['cnt'] ?? 0) > 0) {
        return;
    }

    $demoUsers = [
        ['robotics_member', 'club123', 'Alex Rahman', 'Robotics Club', 'club_member'],
        ['cultural_member', 'club123', 'Sara Karim', 'Cultural Club', 'club_member'],
        ['oca_admin', 'oca123', 'OCA Officer', 'Office of Clubs & Associations', 'oca'],
    ];

    $stmt = $conn->prepare(
        "INSERT INTO users (username, password_hash, full_name, club_name, role) VALUES (?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        return;
    }

    foreach ($demoUsers as $u) {
        $hash = password_hash($u[1], PASSWORD_DEFAULT);
        $stmt->bind_param("sssss", $u[0], $hash, $u[2], $u[3], $u[4]);
        $stmt->execute();
    }
    $stmt->close();
}

function csrf_token(): string
{
    if (empty($_SESSION['f1_csrf_token'])) {
        $_SESSION['f1_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['f1_csrf_token'];
}

function verify_csrf_token(?string $submittedToken): bool
{
    $sessionToken = $_SESSION['f1_csrf_token'] ?? '';
    if ($sessionToken === '' || $submittedToken === null || $submittedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

function current_user(): ?array
{
    if (empty($_SESSION['f1_user_id']) || empty($_SESSION['f1_role'])) {
        return null;
    }
    return [
        'id'        => (int)$_SESSION['f1_user_id'],
        'username'  => (string)($_SESSION['f1_username'] ?? ''),
        'full_name' => (string)($_SESSION['f1_full_name'] ?? ''),
        'club_name' => (string)($_SESSION['f1_club_name'] ?? ''),
        'role'      => (string)$_SESSION['f1_role'],
    ];
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        header("Location: login.php");
        exit;
    }
    return $user;
}

function require_oca(): array
{
    $user = require_login();
    if ($user['role'] !== 'oca') {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Access Denied</title>';
        echo '<style>body{font-family:Arial,sans-serif;background:#f4f6f9;padding:40px;text-align:center;}';
        echo '.box{background:#fff;max-width:520px;margin:auto;padding:28px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,.08);}';
        echo 'a{display:inline-block;margin-top:16px;padding:10px 18px;background:#243b64;color:#fff;text-decoration:none;border-radius:5px;}</style></head><body>';
        echo '<div class="box"><h2>403 - Access Denied</h2>';
        echo '<p>Only authorised OCA staff can open the OCA Event Proposal Dashboard.</p>';
        echo '<a href="event_proposal.php">Back to Event Proposals</a></div></body></html>';
        exit;
    }
    return $user;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['f1_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['f1_flash'])) {
        return null;
    }
    $flash = $_SESSION['f1_flash'];
    unset($_SESSION['f1_flash']);
    return $flash;
}

function render_nav(string $active = ''): void
{
    $user = current_user();
    if ($user === null) {
        return;
    }
    $roleLabel = $user['role'] === 'oca' ? 'OCA Staff' : 'Club Member';
    ?>
    <nav style="background:#243b64;color:#fff;padding:12px 20px;margin-bottom:20px;border-radius:6px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;max-width:1100px;margin-left:auto;margin-right:auto;box-sizing:border-box;">
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
            <strong style="margin-right:8px;">Club Portal (F1)</strong>
            <a href="event_proposal.php" style="color:#fff;text-decoration:none;padding:6px 12px;border-radius:4px;<?php echo $active === 'proposal' ? 'background:rgba(255,255,255,0.22);font-weight:bold;' : ''; ?>">Event Proposals</a>
            <a href="event_calendar.php" style="color:#fff;text-decoration:none;padding:6px 12px;border-radius:4px;<?php echo $active === 'calendar' ? 'background:rgba(255,255,255,0.22);font-weight:bold;' : ''; ?>">Event Calendar</a>
            <?php if ($user['role'] === 'oca'): ?>
                <a href="oca_dashboard.php" style="color:#fff;text-decoration:none;padding:6px 12px;border-radius:4px;<?php echo $active === 'oca' ? 'background:rgba(255,255,255,0.22);font-weight:bold;' : ''; ?>">OCA Dashboard</a>
            <?php endif; ?>
        </div>
        <div style="font-size:14px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <span><?php echo htmlspecialchars($user['full_name']); ?> (<?php echo htmlspecialchars($user['club_name']); ?> — <?php echo htmlspecialchars($roleLabel); ?>)</span>
            <a href="logout.php" style="color:#243b64;background:#fff;padding:5px 11px;border-radius:4px;text-decoration:none;font-weight:bold;">Logout</a>
        </div>
    </nav>
    <?php
}
