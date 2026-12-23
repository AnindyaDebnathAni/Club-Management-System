<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/report_guard.php';

$user = report_require_club_member();

$eventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : (isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0);
$reportIdParam = isset($_GET['report_id']) ? (int) $_GET['report_id'] : 0;

if ($eventId <= 0 && $reportIdParam > 0) {
    $rStmt = $conn->prepare('SELECT event_id, club_id FROM Post_Event_Report WHERE report_id = ? LIMIT 1');
    if ($rStmt) {
        $rStmt->bind_param('i', $reportIdParam);
        $rStmt->execute();
        $rRow = $rStmt->get_result()->fetch_assoc();
        $rStmt->close();
        if (!$rRow) {
            report_render_error_page(404, 'Report Not Found', 'The requested post-event report does not exist.', 'eligible_events.php', 'Back to Eligible Events');
        }
        if ((int) $rRow['club_id'] !== $user['club_id']) {
            report_render_error_page(403, '403 - Access Denied', 'You cannot access or edit another club\'s post-event report.', 'eligible_events.php', 'Back to Eligible Events');
        }
        $eventId = (int) $rRow['event_id'];
    }
}

if ($eventId <= 0) {
    report_render_error_page(400, 'Missing Event', 'Please select an eligible completed event first.', 'eligible_events.php', 'Choose Eligible Event');
}

// Fetch event & club & optional budget info, verifying club ownership
$evSql = "SELECT e.*, c.club_name, br.requested_amount, br.allocated_amount, br.status AS budget_status
          FROM Event e
          INNER JOIN Club c ON c.club_id = e.club_id
          LEFT JOIN Budget_Request br ON br.event_id = e.event_id
          WHERE e.event_id = ?
          LIMIT 1";
$evStmt = $conn->prepare($evSql);
$evStmt->bind_param('i', $eventId);
$evStmt->execute();
$event = $evStmt->get_result()->fetch_assoc();
$evStmt->close();

if (!$event) {
    report_render_error_page(404, 'Event Not Found', 'The requested event does not exist.', 'eligible_events.php', 'Back to Eligible Events');
}

if ((int) $event['club_id'] !== $user['club_id']) {
    report_render_error_page(403, '403 - Access Denied', 'You can only submit post-event reports for events belonging to your own club.', 'eligible_events.php', 'Back to Eligible Events');
}

$eligibility = report_check_event_eligibility($event);
if (!$eligibility['eligible']) {
    report_render_error_page(409, 'Event Not Eligible', $eligibility['reason'], 'eligible_events.php', 'Back to Eligible Events');
}

// Check if a report already exists for this event
$repStmt = $conn->prepare('SELECT * FROM Post_Event_Report WHERE event_id = ? LIMIT 1');
$repStmt->bind_param('i', $eventId);
$repStmt->execute();
$existingReport = $repStmt->get_result()->fetch_assoc();
$repStmt->close();

if ($existingReport) {
    if ((int) $existingReport['club_id'] !== $user['club_id']) {
        report_render_error_page(403, '403 - Access Denied', 'You do not have permission to edit this report.', 'my_reports.php', 'My Club Reports');
    }
    if (!in_array($existingReport['status'], ['Draft', 'Declined'], true)) {
        report_render_error_page(
            409,
            'Report Already Submitted',
            'This report has status "' . $existingReport['status'] . '" and can no longer be edited.',
            'my_reports.php?report_id=' . (int) $existingReport['report_id'],
            'View Report'
        );
    }
}

$existingAttachments = [];
if ($existingReport) {
    $attStmt = $conn->prepare('SELECT attachment_id, original_filename, mime_type, file_size, uploaded_at FROM Post_Event_Report_Attachment WHERE report_id = ? ORDER BY attachment_id ASC');
    $attStmt->bind_param('i', $existingReport['report_id']);
    $attStmt->execute();
    $existingAttachments = $attStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $attStmt->close();
}

