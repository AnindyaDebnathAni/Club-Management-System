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
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
  <style>
    body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; }
    .card { width: 100%; max-width: 440px; margin: 0 auto; }
    .card h1 { text-align: center; font-size: 1.38rem; margin-bottom: 16px; }
    .card form button { width: 100%; margin-top: 14px; padding: 10px; background: #4f46e5; color: #fff; border: none; border-radius: 8px; font-size: 0.92rem; font-weight: 600; cursor: pointer; font-family: inherit; }
    .card form button:hover { background: #4338ca; }
    .error { background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239; padding: 10px 12px; border-radius: 8px; margin-bottom: 14px; font-size: 0.88rem; }
    .demo { margin-top: 18px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; font-size: 0.84rem; color: #334155; line-height: 1.6; }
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
