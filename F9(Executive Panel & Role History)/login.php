<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/panel_guard.php';

pan_ensure_login_accounts_only($conn);

$existing = pan_current_user();
if ($existing !== null) {
    header('Location: ' . (pan_is_oca($existing) ? 'oca_panels.php' : 'club_panel.php'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pan_verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security token verification failed. Please refresh and try again.';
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
                $person = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($person && password_verify($password, (string) $person['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $person['person_id'];
                    $_SESSION['person_id'] = (int) $person['person_id'];
                    $_SESSION['role'] = (string) $person['role'];
                    $_SESSION['club_id'] = $person['club_id'] !== null ? (int) $person['club_id'] : null;
                    $_SESSION['full_name'] = (string) $person['full_name'];
                    $_SESSION['club_name'] = (string) ($person['club_name'] ?? 'OCA');

                    header('Location: ' . ($person['role'] === 'OCA_STAFF' ? 'oca_panels.php' : 'club_panel.php'));
                    exit;
                } else {
                    $error = 'Invalid username or password.';
                }
            }
        }
    }
}

pan_render_header('Login', '');
?>
<div class="card login-card">
  <h1>Executive Panel &amp; Role History</h1>
  <p class="muted">Log in as OCA staff to verify and manage official club panels, or as a club member to view your club's current and past leadership.</p>

  <?php if ($error !== ''): ?>
    <div class="alert alert-error" role="alert"><?php echo pan_e($error); ?></div>
  <?php endif; ?>

  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo pan_e(pan_csrf_token()); ?>">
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
    <strong>Demo Accounts (created only if <code>Person</code> is empty):</strong><br>
    &bull; Robotics Club: <code>robotics_member</code> / <code>club123</code><br>
    &bull; Cultural Club: <code>cultural_member</code> / <code>club123</code><br>
    &bull; OCA Staff: <code>oca_admin</code> / <code>oca123</code>
  </div>
</div>
<?php
pan_render_footer();
