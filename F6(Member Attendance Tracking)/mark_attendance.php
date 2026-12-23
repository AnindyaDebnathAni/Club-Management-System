<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/attendance_guard.php';
require_once __DIR__ . '/attendance_lib.php';

$user = att_require_club_member();
$clubId = (int) $user['club_id'];
$eventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : (isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0);

if ($eventId <= 0) {
    att_render_error_page(400, 'Invalid Event ID', 'Please select a completed event from your club list.', 'events.php', 'Back to Events');
}

$evStmt = $conn->prepare('SELECT e.*, c.club_name FROM Event e INNER JOIN Club c ON c.club_id = e.club_id WHERE e.event_id = ? LIMIT 1');
$evStmt->bind_param('i', $eventId);
$evStmt->execute();
$event = $evStmt->get_result()->fetch_assoc();
$evStmt->close();

if (!$event) {
    att_render_error_page(404, 'Event Not Found', 'The requested event does not exist.', 'events.php', 'Back to Events');
}
if ((int) $event['club_id'] !== $clubId) {
    att_render_error_page(403, '403 - Access Denied', 'You can only manage attendance for your own club\'s events.', 'events.php', 'Back to Events');
}

$elig = att_check_event_eligibility($event);
if (!$elig['eligible']) {
    att_render_error_page(409, 'Event Not Eligible', $elig['reason'], 'events.php', 'Back to Events');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!att_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh and try again.';
    } else {
        $selectedRaw = isset($_POST['member_ids']) && is_array($_POST['member_ids']) ? $_POST['member_ids'] : [];
        $result = att_save_event_attendance($conn, $user, $eventId, $selectedRaw);
        if ($result['ok']) {
            att_set_flash('success', 'Attendance saved! ' . $result['saved_count'] . ' member(s) marked present.');
            header('Location: mark_attendance.php?event_id=' . $eventId);
            exit;
        }
        $errors[] = $result['error'];
    }
}

$clubMembers = att_get_club_members($conn, $clubId);
$presentIds = att_get_event_attendee_ids($conn, $eventId);
$presentDetails = att_get_event_attendees_detailed($conn, $eventId);

att_render_header('Mark Attendance - ' . $event['title'], 'events');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Mark Attendance: <?php echo att_e($event['title']); ?></h1>
      <p class="muted">
        <?php echo att_e($event['club_name']); ?> &middot; Date: <?php echo att_e($event['event_date']); ?> &middot;
        Venue: <?php echo att_e($event['venue'] ?: '-'); ?> &middot; Status: [<?php echo att_e($event['status']); ?>]
      </p>
    </div>
    <a class="btn" href="events.php">&larr; Back to Events</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <?php foreach ($errors as $err): ?>
        <div><?php echo att_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($clubMembers)): ?>
    <div class="alert alert-info">
      No club members (<code>role = 'CLUB_MEMBER'</code>) are currently assigned to your club in the <code>Person</code> table.
    </div>
  <?php else: ?>
    <form method="POST" id="attendanceForm"
          data-confirm="Save attendance for this event? Submitting replaces the current list with the checked members.">
      <input type="hidden" name="csrf_token" value="<?php echo att_e(att_csrf_token()); ?>">
      <input type="hidden" name="event_id" value="<?php echo $eventId; ?>">

      <div class="toolbar">
        <div>
          <strong>Selected: <span id="selectedCount"><?php echo count($presentIds); ?></span> / <?php echo count($clubMembers); ?> member(s)</strong>
        </div>
        <div class="actions-row" style="margin-top:0;">
          <button type="button" id="selectAllBtn" class="btn btn-sm">Select All</button>
          <button type="button" id="clearAllBtn" class="btn btn-sm">Clear All</button>
        </div>
      </div>

      <div class="member-list">
        <?php foreach ($clubMembers as $m): ?>
          <?php $pid = (int) $m['person_id']; ?>
          <label class="member-row">
            <input type="checkbox" class="member-cb" name="member_ids[]" value="<?php echo $pid; ?>"
                   <?php echo in_array($pid, $presentIds, true) ? 'checked' : ''; ?>>
            <span>
              <strong><?php echo att_e($m['full_name']); ?></strong>
              <span class="muted small">
                (<?php echo att_e($m['username']); ?><?php echo !empty($m['email']) ? ' &middot; ' . att_e($m['email']) : ''; ?>)
              </span>
            </span>
          </label>
        <?php endforeach; ?>
      </div>

      <div class="actions-row">
        <button type="submit" class="btn btn-primary">Save Attendance</button>
        <a class="btn" href="active_members.php">View Attendance Counts &amp; Leaderboard</a>
      </div>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Currently Recorded Attendees (<?php echo count($presentDetails); ?>)</h2>
  <?php if (empty($presentDetails)): ?>
    <p class="muted">No attendance has been saved for this event yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Member Name</th><th>Email</th><th>Marked At</th><th>Marked By</th></tr>
        </thead>
        <tbody>
          <?php foreach ($presentDetails as $d): ?>
            <tr>
              <td><strong><?php echo att_e($d['full_name']); ?></strong></td>
              <td><?php echo att_e($d['email'] ?: '-'); ?></td>
              <td class="small"><?php echo att_e($d['marked_at']); ?></td>
              <td class="small"><?php echo att_e($d['marked_by_name'] ?: '-'); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script src="assets/attendance.js"></script>
<?php
att_render_footer();
