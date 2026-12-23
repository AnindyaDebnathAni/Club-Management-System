<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/attendance_guard.php';
require_once __DIR__ . '/attendance_lib.php';

$user = att_require_oca();

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$clubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$selectedClubId = isset($_GET['club_id']) ? (int) $_GET['club_id'] : ((int) ($clubs[0]['club_id'] ?? 0));
$selectedClubName = '';
foreach ($clubs as $c) {
    if ((int) $c['club_id'] === $selectedClubId) {
        $selectedClubName = (string) $c['club_name'];
        break;
    }
}

$memberCounts = [];
$mostActive = [];
$events = [];

if ($selectedClubId > 0 && $selectedClubName !== '') {
    $memberCounts = att_get_member_counts($conn, $selectedClubId);
    $mostActive = att_get_most_active_members($memberCounts);

    $evStmt = $conn->prepare(
        "SELECT e.event_id, e.title, e.event_date, e.status,
                (SELECT COUNT(*) FROM Attendance a WHERE a.event_id = e.event_id) AS attendee_count
         FROM Event e
         WHERE e.club_id = ? AND LOWER(TRIM(e.status)) = 'approved' AND e.event_date <= CURDATE()
         ORDER BY e.event_date DESC, e.event_id DESC"
    );
    $evStmt->bind_param('i', $selectedClubId);
    $evStmt->execute();
    $events = $evStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $evStmt->close();
}

att_render_header('OCA Club Attendance Oversight', 'oca');
?>
<div class="card">
  <h1>Club Member Attendance (OCA Read-Only View)</h1>
  <p class="muted">Inspect attendance counts, most active members, and event turnout per club.</p>

  <form method="GET" class="filter-grid">
    <div>
      <label for="club_id">Select Club</label>
      <select id="club_id" name="club_id">
        <?php foreach ($clubs as $c): ?>
          <option value="<?php echo (int) $c['club_id']; ?>" <?php echo $selectedClubId === (int) $c['club_id'] ? 'selected' : ''; ?>>
            <?php echo att_e($c['club_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">View Club</button>
    </div>
  </form>
</div>

<?php if ($selectedClubName !== ''): ?>
  <div class="card">
    <h2>Most Active Members &mdash; <?php echo att_e($selectedClubName); ?></h2>
    <?php if (empty($mostActive)): ?>
      <div class="alert alert-info">No attendance recorded for this club yet.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Rank</th><th>Member Name</th><th>Email</th><th>Events Attended</th></tr>
          </thead>
          <tbody>
            <?php foreach ($mostActive as $m): ?>
              <tr>
                <td><strong>#<?php echo (int) $m['rank']; ?></strong></td>
                <td><strong><?php echo att_e($m['full_name']); ?></strong></td>
                <td><?php echo att_e($m['email'] ?: '-'); ?></td>
                <td><?php echo (int) $m['attendance_count']; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <h3 style="margin-top:20px;">All Members (Including 0 Attendance)</h3>
    <?php if (empty($memberCounts)): ?>
      <p class="muted">No members found in this club.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Rank</th><th>Member Name</th><th>Email</th><th>Events Attended</th></tr>
          </thead>
          <tbody>
            <?php foreach ($memberCounts as $m): ?>
              <tr>
                <td>#<?php echo (int) $m['rank']; ?></td>
                <td><?php echo att_e($m['full_name']); ?></td>
                <td><?php echo att_e($m['email'] ?: '-'); ?></td>
                <td><?php echo (int) $m['attendance_count']; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Completed Approved Events &mdash; <?php echo att_e($selectedClubName); ?></h2>
    <?php if (empty($events)): ?>
      <div class="alert alert-info">No completed approved events found for this club.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Event</th><th>Date</th><th>Recorded Attendees</th></tr>
          </thead>
          <tbody>
            <?php foreach ($events as $ev): ?>
              <tr>
                <td><strong><?php echo att_e($ev['title']); ?></strong></td>
                <td><?php echo att_e($ev['event_date']); ?></td>
                <td><?php echo (int) $ev['attendee_count']; ?> member(s)</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php
att_render_footer();
