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
    <style>
        body { font-family: Arial, sans-serif; background: #f2f4f8; margin: 0; padding: 30px 15px; }
        .card { max-width: 440px; margin: 30px auto; background: #fff; padding: 26px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        h2 { margin-top: 0; color: #243b64; text-align: center; }
        label { display: block; font-weight: bold; margin: 12px 0 6px; color: #333; }
        input { width: 100%; padding: 10px; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 5px; }
        button { width: 100%; margin-top: 18px; padding: 11px; background: #243b64; color: #fff; border: none; border-radius: 5px; font-size: 15px; cursor: pointer; }
        button:hover { background: #1a2c4b; }
        .err { background: #fee2e2; color: #991b1b; padding: 10px; border-radius: 5px; margin-bottom: 14px; }
        .demo { margin-top: 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; font-size: 13px; color: #334155; }
        .demo code { background: #e2e8f0; padding: 2px 5px; border-radius: 3px; }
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
