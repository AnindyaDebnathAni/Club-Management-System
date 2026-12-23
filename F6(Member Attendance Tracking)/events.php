<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/attendance_guard.php';
require_once __DIR__ . '/attendance_lib.php';

$user = att_require_club_member();
$clubId = (int) $user['club_id'];

$sql = "SELECT e.event_id, e.title, e.event_date, e.start_time, e.end_time, e.venue, e.status,
               (SELECT COUNT(*) FROM Attendance a WHERE a.event_id = e.event_id) AS attendee_count
        FROM Event e
        WHERE e.club_id = ?
        ORDER BY e.event_date DESC, e.event_id DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $clubId);
$stmt->execute();
$allEvents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$eligible = [];
$ineligible = [];

foreach ($allEvents as $ev) {
    $check = att_check_event_eligibility($ev);
    $ev['reason'] = $check['reason'];
    if ($check['eligible']) {
        $eligible[] = $ev;
    } else {
        $ineligible[] = $ev;
    }
}

att_render_header('Event Attendance', 'events');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Completed Events &mdash; Record Attendance</h1>
      <p class="muted">
        Select an <strong>Approved</strong> event that has already taken place to mark or update which club members attended.
      </p>
    </div>
    <a class="btn btn-primary" href="active_members.php">View Most Active Members</a>
  </div>

  <?php if (empty($eligible)): ?>
    <div class="alert alert-info">
      No completed approved events were found for your club yet. Once an approved event finishes, it will appear here for attendance marking.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Event</th><th>Date &amp; Time</th><th>Venue</th><th>Attendees Recorded</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($eligible as $ev): ?>
            <tr>
              <td><strong><?php echo att_e($ev['title']); ?></strong></td>
              <td>
                <?php echo att_e($ev['event_date']); ?><br>
                <span class="muted small"><?php echo att_e(($ev['start_time'] ?: '-') . ' - ' . ($ev['end_time'] ?: '-')); ?></span>
              </td>
              <td><?php echo att_e($ev['venue'] ?: '-'); ?></td>
              <td>
                <?php if ((int) $ev['attendee_count'] > 0): ?>
                  <span class="badge badge-ok">[<?php echo (int) $ev['attendee_count']; ?> present]</span>
                <?php else: ?>
                  <span class="badge badge-none">[None marked yet]</span>
                <?php endif; ?>
              </td>
              <td>
                <a class="btn btn-primary btn-sm" href="mark_attendance.php?event_id=<?php echo (int) $ev['event_id']; ?>">
                  <?php echo (int) $ev['attendee_count'] > 0 ? 'Review / Update Attendance' : 'Mark Attendance'; ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if (!empty($ineligible)): ?>
  <div class="card">
    <h2>Locked Events (Attendance Not Allowed Yet)</h2>
    <p class="muted">Future, pending, rejected, or cancelled events cannot have attendance recorded.</p>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Event</th><th>Date</th><th>Status</th><th>Reason Locked</th></tr>
        </thead>
        <tbody>
          <?php foreach ($ineligible as $ev): ?>
            <tr>
              <td><?php echo att_e($ev['title']); ?></td>
              <td><?php echo att_e($ev['event_date']); ?></td>
              <td><span class="badge badge-none">[<?php echo att_e($ev['status']); ?>]</span></td>
              <td><?php echo att_e($ev['reason']); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>
<?php
att_render_footer();
