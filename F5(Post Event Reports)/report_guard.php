<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const REPORT_MAX_FILE_BYTES = 5242880; // 5 MB per file
const REPORT_MAX_FILES_PER_REPORT = 5;
const REPORT_UPLOAD_DIR = __DIR__ . '/uploads';

function report_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function report_csrf_token(): string
{
    if (empty($_SESSION['f5_csrf_token'])) {
        $_SESSION['f5_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['f5_csrf_token'];
}

function report_verify_csrf(?string $submittedToken): bool
{
    $sessionToken = (string) ($_SESSION['f5_csrf_token'] ?? '');
    if ($sessionToken === '' || $submittedToken === null || $submittedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

function report_set_flash(string $type, string $message): void
{
    $_SESSION['f5_flash'] = ['type' => $type, 'message' => $message];
}

function report_get_flash(): ?array
{
    if (empty($_SESSION['f5_flash'])) {
        return null;
    }
    $flash = $_SESSION['f5_flash'];
    unset($_SESSION['f5_flash']);
    return $flash;
}

function report_current_user(): ?array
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

function report_is_oca(array $user): bool
{
    return $user['role'] === 'OCA_STAFF' || $user['role'] === 'OCA';
}

function report_is_club_member(array $user): bool
{
    return $user['role'] === 'CLUB_MEMBER' || $user['role'] === 'CLUB';
}

function report_render_error_page(int $statusCode, string $heading, string $message, string $backHref = 'index.php', string $backLabel = 'Go Back'): void
{
    http_response_code($statusCode);
    report_render_header($heading);
    echo '<div class="card error-card">';
    echo '<h2>' . report_e($heading) . '</h2>';
    echo '<p>' . report_e($message) . '</p>';
    echo '<a class="btn btn-primary" href="' . report_e($backHref) . '">' . report_e($backLabel) . '</a>';
    echo '</div>';
    report_render_footer();
    exit;
}

function report_require_login(): array
{
    $user = report_current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function report_require_club_member(): array
{
    $user = report_require_login();
    if (!report_is_club_member($user)) {
        report_render_error_page(
            403,
            '403 - Access Denied',
            'Only authorised club members can submit or manage club post-event reports.',
            'oca_reports.php',
            'Go to OCA Dashboard'
        );
    }
    if ($user['club_id'] === null || $user['club_id'] <= 0) {
        report_render_error_page(
            403,
            '403 - No Club Assigned',
            'Your account is not linked to any university club.',
            '../logout.php',
            'Switch Account'
        );
    }
    return $user;
}

function report_require_oca(): array
{
    $user = report_require_login();
    if (!report_is_oca($user)) {
        report_render_error_page(
            403,
            '403 - OCA Authorisation Required',
            'Only authorised OCA staff can access the Post-Event Reports review section.',
            'eligible_events.php',
            'Back to Club Reports'
        );
    }
    return $user;
}

/**
 * Checks whether an event is eligible for a post-event report:
 * 1) Event status must be Approved
 * 2) Event date (and end_time if today) must already be in the past
 */
function report_check_event_eligibility(array $event): array
{
    $status = strtolower(trim((string) ($event['status'] ?? '')));
    if ($status !== 'approved') {
        return [
            'eligible' => false,
            'reason' => 'Reports can only be submitted for Approved events (current status: ' . ($event['status'] ?? 'Unknown') . ').',
        ];
    }

    $eventDate = (string) ($event['event_date'] ?? '');
    if ($eventDate === '') {
        return [
            'eligible' => false,
            'reason' => 'Event date is missing.',
        ];
    }

    $today = date('Y-m-d');
    if ($eventDate > $today) {
        return [
            'eligible' => false,
            'reason' => 'This event is scheduled for the future (' . $eventDate . ') and has not taken place yet.',
        ];
    }

    if ($eventDate === $today && !empty($event['end_time'])) {
        $nowTime = date('H:i:s');
        if ($nowTime < (string) $event['end_time']) {
            return [
                'eligible' => false,
                'reason' => 'This event is taking place today and has not finished yet.',
            ];
        }
    }

    return ['eligible' => true, 'reason' => ''];
}

/**
 * Validates one uploaded file using PHP finfo (real MIME type) and content checks.
 * Returns ['ok' => true, 'original_name' => ..., 'mime_type' => ..., 'safe_ext' => ..., 'size' => ..., 'tmp_name' => ...]
 * or ['ok' => false, 'error' => ...].
 */
function report_validate_uploaded_file(array $file): array
{
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode !== UPLOAD_ERR_OK) {
        $errMessages = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds the server upload limit.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds the form size limit.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary folder is missing.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write uploaded file to disk.',
            UPLOAD_ERR_EXTENSION  => 'Upload stopped by a PHP extension.',
        ];
        return ['ok' => false, 'error' => $errMessages[$errCode] ?? 'File upload failed.'];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'error' => 'Invalid upload source.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'Uploaded file is empty.'];
    }
    if ($size > REPORT_MAX_FILE_BYTES) {
        return ['ok' => false, 'error' => 'File exceeds the 5 MB size limit.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo ? (string) finfo_file($finfo, $tmpName) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowedMap = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];

    if (!isset($allowedMap[$detectedMime])) {
        return [
            'ok' => false,
            'error' => 'Unsupported file type (' . ($detectedMime !== '' ? $detectedMime : 'unknown') . '). Only JPG, PNG, WebP images and PDF documents are allowed.',
        ];
    }

    // Extra content verification beyond MIME header
    if (str_starts_with($detectedMime, 'image/')) {
        $imgInfo = @getimagesize($tmpName);
        if ($imgInfo === false) {
            return ['ok' => false, 'error' => 'The uploaded image file is corrupted or invalid.'];
        }
    } elseif ($detectedMime === 'application/pdf') {
        $fh = @fopen($tmpName, 'rb');
        $header = $fh ? fread($fh, 5) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($header !== '%PDF-') {
            return ['ok' => false, 'error' => 'The uploaded file is not a valid PDF document.'];
        }
    }

    $rawName = basename((string) ($file['name'] ?? 'attachment'));
    $cleanOriginal = preg_replace('/[^\w.\- ()]/', '_', $rawName);
    if ($cleanOriginal === null || $cleanOriginal === '') {
        $cleanOriginal = 'attachment.' . $allowedMap[$detectedMime];
    }
    $cleanOriginal = mb_substr($cleanOriginal, 0, 200);

    return [
        'ok'            => true,
        'original_name' => $cleanOriginal,
        'mime_type'     => $detectedMime,
        'safe_ext'      => $allowedMap[$detectedMime],
        'size'          => $size,
        'tmp_name'      => $tmpName,
    ];
}

function report_format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

function report_ensure_demo_data(mysqli $db): void
{
    $requiredTables = ['Club', 'Person', 'Event'];
    foreach ($requiredTables as $tbl) {
        $chk = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($tbl) . "'");
        if (!$chk || $chk->num_rows === 0) {
            return;
        }
    }

    $db->begin_transaction();
    try {
        $personCnt = (int) ($db->query('SELECT COUNT(*) AS cnt FROM Person')->fetch_assoc()['cnt'] ?? 0);
        if ($personCnt === 0) {
            $db->query("INSERT IGNORE INTO Club (club_id, club_name, description) VALUES
                (1, 'Robotics Club', 'Engineering, robotics workshops, and tech competitions.'),
                (2, 'Cultural Club', 'Music, drama, and university cultural festivals.')");

            $insPerson = $db->prepare('INSERT IGNORE INTO Person (username, password_hash, full_name, email, role, club_id) VALUES (?, ?, ?, ?, ?, ?)');
            $users = [
                ['robotics_member', 'club123', 'Alex Rahman', 'alex@club.edu', 'CLUB_MEMBER', 1],
                ['cultural_member', 'club123', 'Sara Karim', 'sara@club.edu', 'CLUB_MEMBER', 2],
                ['oca_admin', 'oca123', 'OCA Officer', 'oca@university.edu', 'OCA_STAFF', null],
            ];
            foreach ($users as $u) {
                $hash = password_hash($u[1], PASSWORD_DEFAULT);
                $insPerson->bind_param('sssssi', $u[0], $hash, $u[2], $u[3], $u[4], $u[5]);
                $insPerson->execute();
            }
            $insPerson->close();
        }

        // Ensure at least one past approved event exists for testing Post-Event Reports
        $pastApprovedCnt = (int) ($db->query("SELECT COUNT(*) AS cnt FROM Event WHERE LOWER(TRIM(status)) = 'approved' AND event_date < CURDATE()")->fetch_assoc()['cnt'] ?? 0);
        if ($pastApprovedCnt === 0) {
            $c1 = $db->query('SELECT club_id FROM Club ORDER BY club_id ASC LIMIT 1')->fetch_assoc();
            $c2 = $db->query('SELECT club_id FROM Club ORDER BY club_id ASC LIMIT 1 OFFSET 1')->fetch_assoc();
            $club1Id = (int) ($c1['club_id'] ?? 1);
            $club2Id = (int) ($c2['club_id'] ?? $club1Id);

            $stmt = $db->prepare('INSERT INTO Event (club_id, title, description, event_date, start_time, end_time, venue, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $samples = [
                [$club1Id, 'Line Follower Workshop (Completed)', 'Hands-on robotics build session for beginners.', date('Y-m-d', strtotime('-7 days')), '10:00:00', '15:00:00', 'Engineering Lab 201', 'Approved'],
                [$club1Id, 'Tech Seminar 2026 (Completed)', 'Industry guest talk on embedded systems.', date('Y-m-d', strtotime('-14 days')), '14:00:00', '16:30:00', 'Main Auditorium', 'Approved'],
                [$club1Id, 'Upcoming Robotics Expo', 'Future showcase event (not yet held).', date('Y-m-d', strtotime('+14 days')), '10:00:00', '16:00:00', 'Campus Plaza', 'Approved'],
                [$club1Id, 'Unapproved Draft Meetup', 'Pending proposal from last week.', date('Y-m-d', strtotime('-5 days')), '15:00:00', '17:00:00', 'Room 105', 'Pending'],
                [$club2Id, 'Acoustic Evening (Completed)', 'Student musical performance night.', date('Y-m-d', strtotime('-6 days')), '17:00:00', '20:00:00', 'Open Amphitheatre', 'Approved'],
            ];
            foreach ($samples as $s) {
                $stmt->bind_param('isssssss', $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7]);
                $stmt->execute();
            }
            $stmt->close();
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
    }
}

function report_render_header(string $pageTitle, string $activeNav = ''): void
{
    $user = report_current_user();
    $isOca = $user !== null && report_is_oca($user);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo report_e($pageTitle); ?> - Post-Event Reports</title>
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
          <a href="../index.php" class="brand"><span class="brand-dot" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/><path d="M9 12l2 2 4-4"/></svg></span><span>Post-Event Reports</span></a>
          <a href="../index.php" class="nav-home-link">&larr; Portal Home</a>
          <?php if (!$isOca): ?>
            <a href="eligible_events.php" class="<?php echo $activeNav === 'eligible' ? 'active' : ''; ?>">Eligible Events</a>
            <a href="my_reports.php" class="<?php echo $activeNav === 'my_reports' ? 'active' : ''; ?>">My Club Reports</a>
          <?php else: ?>
            <a href="oca_reports.php" class="<?php echo $activeNav === 'oca_reports' ? 'active' : ''; ?>">OCA Report Dashboard</a>
          <?php endif; ?>
        </div>
        <div class="user-bar">
          <span class="user-pill">
            <?php echo report_e($user['full_name']); ?>
            (<?php echo $isOca ? 'OCA Staff' : report_e($user['club_name'] !== '' ? $user['club_name'] : 'Club #' . $user['club_id']); ?>)
          </span>
          <a href="../logout.php" class="btn-logout">Logout</a>
        </div>
      </div>
    </header>
  <?php endif; ?>
  <main class="container">
    <?php
    $flash = report_get_flash();
    if ($flash !== null):
        $cls = $flash['type'] === 'success' ? 'alert-success' : 'alert-error';
        ?>
      <div class="alert <?php echo $cls; ?>">
        <?php echo report_e($flash['message']); ?>
      </div>
    <?php endif;
}

function report_render_footer(): void
{
    ?>
  </main>
</body>
</html>
    <?php
}
