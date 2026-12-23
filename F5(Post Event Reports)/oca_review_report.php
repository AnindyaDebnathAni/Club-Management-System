<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/report_guard.php';

$user = report_require_oca();
$reportId = isset($_GET['report_id']) ? (int) $_GET['report_id'] : (isset($_POST['report_id']) ? (int) $_POST['report_id'] : 0);

if ($reportId <= 0) {
    report_render_error_page(400, 'Invalid Report ID', 'Please choose a submitted report from the OCA Dashboard.', 'oca_reports.php', 'Back to OCA Dashboard');
}

$sql = "SELECT r.*, e.title AS event_title, e.description AS event_description, e.event_date,
               e.start_time, e.end_time, e.venue, e.status AS event_status,
               c.club_name, sub.full_name AS submitter_name, sub.email AS submitter_email,
               rev.full_name AS reviewer_name,
               br.requested_amount, br.allocated_amount, br.status AS budget_status
        FROM Post_Event_Report r
        INNER JOIN Event e ON e.event_id = r.event_id
        INNER JOIN Club c ON c.club_id = r.club_id
        INNER JOIN Person sub ON sub.person_id = r.submitted_by
        LEFT JOIN Person rev ON rev.person_id = r.reviewed_by
        LEFT JOIN Budget_Request br ON br.event_id = e.event_id
        WHERE r.report_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $reportId);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$report) {
    report_render_error_page(404, 'Report Not Found', 'The requested post-event report could not be found.', 'oca_reports.php', 'Back to OCA Dashboard');
}

if ($report['status'] === 'Draft') {
    report_render_error_page(409, 'Draft Report', 'This report is still a Draft and has not been submitted by the club yet.', 'oca_reports.php', 'Back to OCA Dashboard');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!report_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh the page and try again.';
    } else {
        $decision = trim((string) ($_POST['decision'] ?? ''));
        $comments = trim((string) ($_POST['oca_comments'] ?? ''));

        if (!in_array($decision, ['Accepted', 'Declined'], true)) {
            $errors[] = 'Invalid decision selected. Choose Accept Report or Decline Report.';
        }
        if (mb_strlen($comments) > 2000) {
            $errors[] = 'OCA comments cannot exceed 2000 characters.';
        }

        if (empty($errors)) {
            $conn->begin_transaction();
            try {
                $lockStmt = $conn->prepare('SELECT status FROM Post_Event_Report WHERE report_id = ? FOR UPDATE');
                $lockStmt->bind_param('i', $reportId);
                $lockStmt->execute();
                $locked = $lockStmt->get_result()->fetch_assoc();
                $lockStmt->close();

                if (!$locked || $locked['status'] === 'Draft') {
                    throw new RuntimeException('Report cannot be reviewed in its current state.');
                }

                $upd = $conn->prepare(
                    'UPDATE Post_Event_Report
                     SET status = ?, oca_comments = ?, reviewed_by = ?, reviewed_at = NOW()
                     WHERE report_id = ?'
                );
                $upd->bind_param('ssii', $decision, $comments, $user['user_id'], $reportId);
                $upd->execute();
                $upd->close();

                $conn->commit();
                report_set_flash('success', 'Report decision saved as "' . $decision . '".');
                header('Location: oca_review_report.php?report_id=' . $reportId);
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                $errors[] = 'Could not save OCA decision: ' . $e->getMessage();
            }
        }
    }
}

$attStmt = $conn->prepare('SELECT attachment_id, original_filename, mime_type, file_size, uploaded_at FROM Post_Event_Report_Attachment WHERE report_id = ? ORDER BY attachment_id ASC');
$attStmt->bind_param('i', $reportId);
$attStmt->execute();
$attachments = $attStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$attStmt->close();

