<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/portal_auth.php';

portal_ensure_demo_accounts($conn);

if (portal_current_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!portal_verify_csrf($_POST['csrf_token'] ?? null)) {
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

                    header('Location: index.php');
                    exit;
                } else {
                    $error = 'Invalid username or password.';
                }
            }
        }
    }
}

portal_render_header('Unified Portal Login');
?>
<div class="auth-bg" aria-hidden="true">
  <div class="auth-mesh"></div>
  <div class="auth-grid"></div>
</div>

<div class="auth-wrap">
  <div class="auth-glass-card">
    <div class="auth-brand">
      <div class="auth-brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/>
          <path d="M9 12l2 2 4-4"/>
        </svg>
      </div>
      <h1>Club Management Portal</h1>
      <p class="auth-subtitle">Single sign-on for events, budgets, calendar, sponsors, attendance, resources, expenses, reports &amp; panels.</p>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error" role="alert"><?php echo portal_e($error); ?></div>
    <?php endif; ?>

    <form method="POST" id="portalLoginForm">
      <input type="hidden" name="csrf_token" value="<?php echo portal_e(portal_csrf_token()); ?>">
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" placeholder="e.g. robotics_member" required autocomplete="username">
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn btn-primary btn-full">Sign In to Portal &rarr;</button>
    </form>

    <div class="auth-demo-panel">
      <div class="auth-demo-title">Demo Accounts &middot; Click to fill</div>
      <div class="demo-chip-list">
        <button type="button" class="demo-chip-btn" data-user="robotics_member" data-pass="club123">
          <span><strong>Robotics Club</strong> Member</span>
          <code>robotics_member</code>
        </button>
        <button type="button" class="demo-chip-btn" data-user="cultural_member" data-pass="club123">
          <span><strong>Cultural Club</strong> Member</span>
          <code>cultural_member</code>
        </button>
        <button type="button" class="demo-chip-btn" data-user="oca_admin" data-pass="oca123">
          <span><strong>OCA Staff</strong> Admin</span>
          <code>oca_admin</code>
        </button>
      </div>
    </div>

    <div class="auth-alt-link">
      Prefer email or Google sign-in? <a href="UI/login.php">Use modern SSO login &rarr;</a>
    </div>
  </div>
</div>

<script>
  document.querySelectorAll('.demo-chip-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var u = document.getElementById('username');
      var p = document.getElementById('password');
      if (u && p) {
        u.value = btn.getAttribute('data-user') || '';
        p.value = btn.getAttribute('data-pass') || '';
        u.focus();
      }
    });
  });
</script>
<?php
portal_render_footer();
