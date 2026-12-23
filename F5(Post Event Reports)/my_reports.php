<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/report_guard.php';

$user = report_require_club_member();
$selectedId = isset($_GET['report_id']) ? (int) $_GET['report_id'] : 0;

$listSql = "SELECT r.report_id, r.event_id, r.report_title, r.status, r.submitted_at, r.reviewed_at,
                   r.oca_comments, e.title AS event_title, e.event_date,
                   (SELECT COUNT(*) FROM Post_Event_Report_Attachment a WHERE a.report_id = r.report_id) AS attachment_count
            FROM Post_Event_Report r
            INNER JOIN Event e ON e.event_id = r.event_id
            WHERE r.club_id = ?
            ORDER BY COALESCE(r.submitted_at, r.updated_at) DESC, r.report_id DESC";
$listStmt = $conn->prepare($listSql);
$listStmt->bind_param('i', $user['club_id']);
$listStmt->execute();
$reports = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

$detail = null;
$attachments = [];
$detailAccessError = '';

if ($selectedId > 0) {
    $detSql = "SELECT r.*, e.title AS event_title, e.event_date, e.start_time, e.end_time, e.venue,
                      c.club_name, sub.full_name AS submitter_name, rev.full_name AS reviewer_name
               FROM Post_Event_Report r
               INNER JOIN Event e ON e.event_id = r.event_id
               INNER JOIN Club c ON c.club_id = r.club_id
               INNER JOIN Person sub ON sub.person_id = r.submitted_by
               LEFT JOIN Person rev ON rev.person_id = r.reviewed_by
               WHERE r.report_id = ?
               LIMIT 1";
    $detStmt = $conn->prepare($detSql);
    $detStmt->bind_param('i', $selectedId);
    $detStmt->execute();
    $candidate = $detStmt->get_result()->fetch_assoc();
    $detStmt->close();

    if (!$candidate) {
        $detailAccessError = 'Requested report was not found.';
    } elseif ((int) $candidate['club_id'] !== $user['club_id']) {
        http_response_code(403);
        $detailAccessError = '403 - Access Denied: You cannot view another club\'s post-event report.';
    } else {
        $detail = $candidate;
        $attStmt = $conn->prepare('SELECT attachment_id, original_filename, mime_type, file_size, uploaded_at FROM Post_Event_Report_Attachment WHERE report_id = ? ORDER BY attachment_id ASC');
        $attStmt->bind_param('i', $selectedId);
        $attStmt->execute();
        $attachments = $attStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $attStmt->close();
    }
}