report_render_header('Review Post-Event Report', 'oca_reports');
?>
<div class="card">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
    <div>
      <h1>Review: <?php echo report_e($report['report_title']); ?></h1>
      <p class="muted" style="margin-bottom:0;">Submitted by <?php echo report_e($report['club_name']); ?></p>
    </div>
    <a href="oca_reports.php" class="btn">&larr; Back to OCA Dashboard</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
      <?php foreach ($errors as $err): ?>
        <div><?php echo report_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box"><strong>Club</strong><div><?php echo report_e($report['club_name']); ?></div></div>
    <div class="meta-box"><strong>Event Name</strong><div><?php echo report_e($report['event_title']); ?></div></div>
    <div class="meta-box"><strong>Event Date</strong><div><?php echo report_e($report['event_date']); ?></div></div>
    <div class="meta-box">
      <strong>Time &amp; Venue</strong>
      <div>
        <?php
        $timeTxt = ($report['start_time'] && $report['end_time'])
            ? date('h:i A', strtotime($report['start_time'])) . ' - ' . date('h:i A', strtotime($report['end_time']))
            : 'Time N/A';
        echo report_e($timeTxt . ' · ' . ($report['venue'] ?: 'Venue N/A'));
        ?>
      </div>
    </div>
    <div class="meta-box">
      <strong>Submitted By</strong>
      <div>
        <?php echo report_e($report['submitter_name']); ?>
        <?php if (!empty($report['submitter_email'])): ?>
          <br><small class="muted"><?php echo report_e($report['submitter_email']); ?></small>
        <?php endif; ?>
      </div>
    </div>
    <div class="meta-box"><strong>Submission Date</strong><div><?php echo report_e($report['submitted_at'] ?: '-'); ?></div></div>
    <div class="meta-box"><strong>Current Status</strong><div><span class="badge badge-<?php echo report_e($report['status']); ?>"><?php echo report_e($report['status']); ?></span></div></div>
    <?php if ($report['allocated_amount'] !== null): ?>
      <div class="meta-box"><strong>Allocated Budget</strong><div><?php echo report_e(number_format((float) $report['allocated_amount'], 2)); ?></div></div>
    <?php endif; ?>
    <?php if (!empty($report['reviewed_at'])): ?>
      <div class="meta-box">
        <strong>Last Reviewed</strong>
        <div><?php echo report_e(($report['reviewer_name'] ?: 'OCA') . ' · ' . $report['reviewed_at']); ?></div>
      </div>
    <?php endif; ?>
  </div>

  <?php if (!empty($report['event_description'])): ?>
    <h3>Original Event Description</h3>
    <div class="report-block"><?php echo report_e($report['event_description']); ?></div>
  <?php endif; ?>

  <h3>Written Event Report &amp; Activity Summary</h3>
  <div class="report-block"><?php echo report_e($report['written_report'] ?: '-'); ?></div>

  <h3>Event Outcomes &amp; Achievements</h3>
  <div class="report-block"><?php echo report_e($report['outcomes_achievements'] ?: '-'); ?></div>

  <h3>Participation &amp; Attendance Information</h3>
  <div class="report-block"><?php echo report_e($report['attendance_info'] ?: 'Not provided'); ?></div>

  <h3>Challenges Encountered</h3>
  <div class="report-block"><?php echo report_e($report['challenges_encountered'] ?: 'None reported'); ?></div>

  <h3>Additional Comments</h3>
  <div class="report-block"><?php echo report_e($report['additional_comments'] ?: 'None'); ?></div>

  <h3>Supporting Attachments (<?php echo count($attachments); ?>)</h3>
  <?php if (empty($attachments)): ?>
    <p class="muted">No supporting files were attached to this report.</p>
  <?php else: ?>
    <div class="attachment-grid">
      <?php foreach ($attachments as $att): ?>
        <?php $isImage = str_starts_with((string) $att['mime_type'], 'image/'); ?>
        <div class="attachment-card">
          <?php if ($isImage): ?>
            <img src="view_attachment.php?id=<?php echo (int) $att['attachment_id']; ?>" alt="<?php echo report_e($att['original_filename']); ?>">
          <?php else: ?>
            <div class="pdf-box">PDF Document</div>
          <?php endif; ?>
          <div><strong><?php echo report_e($att['original_filename']); ?></strong></div>
          <div class="muted" style="font-size:0.84rem; margin-bottom:8px;">
            <?php echo report_e($att['mime_type']); ?> &middot; <?php echo report_e(report_format_bytes((int) $att['file_size'])); ?>
          </div>
          <div class="actions-row" style="margin-top:6px;">
            <a class="btn btn-sm" href="view_attachment.php?id=<?php echo (int) $att['attachment_id']; ?>" target="_blank" rel="noopener">Open</a>
            <a class="btn btn-sm" href="view_attachment.php?id=<?php echo (int) $att['attachment_id']; ?>&download=1">Download</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>OCA Decision</h2>
  <p class="muted">Inspect the report and attachments above, then accept or decline the report with optional feedback.</p>

  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo report_e(report_csrf_token()); ?>">
    <input type="hidden" name="report_id" value="<?php echo (int) $reportId; ?>">

    <div class="form-group">
      <label for="oca_comments">OCA Comments / Reason (visible to the submitting club)</label>
      <textarea id="oca_comments" name="oca_comments" rows="4" maxlength="2000"
                placeholder="Enter approval remarks or explain why the report is declined..."><?php echo report_e($report['oca_comments'] ?? ''); ?></textarea>
    </div>

    <div class="actions-row">
      <button type="submit" name="decision" value="Accepted" class="btn btn-success">Accept Report</button>
      <button type="submit" name="decision" value="Declined" class="btn btn-danger">Decline Report</button>
    </div>
  </form>
</div>

<?php
report_render_footer();
