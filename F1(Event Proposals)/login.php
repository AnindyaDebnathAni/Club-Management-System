<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/auth.php';

ensure_f1_demo_users($conn);

if (current_user() !== null) {
    $u = current_user();
    header("Location: " . ($u['role'] === 'oca' ? 'oca_dashboard.php' : 'event_proposal.php'));
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = "Security check failed. Please refresh and try again.";
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = "Please enter both username and password.";
        } else {
            $stmt = $conn->prepare("SELECT id, username, password_hash, full_name, club_name, role FROM users WHERE username = ? LIMIT 1");
            if (!$stmt) {
                $error = "Database table 'users' is not ready. Please import setup_f1.sql first.";
            } else {
                $stmt->bind_param("s", $username);
                $stmt->execute();
                $res = $stmt->get_result();
                $userRow = $res ? $res->fetch_assoc() : null;
                $stmt->close();

                if ($userRow && password_verify($password, $userRow['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['f1_user_id'] = (int)$userRow['id'];
                    $_SESSION['f1_username'] = $userRow['username'];
                    $_SESSION['f1_full_name'] = $userRow['full_name'];
                    $_SESSION['f1_club_name'] = $userRow['club_name'];
                    $_SESSION['f1_role'] = $userRow['role'];

                    header("Location: " . ($userRow['role'] === 'oca' ? 'oca_dashboard.php' : 'event_proposal.php'));
                    exit;
                } else {
                    $error = "Invalid username or password.";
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
    <title>Login - Event Proposals</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
    <style>
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; }
        .card { width: 100%; max-width: 440px; margin: 0 auto; }
        .card h2 { text-align: center; margin-bottom: 16px; }
        .card form button { width: 100%; margin-top: 14px; padding: 10px; background: #4f46e5; color: #fff; border: none; border-radius: 8px; font-size: 0.92rem; font-weight: 600; cursor: pointer; font-family: inherit; }
        .card form button:hover { background: #4338ca; }
        .err { background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239; padding: 10px 12px; border-radius: 8px; margin-bottom: 14px; font-size: 0.88rem; }
        .demo { margin-top: 18px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; font-size: 0.84rem; color: #334155; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Club Portal Login</h2>
        <?php if ($error !== ''): ?>
            <div class="err"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token()); ?>">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required autocomplete="username">

            <label for="password">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">

            <button type="submit">Log In</button>
        </form>

        <div class="demo">
            <strong>Demo Accounts (auto-created):</strong><br>
            • Club Member 1: <code>robotics_member</code> / <code>club123</code><br>
            • Club Member 2: <code>cultural_member</code> / <code>club123</code><br>
            • OCA Staff: <code>oca_admin</code> / <code>oca123</code>
        </div>
    </div>
</body>
</html>
