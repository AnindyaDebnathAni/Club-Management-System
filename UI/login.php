<?php
declare(strict_types=1);

require_once __DIR__ . '/ui_auth.php';

ui_no_cache_headers();

// Already logged in -> enter existing portal dashboard unchanged
$existingUser = ui_current_user();
if ($existingUser !== null) {
    header('Location: ' . ui_redirect_after_login($existingUser));
    exit;
}

$isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
    || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

$serverError = '';
$submittedEmail = '';
$startAtPassword = false;

// Query-string error notices from Google OAuth callback / configuration checks
$errCode = (string) ($_GET['error'] ?? '');
$errorMessages = [
    'google_not_configured' => 'Google sign-in is not yet configured. Add your OAuth credentials in UI/config/google_oauth.php (see UI/GOOGLE_OAUTH_SETUP.md).',
    'google_denied'         => 'Google sign-in was cancelled or denied.',
    'google_state'          => 'Security state check failed during Google sign-in. Please try again.',
    'google_token'          => 'Could not verify your Google sign-in token. Please try again.',
    'google_unauthorized'   => 'This Google account is not authorized to access the Club Management Portal. Please contact OCA or sign in with an authorized email.',
];
if ($errCode !== '' && isset($errorMessages[$errCode])) {
    $serverError = $errorMessages[$errCode];
} elseif ($errCode === 'google_custom' && !empty($_SESSION['ui_oauth_error'])) {
    $serverError = (string) $_SESSION['ui_oauth_error'];
    unset($_SESSION['ui_oauth_error']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedEmail = trim((string) ($_POST['email'] ?? ''));
    $submittedPassword = (string) ($_POST['password'] ?? '');
    $csrf = $_POST['csrf_token'] ?? null;

    if (!ui_verify_csrf($csrf)) {
        $result = ['ok' => false, 'error' => 'Security check failed. Please refresh the page and try again.'];
    } else {
        try {
            require_once __DIR__ . '/../db_connect.php';
            $result = ui_attempt_email_login($conn, $submittedEmail, $submittedPassword);
        } catch (Throwable $e) {
            error_log('UI login DB error: ' . $e->getMessage());
            $result = ['ok' => false, 'error' => 'Unable to connect to the database. Please ensure MySQL Server is running and try again.'];
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($result['ok'] ? 200 : 401);
        echo json_encode($result);
        exit;
    }

    if ($result['ok']) {
        header('Location: ' . $result['redirect']);
        exit;
    }
    $serverError = (string) $result['error'];
    $startAtPassword = filter_var($submittedEmail, FILTER_VALIDATE_EMAIL) !== false;
}

$googleCfg = ui_google_config();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In &middot; University Club Management Portal</title>
  <link rel="stylesheet" href="assets/login.css">
</head>
<body>
  <!-- Animated gradient mesh background -->
  <div class="bg-stage" aria-hidden="true">
    <div class="bg-gradient"></div>
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="bg-noise"></div>
  </div>

  <main class="auth-shell">
    <div class="auth-card fade-in">
      <!-- Portal branding (replaces placeholder demo brand) -->
      <div class="brand-header">
        <div class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/>
            <path d="M9 12l2 2 4-4"/>
          </svg>
        </div>
        <h1 class="brand-title">Club Management Portal</h1>
        <p class="brand-subtitle">Sign in to manage events, budgets, resources &amp; reports</p>
      </div>

      <!-- Multi-step authentication container -->
      <div class="steps-viewport" data-step="<?php echo $startAtPassword ? 'password' : 'landing'; ?>">
        <!-- STEP 1: Landing (Google + OR + Email) -->
        <section class="auth-step step-landing <?php echo $startAtPassword ? 'is-hidden' : 'is-active'; ?>" aria-label="Choose sign-in method">
          <a href="google_start.php" id="googleSignInBtn" class="glass-btn glass-btn-google" data-configured="<?php echo $googleCfg['configured'] ? '1' : '0'; ?>">
            <svg class="google-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">
              <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
              <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/>
              <path fill="#FBBC05" d="M5.27 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.98-3.09z"/>
              <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
            </svg>
            <span>Continue with Google</span>
          </a>

          <div class="divider" role="separator" aria-label="or">
            <span>OR</span>
          </div>

          <form id="emailStepForm" novalidate>
            <label class="sr-only" for="emailInput">Email address</label>
            <div class="glass-input-pill">
              <input type="email" id="emailInput" name="email_preview" placeholder="Continue with email"
                     autocomplete="email" inputmode="email" required
                     value="<?php echo ui_e($submittedEmail); ?>">
              <button type="submit" class="pill-arrow-btn" aria-label="Continue with email">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M5 12h14"/>
                  <path d="m12 5 7 7-7 7"/>
                </svg>
              </button>
            </div>
            <p id="emailInlineError" class="inline-hint" role="alert" style="display:none;"></p>
          </form>
        </section>

        <!-- STEP 2: Password entry -->
        <section class="auth-step step-password <?php echo $startAtPassword ? 'is-active' : 'is-hidden'; ?>" aria-label="Enter password">
          <div class="selected-email-row">
            <div class="selected-email-chip">
              <span class="chip-label">Signing in as</span>
              <span id="chosenEmailText" class="chip-value"><?php echo ui_e($submittedEmail); ?></span>
            </div>
            <button type="button" id="changeEmailBtn" class="text-link-btn">Change</button>
          </div>

          <form id="passwordLoginForm" method="POST" action="login.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo ui_e(ui_csrf_token()); ?>">
            <input type="hidden" id="hiddenEmailInput" name="email" value="<?php echo ui_e($submittedEmail); ?>">

            <label class="sr-only" for="passwordInput">Password</label>
            <div class="glass-input-pill">
              <input type="password" id="passwordInput" name="password" placeholder="Enter your password"
                     autocomplete="current-password" required>
              <button type="button" id="togglePasswordBtn" class="icon-toggle-btn" aria-label="Show password" aria-pressed="false">
                <svg class="eye-open" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
                  <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg class="eye-closed" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;" aria-hidden="true">
                  <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                  <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                  <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                  <line x1="2" x2="22" y1="2" y2="22"/>
                </svg>
              </button>
            </div>

            <button type="submit" id="submitLoginBtn" class="glass-btn glass-btn-primary">
              <span>Sign In</span>
              <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M5 12h14"/>
                <path d="m12 5 7 7-7 7"/>
              </svg>
            </button>
          </form>
        </section>
      </div>

      <p class="auth-footnote">Authorized university club members &amp; OCA staff only.</p>
    </div>
  </main>

  <!-- Glass Loading Modal -->
  <div id="loadingModal" class="modal-overlay" role="status" aria-live="polite" aria-hidden="true" style="display:none;">
    <div class="modal-glass">
      <div class="spinner" aria-hidden="true"></div>
      <p id="loadingModalText" class="modal-msg">Verifying your credentials...</p>
    </div>
  </div>

  <!-- Glass Error Modal -->
  <div id="errorModal" class="modal-overlay" role="alertdialog" aria-modal="true" aria-labelledby="errorModalTitle"
       data-initial-error="<?php echo ui_e($serverError); ?>"
       style="<?php echo $serverError !== '' ? 'display:flex;' : 'display:none;'; ?>">
    <div class="modal-glass">
      <div class="modal-error-icon" aria-hidden="true">!</div>
      <h2 id="errorModalTitle" class="modal-title">Sign-In Notice</h2>
      <p id="errorModalText" class="modal-msg"><?php echo ui_e($serverError); ?></p>
      <button type="button" id="errorModalClose" class="glass-btn glass-btn-primary">Try Again</button>
    </div>
  </div>

  <script src="assets/login.js"></script>
</body>
</html>