report_render_header('My Club Post-Event Reports', 'my_reports');
?>
<div class="card">
  <h1>My Club's Post-Event Reports</h1>
  <p class="muted">Track your club's submitted reports, OCA decisions, reviewer comments, and attached documents.</p>

  <?php if ($detailAccessError !== ''): ?>
    <div class="alert alert-error"><?php echo report_e($detailAccessError); ?></div>
  <?php endif; ?>

  <?php if (empty($reports)): ?>
    <div class="alert alert-info">
      Your club has not created any post-event reports yet.
      <a href="eligible_events.php">Go to Eligible Events</a> to start one.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Event</th>
            <th>Report Title</th>
            <th>Submission Date</th>
            <th>Attachments</th>
            <th>Status</th>
            <th>OCA Comments</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reports as $r): ?>
            <tr>
              <td>
                <strong><?php echo report_e($r['event_title']); ?></strong><br>
                <small class="muted"><?php echo report_e($r['event_date']); ?></small>
              </td>
              <td><?php echo report_e($r['report_title']); ?></td>
              <td><?php echo report_e($r['submitted_at'] ?: 'Not yet submitted (Draft)'); ?></td>
              <td><?php echo (int) $r['attachment_count']; ?> file(s)</td>
              <td><span class="badge badge-<?php echo report_e($r['status']); ?>"><?php echo report_e($r['status']); ?></span></td>
              <td>
                <?php
                if ($r['oca_comments'] !== null && trim($r['oca_comments']) !== '') {
                    echo report_e(mb_strimwidth($r['oca_comments'], 0, 80, '...'));
                } else {
                    echo '<span class="muted">-</span>';
                }
                ?>
              </td>
              <td>
                <a class="btn btn-sm" href="my_reports.php?report_id=<?php echo (int) $r['report_id']; ?>">View</a>
                <?php if (in_array($r['status'], ['Draft', 'Declined'], true)): ?>
                  <a class="btn btn-primary btn-sm" href="submit_report.php?event_id=<?php echo (int) $r['event_id']; ?>">
                    <?php echo $r['status'] === 'Declined' ? 'Edit & Resubmit' : 'Edit Draft'; ?>
                  </a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($detail): ?>
  <div class="card">
    <h2>Report Details: <?php echo report_e($detail['report_title']); ?></h2>

    <?php if ($detail['status'] === 'Declined'): ?>
      <div class="alert alert-error">
        <strong>OCA Decision: Declined</strong><br>
        <strong>Reason / Comments:</strong>
        <?php echo report_e($detail['oca_comments'] ?: 'No reason recorded.'); ?>
      </div>
    <?php elseif ($detail['status'] === 'Accepted'): ?>
      <div class="alert alert-success">
        <strong>OCA Decision: Accepted</strong>
        <?php if (!empty($detail['oca_comments'])): ?>
          <br><strong>Comments:</strong> <?php echo report_e($detail['oca_comments']); ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="meta-grid">
      <div class="meta-box"><strong>Event</strong><div><?php echo report_e($detail['event_title'] . ' (' . $detail['event_date'] . ')'); ?></div></div>
      <div class="meta-box"><strong>Venue</strong><div><?php echo report_e($detail['venue'] ?: '-'); ?></div></div>
      <div class="meta-box"><strong>Status</strong><div><span class="badge badge-<?php echo report_e($detail['status']); ?>"><?php echo report_e($detail['status']); ?></span></div></div>
      <div class="meta-box"><strong>Submitted By</strong><div><?php echo report_e($detail['submitter_name']); ?></div></div>
      <div class="meta-box"><strong>Submitted At</strong><div><?php echo report_e($detail['submitted_at'] ?: '-'); ?></div></div>
      <div class="meta-box"><strong>Reviewed By</strong><div><?php echo report_e($detail['reviewer_name'] ?: 'Pending Review'); ?></div></div>
      <div class="meta-box"><strong>Reviewed At</strong><div><?php echo report_e($detail['reviewed_at'] ?: '-'); ?></div></div>
    </div>

    <h3>Written Event Report</h3>
    <div class="report-block"><?php echo report_e($detail['written_report'] ?: '-'); ?></div>

    <h3>Outcomes &amp; Achievements</h3>
    <div class="report-block"><?php echo report_e($detail['outcomes_achievements'] ?: '-'); ?></div>

    <h3>Participation &amp; Attendance</h3>
    <div class="report-block"><?php echo report_e($detail['attendance_info'] ?: 'Not specified'); ?></div>

    <h3>Challenges Encountered</h3>
    <div class="report-block"><?php echo report_e($detail['challenges_encountered'] ?: 'None reported'); ?></div>

    <h3>Additional Comments</h3>
    <div class="report-block"><?php echo report_e($detail['additional_comments'] ?: 'None'); ?></div>

    <?php if (!empty($detail['oca_comments']) && $detail['status'] !== 'Declined' && $detail['status'] !== 'Accepted'): ?>
      <h3>OCA Comments</h3>
      <div class="report-block"><?php echo report_e($detail['oca_comments']); ?></div>
    <?php endif; ?>

    <h3>Supporting Attachments (<?php echo count($attachments); ?>)</h3>
    <?php if (empty($attachments)): ?>
      <p class="muted">No files attached to this report.</p>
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
              <?php echo report_e(report_format_bytes((int) $att['file_size'])); ?>
            </div>
            <div class="actions-row" style="margin-top:6px;">
              <a class="btn btn-sm" href="view_attachment.php?id=<?php echo (int) $att['attachment_id']; ?>" target="_blank" rel="noopener">Open</a>
              <a class="btn btn-sm" href="view_attachment.php?id=<?php echo (int) $att['attachment_id']; ?>&download=1">Download</a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (in_array($detail['status'], ['Draft', 'Declined'], true)): ?>
      <div class="actions-row">
        <a class="btn btn-primary" href="submit_report.php?event_id=<?php echo (int) $detail['event_id']; ?>">
          <?php echo $detail['status'] === 'Declined' ? 'Edit & Resubmit Report' : 'Continue Editing Draft'; ?>
        </a>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
report_render_footer();
