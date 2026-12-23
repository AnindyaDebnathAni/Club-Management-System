<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/budget_guard.php';

budget_ensure_demo_data($conn);

$existingUser = budget_current_user();
if ($existingUser !== null) {
    $isOca = ($existingUser['role'] === 'OCA_STAFF' || $existingUser['role'] === 'OCA');
    header('Location: ' . ($isOca ? 'budget_review.php' : 'approved.php'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!budget_verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please refresh and try again.';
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

                    $isOca = ($person['role'] === 'OCA_STAFF' || $person['role'] === 'OCA');
                    header('Location: ' . ($isOca ? 'budget_review.php' : 'approved.php'));
                    exit;
                } else {
                    $error = 'Invalid username or password.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - Budget Requests</title>
  <style>
    body { font-family: system-ui, sans-serif; background: #f8fafc; margin: 0; padding: 30px 15px; }
    .card { max-width: 440px; margin: 30px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 24px; }
    h1 { margin-top: 0; font-size: 1.4rem; color: #0f172a; text-align: center; }
    label { display: block; font-weight: 600; margin: 12px 0 6px; }
    input { width: 100%; box-sizing: border-box; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 5px; }
    button { width: 100%; margin-top: 18px; padding: 10px; background: #0f172a; color: #fff; border: none; border-radius: 5px; font-size: 15px; cursor: pointer; }
    .error { background: #fef2f2; border: 1px solid #dc2626; color: #991b1b; padding: 10px; border-radius: 5px; margin-bottom: 14px; }
    .demo { margin-top: 18px; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 6px; padding: 12px; font-size: 13px; line-height: 1.6; }
    code { background: #e2e8f0; padding: 1px 5px; border-radius: 3px; }
  </style>
</head>
<body>
  <main class="card">
    <h1>Budget Requests Portal Login</h1>
    <?php if ($error !== ''): ?>
      <div class="error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(budget_csrf_token()); ?>">
      <label for="username">Username</label>
      <input type="text" id="username" name="username" required autocomplete="username">

      <label for="password">Password</label>
      <input type="password" id="password" name="password" required autocomplete="current-password">

      <button type="submit">Log In</button>
    </form>

    <div class="demo">
      <strong>Demo Accounts (auto-seeded):</strong><br>
      • Robotics Club Member: <code>robotics_member</code> / <code>club123</code><br>
      • Cultural Club Member: <code>cultural_member</code> / <code>club123</code><br>
      • OCA Staff: <code>oca_admin</code> / <code>oca123</code>
    </div>
  </main>
</body>
</html>