$errors = [];
$formData = [
    'report_title'          => $existingReport['report_title'] ?? ('Post-Event Report: ' . $event['title']),
    'written_report'        => $existingReport['written_report'] ?? '',
    'outcomes_achievements' => $existingReport['outcomes_achievements'] ?? '',
    'attendance_info'       => $existingReport['attendance_info'] ?? '',
    'challenges_encountered'=> $existingReport['challenges_encountered'] ?? '',
    'additional_comments'   => $existingReport['additional_comments'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!report_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh the page and try again.';
    } else {
        $intent = strtoupper(trim((string) ($_POST['intent'] ?? 'SUBMIT')));
        if (!in_array($intent, ['DRAFT', 'SUBMIT'], true)) {
            $errors[] = 'Invalid submission action.';
        }

        $formData['report_title'] = trim((string) ($_POST['report_title'] ?? ''));
        $formData['written_report'] = trim((string) ($_POST['written_report'] ?? ''));
        $formData['outcomes_achievements'] = trim((string) ($_POST['outcomes_achievements'] ?? ''));
        $formData['attendance_info'] = trim((string) ($_POST['attendance_info'] ?? ''));
        $formData['challenges_encountered'] = trim((string) ($_POST['challenges_encountered'] ?? ''));
        $formData['additional_comments'] = trim((string) ($_POST['additional_comments'] ?? ''));

        if ($formData['report_title'] === '' || mb_strlen($formData['report_title']) > 200) {
            $errors[] = 'Report title is required (maximum 200 characters).';
        }
        if ($intent === 'SUBMIT') {
            if ($formData['written_report'] === '') {
                $errors[] = 'Written event report & summary is required before submitting.';
            }
            if ($formData['outcomes_achievements'] === '') {
                $errors[] = 'Event outcomes and achievements are required before submitting.';
            }
        }
        if (mb_strlen($formData['attendance_info']) > 255) {
            $errors[] = 'Participation / attendance field cannot exceed 255 characters.';
        }

        // Collect IDs of existing attachments the user marked for removal
        $removeIds = [];
        if ($existingReport && isset($_POST['remove_attachments']) && is_array($_POST['remove_attachments'])) {
            foreach ($_POST['remove_attachments'] as $rid) {
                $ridInt = (int) $rid;
                if ($ridInt > 0) {
                    $removeIds[$ridInt] = $ridInt;
                }
            }
        }
        $removeIds = array_values($removeIds);

        // Normalize and validate newly uploaded files
        $validatedUploads = [];
        if (isset($_FILES['attachments']) && is_array($_FILES['attachments']['name'])) {
            $fileCount = count($_FILES['attachments']['name']);
            for ($i = 0; $i < $fileCount; $i++) {
                $errCode = (int) ($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($errCode === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $singleFile = [
                    'name'     => $_FILES['attachments']['name'][$i] ?? '',
                    'type'     => $_FILES['attachments']['type'][$i] ?? '',
                    'tmp_name' => $_FILES['attachments']['tmp_name'][$i] ?? '',
                    'error'    => $errCode,
                    'size'     => $_FILES['attachments']['size'][$i] ?? 0,
                ];
                $check = report_validate_uploaded_file($singleFile);
                if (!$check['ok']) {
                    $errors[] = report_e((string) $singleFile['name']) . ': ' . $check['error'];
                } else {
                    $validatedUploads[] = $check;
                }
            }
        }

        // Enforce maximum attachments limit (kept existing + newly added)
        $keptCount = 0;
        foreach ($existingAttachments as $ea) {
            if (!in_array((int) $ea['attachment_id'], $removeIds, true)) {
                $keptCount++;
            }
        }
        if ($keptCount + count($validatedUploads) > REPORT_MAX_FILES_PER_REPORT) {
            $errors[] = 'You can attach at most ' . REPORT_MAX_FILES_PER_REPORT . ' files per report.';
        }

        if (empty($errors) && !empty($validatedUploads)) {
            if (!is_dir(REPORT_UPLOAD_DIR) && !mkdir(REPORT_UPLOAD_DIR, 0750, true)) {
                $errors[] = 'Server upload folder could not be created.';
            } elseif (!is_writable(REPORT_UPLOAD_DIR)) {
                $errors[] = 'Server upload folder is not writable.';
            }
        }

        if (empty($errors)) {
            $newStatus = ($intent === 'SUBMIT') ? 'Submitted' : 'Draft';
            $movedFilePaths = [];
            $oldFilesToUnlink = [];

            $conn->begin_transaction();
            try {
                // Lock row for this event to prevent duplicate reports on double-submit
                $lockStmt = $conn->prepare('SELECT report_id, status FROM Post_Event_Report WHERE event_id = ? FOR UPDATE');
                $lockStmt->bind_param('i', $eventId);
                $lockStmt->execute();
                $lockedRow = $lockStmt->get_result()->fetch_assoc();
                $lockStmt->close();

                if ($lockedRow) {
                    if (!in_array($lockedRow['status'], ['Draft', 'Declined'], true)) {
                        throw new RuntimeException('This report has already been submitted and cannot be overwritten.');
                    }
                    $targetReportId = (int) $lockedRow['report_id'];

                    if ($newStatus === 'Submitted') {
                        $upd = $conn->prepare(
                            "UPDATE Post_Event_Report
                             SET submitted_by = ?, report_title = ?, written_report = ?, outcomes_achievements = ?,
                                 attendance_info = ?, challenges_encountered = ?, additional_comments = ?,
                                 status = 'Submitted', reviewed_by = NULL, reviewed_at = NULL,
                                 submitted_at = NOW()
                             WHERE report_id = ? AND club_id = ?"
                        );
                    } else {
                        $upd = $conn->prepare(
                            "UPDATE Post_Event_Report
                             SET submitted_by = ?, report_title = ?, written_report = ?, outcomes_achievements = ?,
                                 attendance_info = ?, challenges_encountered = ?, additional_comments = ?,
                                 status = 'Draft'
                             WHERE report_id = ? AND club_id = ?"
                        );
                    }
                    $upd->bind_param(
                        'issssssii',
                        $user['user_id'],
                        $formData['report_title'],
                        $formData['written_report'],
                        $formData['outcomes_achievements'],
                        $formData['attendance_info'],
                        $formData['challenges_encountered'],
                        $formData['additional_comments'],
                        $targetReportId,
                        $user['club_id']
                    );
                    $upd->execute();
                    $upd->close();
                } else {
                    $submittedExpr = ($newStatus === 'Submitted') ? 'NOW()' : 'NULL';
                    $ins = $conn->prepare(
                        "INSERT INTO Post_Event_Report
                         (event_id, club_id, submitted_by, report_title, written_report, outcomes_achievements,
                          attendance_info, challenges_encountered, additional_comments, status, submitted_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, {$submittedExpr})"
                    );
                    $ins->bind_param(
                        'iiisssssss',
                        $eventId,
                        $user['club_id'],
                        $user['user_id'],
                        $formData['report_title'],
                        $formData['written_report'],
                        $formData['outcomes_achievements'],
                        $formData['attendance_info'],
                        $formData['challenges_encountered'],
                        $formData['additional_comments'],
                        $newStatus
                    );
                    $ins->execute();
                    $targetReportId = (int) $conn->insert_id;
                    $ins->close();
                }

                // Remove requested existing attachments (scoped strictly to targetReportId)
                if (!empty($removeIds)) {
                    $selOld = $conn->prepare('SELECT stored_filename FROM Post_Event_Report_Attachment WHERE attachment_id = ? AND report_id = ?');
                    $delOld = $conn->prepare('DELETE FROM Post_Event_Report_Attachment WHERE attachment_id = ? AND report_id = ?');
                    foreach ($removeIds as $rid) {
                        $selOld->bind_param('ii', $rid, $targetReportId);
                        $selOld->execute();
                        $oldRow = $selOld->get_result()->fetch_assoc();
                        if ($oldRow) {
                            $oldFilesToUnlink[] = REPORT_UPLOAD_DIR . '/' . basename((string) $oldRow['stored_filename']);
                            $delOld->bind_param('ii', $rid, $targetReportId);
                            $delOld->execute();
                        }
                    }
                    $selOld->close();
                    $delOld->close();
                }

                // Move new files and insert attachment records
                if (!empty($validatedUploads)) {
                    $insAtt = $conn->prepare(
                        'INSERT INTO Post_Event_Report_Attachment (report_id, original_filename, stored_filename, mime_type, file_size)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    foreach ($validatedUploads as $up) {
                        $storedName = 'rep_' . bin2hex(random_bytes(16)) . '.' . $up['safe_ext'];
                        $destPath = REPORT_UPLOAD_DIR . '/' . $storedName;
                        if (!move_uploaded_file($up['tmp_name'], $destPath)) {
                            throw new RuntimeException('Failed to store uploaded file "' . $up['original_name'] . '".');
                        }
                        @chmod($destPath, 0640);
                        $movedFilePaths[] = $destPath;

                        $insAtt->bind_param(
                            'isssi',
                            $targetReportId,
                            $up['original_name'],
                            $storedName,
                            $up['mime_type'],
                            $up['size']
                        );
                        $insAtt->execute();
                    }
                    $insAtt->close();
                }

                $conn->commit();

                // Delete removed files from disk only after DB transaction succeeded
                foreach ($oldFilesToUnlink as $oldPath) {
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }

                if ($newStatus === 'Submitted') {
                    report_set_flash('success', 'Post-event report submitted successfully for OCA review.');
                    header('Location: my_reports.php?report_id=' . $targetReportId);
                } else {
                    report_set_flash('success', 'Draft saved. You can continue editing or submit when ready.');
                    header('Location: submit_report.php?event_id=' . $eventId);
                }
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                foreach ($movedFilePaths as $path) {
                    if (is_file($path)) {
                        @unlink($path);
                    }
                }
                $errors[] = 'Could not save report: ' . $e->getMessage();
            }
        }
    }
}

report_render_header('Submit Post-Event Report', 'eligible');
?>
<div class="card">
  <h1><?php echo $existingReport ? 'Edit Post-Event Report' : 'Submit Post-Event Report'; ?></h1>
  <p class="muted">Event details below are automatically loaded from your portal database.</p>

  <?php if ($existingReport && $existingReport['status'] === 'Declined'): ?>
    <div class="alert alert-warning">
      <strong>Previously Declined by OCA:</strong>
      <?php echo report_e($existingReport['oca_comments'] ?: 'No specific comment was provided.'); ?>
      <br><small>Update the report or attachments below and submit again for review.</small>
    </div>
  <?php endif; ?>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
      <?php foreach ($errors as $err): ?>
        <div><?php echo report_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box">
      <strong>Club</strong>
      <div><?php echo report_e($event['club_name']); ?></div>
    </div>
    <div class="meta-box">
      <strong>Event Title</strong>
      <div><?php echo report_e($event['title']); ?></div>
    </div>
    <div class="meta-box">
      <strong>Event Date</strong>
      <div><?php echo report_e($event['event_date']); ?></div>
    </div>
    <div class="meta-box">
      <strong>Time &amp; Venue</strong>
      <div>
        <?php
        $timeTxt = ($event['start_time'] && $event['end_time'])
            ? date('h:i A', strtotime($event['start_time'])) . ' - ' . date('h:i A', strtotime($event['end_time']))
            : 'Time N/A';
        echo report_e($timeTxt . ' · ' . ($event['venue'] ?: 'Venue N/A'));
        ?>
      </div>
    </div>
    <?php if ($event['allocated_amount'] !== null): ?>
      <div class="meta-box">
        <strong>Allocated Budget</strong>
        <div><?php echo report_e(number_format((float) $event['allocated_amount'], 2)); ?></div>
      </div>
    <?php endif; ?>
    <?php if ($existingReport): ?>
      <div class="meta-box">
        <strong>Current Report Status</strong>
        <div><span class="badge badge-<?php echo report_e($existingReport['status']); ?>"><?php echo report_e($existingReport['status']); ?></span></div>
      </div>
    <?php endif; ?>
  </div>

  <?php if (!empty($event['description'])): ?>
    <div class="form-group">
      <label>Original Event Description (from Event Record)</label>
      <div class="report-block"><?php echo report_e($event['description']); ?></div>
    </div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" id="postEventReportForm">
    <input type="hidden" name="csrf_token" value="<?php echo report_e(report_csrf_token()); ?>">
    <input type="hidden" name="event_id" value="<?php echo (int) $eventId; ?>">

    <div class="form-group">
      <label for="report_title">Report Title <span class="req">*</span></label>
      <input type="text" id="report_title" name="report_title" maxlength="200" required
             value="<?php echo report_e($formData['report_title']); ?>">
    </div>

    <div class="form-group">
      <label for="written_report">Written Event Report &amp; Activity Summary <span class="req">*</span></label>
      <textarea id="written_report" name="written_report" rows="6" placeholder="Describe what happened during the event, key activities, and schedule flow."><?php echo report_e($formData['written_report']); ?></textarea>
    </div>

    <div class="form-group">
      <label for="outcomes_achievements">Event Outcomes &amp; Achievements <span class="req">*</span></label>
      <textarea id="outcomes_achievements" name="outcomes_achievements" rows="4" placeholder="Summarize the actual outcomes, impact, and key achievements."><?php echo report_e($formData['outcomes_achievements']); ?></textarea>
    </div>

    <div class="form-group">
      <label for="attendance_info">Participation &amp; Attendance Information</label>
      <input type="text" id="attendance_info" name="attendance_info" maxlength="255"
             placeholder="e.g., 145 participants (120 students, 15 alumni, 10 faculty)"
             value="<?php echo report_e($formData['attendance_info']); ?>">
    </div>

    <div class="form-group">
      <label for="challenges_encountered">Challenges or Problems Encountered</label>
      <textarea id="challenges_encountered" name="challenges_encountered" rows="3" placeholder="Mention any logistical, technical, or scheduling issues and how they were handled."><?php echo report_e($formData['challenges_encountered']); ?></textarea>
    </div>

    <div class="form-group">
      <label for="additional_comments">Additional Comments / Relevant Details</label>
      <textarea id="additional_comments" name="additional_comments" rows="3" placeholder="Any extra notes for OCA (optional)."><?php echo report_e($formData['additional_comments']); ?></textarea>
    </div>

    <?php if (!empty($existingAttachments)): ?>
      <div class="form-group">
        <label>Existing Supporting Attachments (check any file to remove it when saving)</label>
        <ul class="file-list">
          <?php foreach ($existingAttachments as $att): ?>
            <li class="file-item">
              <div>
                <strong><?php echo report_e($att['original_filename']); ?></strong>
                <small class="muted">(<?php echo report_e($att['mime_type']); ?> &middot; <?php echo report_e(report_format_bytes((int) $att['file_size'])); ?>)</small>
                &nbsp;
                <a class="btn btn-sm" href="view_attachment.php?id=<?php echo (int) $att['attachment_id']; ?>" target="_blank" rel="noopener">Preview</a>
              </div>
              <label style="margin:0; font-weight:500; display:flex; align-items:center; gap:6px; cursor:pointer;">
                <input type="checkbox" name="remove_attachments[]" value="<?php echo (int) $att['attachment_id']; ?>" style="width:auto;">
                Remove file
              </label>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <div class="form-group">
      <label for="attachments">Upload Supporting Files (Images: JPG, PNG, WebP or PDF &middot; max 5 MB each, up to <?php echo REPORT_MAX_FILES_PER_REPORT; ?> total)</label>
      <input type="file" id="attachments" name="attachments[]" multiple
             accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf">
      <div id="fileClientAlert" class="alert alert-error" style="display:none; margin-top:10px;"></div>
      <ul id="selectedFileList" class="file-list"></ul>
    </div>

    <div class="actions-row">
      <button type="submit" name="intent" value="DRAFT" class="btn">Save as Draft</button>
      <button type="submit" name="intent" value="SUBMIT" class="btn btn-primary">Submit Report to OCA</button>
      <a href="eligible_events.php" class="btn">Cancel</a>
    </div>
  </form>
</div>

<script src="assets/report_form.js"></script>
<?php
report_render_footer();
