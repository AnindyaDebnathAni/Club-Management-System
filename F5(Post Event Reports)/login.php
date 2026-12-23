<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/report_guard.php';

report_ensure_demo_data($conn);

$existingUser = report_current_user();
if ($existingUser !== null) {
    header('Location: ' . (report_is_oca($existingUser) ? 'oca_reports.php' : 'eligible_events.php'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!report_verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security token check failed. Please refresh and try again.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';
        } else {
            $sql = 'SELECT p.person_id, p.username, p.password_hash, p.full_name, p.role, p.club_id, c.club_name
                    FROM Person p
                    LEFT JOIN Club c ON c.club_id = p.club_id
                    WHERE p.username = ?
                    LIMIT 1';
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                $error = 'Database tables are not ready yet. Please import database/schema.sql first.';
            } else {
                $stmt->bind_param('s', $username);
                $stmt->execute();
                $res = $stmt->get_result();
                $person = $res ? $res->fetch_assoc() : null;
                $stmt->close();

                if ($person && password_verify($password, (string) $person['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $person['person_id'];
                    $_SESSION['person_id'] = (int) $person['person_id'];
                    $_SESSION['role'] = (string) $person['role'];
                    $_SESSION['club_id'] = $person['club_id'] !== null ? (int) $person['club_id'] : null;
                    $_SESSION['full_name'] = (string) $person['full_name'];
                    $_SESSION['club_name'] = (string) ($person['club_name'] ?? 'OCA');

                    $dest = ($person['role'] === 'OCA_STAFF') ? 'oca_reports.php' : 'eligible_events.php';
                    header('Location: ' . $dest);
                    exit;
                } else {
                    $error = 'Invalid username or password.';
                }
            }
        }
    }
}

report_render_header('Login');
?>
<div class="card login-card">
  <h1>Post-Event Reports Login</h1>
  <p class="muted">Sign in as a club member to submit reports, or as OCA staff to review reports.</p>

  <?php if ($error !== ''): ?>
    <div class="alert alert-error"><?php echo report_e($error); ?></div>
  <?php endif; ?>

  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo report_e(report_csrf_token()); ?>">

    <div class="form-group">
      <label for="username">Username</label>
      <input type="text" id="username" name="username" required autocomplete="username">
    </div>

    <div class="form-group">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" required autocomplete="current-password">
    </div>

    <button type="submit" class="btn btn-primary btn-full">Log In</button>
  </form>

  <div class="demo-box">
    <strong>Demo Accounts (auto-created if empty):</strong><br>
    &bull; Robotics Club Member: <code>robotics_member</code> / <code>club123</code><br>
    &bull; Cultural Club Member: <code>cultural_member</code> / <code>club123</code><br>
    &bull; OCA Staff Reviewer: <code>oca_admin</code> / <code>oca123</code>
  </div>
</div>
<?php
report_render_footer();
