<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Configurable settings (adjust in one place when deploying to production)
const EXP_CURRENCY_SYMBOL = 'Tk.';
const EXP_RECEIPT_DIR = __DIR__ . '/receipts';
const EXP_MAX_RECEIPT_BYTES = 5242880; // 5 MB

function exp_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function exp_money(float|int|string|null $amount): string
{
    if ($amount === null || $amount === '') {
        return EXP_CURRENCY_SYMBOL . ' 0.00';
    }
    $val = (float) $amount;
    if ($val < 0) {
        return '-' . EXP_CURRENCY_SYMBOL . ' ' . number_format(abs($val), 2);
    }
    return EXP_CURRENCY_SYMBOL . ' ' . number_format($val, 2);
}

function exp_csrf_token(): string
{
    if (empty($_SESSION['f8_csrf_token'])) {
        $_SESSION['f8_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['f8_csrf_token'];
}

function exp_verify_csrf(?string $submittedToken): bool
{
    $sessionToken = (string) ($_SESSION['f8_csrf_token'] ?? '');
    if ($sessionToken === '' || $submittedToken === null || $submittedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

function exp_issue_nonce(string $formKey): string
{
    $nonce = bin2hex(random_bytes(16));
    if (!isset($_SESSION['f8_nonces']) || !is_array($_SESSION['f8_nonces'])) {
        $_SESSION['f8_nonces'] = [];
    }
    $_SESSION['f8_nonces'][$formKey] = $nonce;
    return $nonce;
}

function exp_consume_nonce(string $formKey, ?string $submitted): bool
{
    $stored = (string) ($_SESSION['f8_nonces'][$formKey] ?? '');
    unset($_SESSION['f8_nonces'][$formKey]);
    if ($stored === '' || $submitted === null || $submitted === '') {
        return false;
    }
    return hash_equals($stored, $submitted);
}

function exp_set_flash(string $type, string $message): void
{
    $_SESSION['f8_flash'] = ['type' => $type, 'message' => $message];
}

function exp_get_flash(): ?array
{
    if (empty($_SESSION['f8_flash'])) {
        return null;
    }
    $flash = $_SESSION['f8_flash'];
    unset($_SESSION['f8_flash']);
    return $flash;
}

function exp_current_user(): ?array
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
        'full_name' => (string) ($_SESSION['full_name'] ?? 'Portal User'),
        'club_name' => (string) ($_SESSION['club_name'] ?? ''),
    ];
}

function exp_is_oca(array $user): bool
{
    return $user['role'] === 'OCA_STAFF' || $user['role'] === 'OCA';
}

function exp_is_club_member(array $user): bool
{
    return $user['role'] === 'CLUB_MEMBER' || $user['role'] === 'CLUB';
}

function exp_financial_badge(string $status): string
{
    $map = [
        'No expenses recorded' => ['cls' => 'badge-none',  'label' => '[No expenses recorded]'],
        'Within budget'        => ['cls' => 'badge-ok',    'label' => '[Within budget]'],
        'Fully utilized'       => ['cls' => 'badge-full',  'label' => '[Fully utilized]'],
        'Overspent'            => ['cls' => 'badge-over',  'label' => '[OVERSPENT]'],
    ];
    $info = $map[$status] ?? ['cls' => 'badge-none', 'label' => '[' . $status . ']'];
    return '<span class="badge ' . $info['cls'] . '">' . exp_e($info['label']) . '</span>';
}

function exp_render_error_page(int $statusCode, string $heading, string $message, string $backHref = 'index.php', string $backLabel = 'Go Back'): void
{
    http_response_code($statusCode);
    exp_render_header($heading);
    echo '<div class="card error-card">';
    echo '<h2>' . exp_e($heading) . '</h2>';
    echo '<p>' . exp_e($message) . '</p>';
    echo '<a class="btn btn-primary" href="' . exp_e($backHref) . '">' . exp_e($backLabel) . '</a>';
    echo '</div>';
    exp_render_footer();
    exit;
}

function exp_require_login(): array
{
    $user = exp_current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function exp_require_club_member(): array
{
    $user = exp_require_login();
    if (!exp_is_club_member($user)) {
        exp_render_error_page(
            403,
            '403 - Access Denied',
            'Only authorised club members can record or edit club expenses.',
            'oca_expenses.php',
            'Go to OCA Expense Monitoring'
        );
    }
    if ($user['club_id'] === null || $user['club_id'] <= 0) {
        exp_render_error_page(
            403,
            '403 - No Club Assigned',
            'Your account is not linked to any university club.',
            '../logout.php',
            'Switch Account'
        );
    }
    return $user;
}

function exp_require_oca(): array
{
    $user = exp_require_login();
    if (!exp_is_oca($user)) {
        exp_render_error_page(
            403,
            '403 - OCA Authorisation Required',
            'Only authorised OCA staff can monitor expenses across all university clubs.',
            'budget_overview.php',
            'Back to My Budget Overview'
        );
    }
    return $user;
}

/**
 * Validates one receipt upload (JPEG/JPG, PNG, or PDF only; max 5 MB).
 * Checks PHP upload error code, strict extension allowlist, finfo real MIME type,
 * and file magic header / image integrity.
 */
function exp_validate_receipt_upload(array $file): array
{
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'empty' => true];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => 'Receipt file exceeds the server upload limit.',
            UPLOAD_ERR_FORM_SIZE  => 'Receipt file exceeds the form size limit.',
            UPLOAD_ERR_PARTIAL    => 'Receipt was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary upload folder is missing.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write receipt file to disk.',
            UPLOAD_ERR_EXTENSION  => 'Upload blocked by a PHP extension.',
        ];
        return ['ok' => false, 'error' => $messages[$errCode] ?? 'Receipt upload failed.'];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'error' => 'Invalid receipt upload source.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'Uploaded receipt file is empty.'];
    }
    if ($size > EXP_MAX_RECEIPT_BYTES) {
        return ['ok' => false, 'error' => 'Receipt exceeds the maximum allowed size of 5 MB.'];
    }

    $rawName = basename((string) ($file['name'] ?? 'receipt'));
    $ext = strtolower((string) pathinfo($rawName, PATHINFO_EXTENSION));
    $allowedExtMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'pdf'  => 'application/pdf',
    ];
    if (!isset($allowedExtMap[$ext])) {
        return ['ok' => false, 'error' => 'Invalid receipt extension. Only JPG, JPEG, PNG, and PDF files are allowed.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo ? (string) finfo_file($finfo, $tmpName) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    if ($detectedMime !== $allowedExtMap[$ext]) {
        return [
            'ok'    => false,
            'error' => 'Receipt content does not match its file extension (detected: ' . ($detectedMime !== '' ? $detectedMime : 'unknown') . '). Only genuine JPG, PNG, and PDF files are allowed.',
        ];
    }

    if (str_starts_with($detectedMime, 'image/')) {
        if (@getimagesize($tmpName) === false) {
            return ['ok' => false, 'error' => 'Uploaded image receipt is corrupted or invalid.'];
        }
    } elseif ($detectedMime === 'application/pdf') {
        $fh = @fopen($tmpName, 'rb');
        $header = $fh ? fread($fh, 5) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($header !== '%PDF-') {
            return ['ok' => false, 'error' => 'Uploaded file is not a valid PDF document.'];
        }
    }

    $safeExt = ($ext === 'jpeg') ? 'jpg' : $ext;
    $cleanOriginal = preg_replace('/[^\w.\- ()]/', '_', $rawName);
    if ($cleanOriginal === null || $cleanOriginal === '') {
        $cleanOriginal = 'receipt.' . $safeExt;
    }
    $cleanOriginal = mb_substr($cleanOriginal, 0, 200);

    return [
        'ok'            => true,
        'empty'         => false,
        'original_name' => $cleanOriginal,
        'mime_type'     => $detectedMime,
        'safe_ext'      => $safeExt,
        'size'          => $size,
        'tmp_name'      => $tmpName,
    ];
}

