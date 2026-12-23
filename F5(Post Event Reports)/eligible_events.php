<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/report_guard.php';

$user = report_require_club_member();

$sql = "SELECT e.event_id, e.club_id, e.title, e.event_date, e.start_time, e.end_time, e.venue, e.status,
               r.report_id, r.status AS report_status, r.submitted_at, r.reviewed_at,
               br.allocated_amount
        FROM Event e
        LEFT JOIN Post_Event_Report r ON r.event_id = e.event_id
        LEFT JOIN Budget_Request br ON br.event_id = e.event_id
        WHERE e.club_id = ?
        ORDER BY e.event_date DESC, e.event_id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    report_render_error_page(500, 'Database Error', 'Could not load club events. Make sure database/schema.sql has been imported.');
}
$stmt->bind_param('i', $user['club_id']);
$stmt->execute();
$allEvents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$eligibleEvents = [];
$ineligibleEvents = [];

foreach ($allEvents as $ev) {
    $check = report_check_event_eligibility($ev);
    $ev['eligibility_reason'] = $check['reason'];
    if ($check['eligible']) {
        $eligibleEvents[] = $ev;
    } else {
        $ineligibleEvents[] = $ev;
    }
}

report_render_header('Eligible Events for Post-Event Reports', 'eligible');
?>
<div class="card">
  <h1>Eligible Completed Events</h1>
  <p class="muted">
    Only <strong>Approved</strong> events belonging to your club that have <strong>already taken place</strong> are eligible for a post-event report.
  </p>

  <?php if (empty($eligibleEvents)): ?>
    <div class="alert alert-info">
      No completed approved events were found for your club yet. Once an approved event finishes, it will appear here.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Event Name</th>
            <th>Date &amp; Time</th>
            <th>Venue</th>
            <th>Allocated Budget</th>
            <th>Report Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($eligibleEvents as $ev): ?>
            <?php
            $repStatus = $ev['report_status'] ?? null;
            $timeText = ($ev['start_time'] && $ev['end_time'])
                ? date('h:i A', strtotime($ev['start_time'])) . ' - ' . date('h:i A', strtotime($ev['end_time']))
                : '-';
            ?>
            <tr>
              <td><strong><?php echo report_e($ev['title']); ?></strong></td>
              <td>
                <?php echo report_e($ev['event_date']); ?><br>
                <small class="muted"><?php echo report_e($timeText); ?></small>
              </td>
              <td><?php echo report_e($ev['venue'] ?: '-'); ?></td>
              <td>
                <?php echo $ev['allocated_amount'] !== null ? report_e(number_format((float) $ev['allocated_amount'], 2)) : '<span class="muted">-</span>'; ?>
              </td>
              <td>
                <?php if ($repStatus): ?>
                  <span class="badge badge-<?php echo report_e($repStatus); ?>"><?php echo report_e($repStatus); ?></span>
                <?php else: ?>
                  <span class="muted">Not Submitted</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!$ev['report_id']): ?>
                  <a class="btn btn-primary btn-sm" href="submit_report.php?event_id=<?php echo (int) $ev['event_id']; ?>">
                    Submit Report
                  </a>
                <?php elseif ($repStatus === 'Draft'): ?>
                  <a class="btn btn-primary btn-sm" href="submit_report.php?event_id=<?php echo (int) $ev['event_id']; ?>">
                    Continue Draft
                  </a>
                  <a class="btn btn-sm" href="my_reports.php?report_id=<?php echo (int) $ev['report_id']; ?>">
                    View
                  </a>
                <?php elseif ($repStatus === 'Declined'): ?>
                  <a class="btn btn-primary btn-sm" href="submit_report.php?event_id=<?php echo (int) $ev['event_id']; ?>">
                    Edit &amp; Resubmit
                  </a>
                  <a class="btn btn-sm" href="my_reports.php?report_id=<?php echo (int) $ev['report_id']; ?>">
                    View Feedback
                  </a>
                <?php else: ?>
                  <a class="btn btn-sm" href="my_reports.php?report_id=<?php echo (int) $ev['report_id']; ?>">
                    View Report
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

<?php if (!empty($ineligibleEvents)): ?>
  <div class="card">
    <h2>Ineligible Events (Cannot Submit Report Yet)</h2>
    <p class="muted">Pending, rejected, or upcoming future events are locked until approved and completed.</p>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Event Name</th>
            <th>Date</th>
            <th>Event Status</th>
            <th>Reason Ineligible</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($ineligibleEvents as $ev): ?>
            <tr>
              <td><?php echo report_e($ev['title']); ?></td>
              <td><?php echo report_e($ev['event_date']); ?></td>
              <td>
                <span class="badge badge-<?php echo report_e($ev['status']); ?>">
                  <?php echo report_e($ev['status']); ?>
                </span>
              </td>
              <td><?php echo report_e($ev['eligibility_reason']); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php
report_render_footer();