function exp_format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

function exp_ensure_login_accounts_only(mysqli $db): void
{
    $chkClub = $db->query("SHOW TABLES LIKE 'Club'");
    $chkPerson = $db->query("SHOW TABLES LIKE 'Person'");
    if (!$chkClub || $chkClub->num_rows === 0 || !$chkPerson || $chkPerson->num_rows === 0) {
        return;
    }

    $cnt = (int) ($db->query('SELECT COUNT(*) AS cnt FROM Person')->fetch_assoc()['cnt'] ?? 0);
    if ($cnt > 0) {
        return;
    }

    $db->begin_transaction();
    try {
        $db->query("INSERT IGNORE INTO Club (club_id, club_name, description) VALUES
            (1, 'Robotics Club', 'Engineering, robotics workshops, and tech competitions.'),
            (2, 'Cultural Club', 'Music, drama, and university cultural festivals.')");

        $ins = $db->prepare('INSERT IGNORE INTO Person (username, password_hash, full_name, email, role, club_id) VALUES (?, ?, ?, ?, ?, ?)');
        $accounts = [
            ['robotics_member', 'club123', 'Alex Rahman', 'alex@club.edu', 'CLUB_MEMBER', 1],
            ['cultural_member', 'club123', 'Sara Karim', 'sara@club.edu', 'CLUB_MEMBER', 2],
            ['oca_admin', 'oca123', 'OCA Officer', 'oca@university.edu', 'OCA_STAFF', null],
        ];
        foreach ($accounts as $a) {
            $hash = password_hash($a[1], PASSWORD_DEFAULT);
            $ins->bind_param('sssssi', $a[0], $hash, $a[2], $a[3], $a[4], $a[5]);
            $ins->execute();
        }
        $ins->close();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        error_log('F8 account bootstrap failed: ' . $e->getMessage());
    }
}

function exp_render_header(string $pageTitle, string $activeNav = ''): void
{
    $user = exp_current_user();
    $isOca = $user !== null && exp_is_oca($user);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo exp_e($pageTitle); ?> - Expense &amp; Receipt Tracking</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
</head>
<body>
  <?php if ($user !== null): ?>
    <header class="topbar">
      <div class="topbar-inner">
        <div class="nav-links">
          <a href="../index.php" class="brand"><span class="brand-dot" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/><path d="M9 12l2 2 4-4"/></svg></span><span>Expense Tracking</span></a>
          <a href="../index.php" class="nav-home-link">&larr; Portal Home</a>
          <?php if (!$isOca): ?>
            <a href="budget_overview.php" class="<?php echo $activeNav === 'overview' ? 'active' : ''; ?>">Budget Overview</a>
            <a href="expense_form.php" class="<?php echo $activeNav === 'add' ? 'active' : ''; ?>">+ Add Expense</a>
          <?php else: ?>
            <a href="oca_expenses.php" class="<?php echo $activeNav === 'oca' ? 'active' : ''; ?>">Expense Monitoring</a>
          <?php endif; ?>
        </div>
        <div class="user-bar">
          <span class="user-pill">
            <?php echo exp_e($user['full_name']); ?>
            (<?php echo $isOca ? 'OCA Staff' : exp_e($user['club_name'] !== '' ? $user['club_name'] : 'Club #' . $user['club_id']); ?>)
          </span>
          <a href="../logout.php" class="btn-logout">Logout</a>
        </div>
      </div>
    </header>
  <?php endif; ?>
  <main class="container">
    <?php
    $flash = exp_get_flash();
    if ($flash !== null):
        $cls = $flash['type'] === 'success' ? 'alert-success' : ($flash['type'] === 'warning' ? 'alert-warning' : 'alert-error');
        ?>
      <div class="alert <?php echo $cls; ?>" role="status">
        <?php echo exp_e($flash['message']); ?>
      </div>
    <?php endif;
}

function exp_render_footer(): void
{
    ?>
  </main>
</body>
</html>
    <?php
}
