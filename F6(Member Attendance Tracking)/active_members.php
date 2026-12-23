<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/attendance_guard.php';
require_once __DIR__ . '/attendance_lib.php';

$user = att_require_club_member();
$clubId = (int) $user['club_id'];

$allMemberCounts = att_get_member_counts($conn, $clubId);
$mostActive = att_get_most_active_members($allMemberCounts);

$evCntStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Event WHERE club_id = ? AND LOWER(TRIM(status)) = 'approved' AND event_date <= CURDATE()");
$evCntStmt->bind_param('i', $clubId);
$evCntStmt->execute();
$completedEventsCount = (int) ($evCntStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$evCntStmt->close();

att_render_header('Most Active Members & Counts', 'active');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Most Active Members &mdash; <?php echo att_e($user['club_name']); ?></h1>
      <p class="muted">
        Calculated live from <code>Attendance</code> using SQL <code>COUNT(a.event_id)</code> and <code>GROUP BY</code> (no manually stored counters).
        Ties share the same rank; alphabetical name breaks display order fairly.
      </p>
    </div>
    <a class="btn btn-primary" href="events.php">Mark Event Attendance</a>
  </div>

  <div class="meta-grid">
    <div class="meta-box"><strong>Total Club Members</strong><div class="val"><?php echo count($allMemberCounts); ?></div></div>
    <div class="meta-box"><strong>Active Attendees (&ge;1 event)</strong><div class="val"><?php echo count($mostActive); ?></div></div>
    <div class="meta-box"><strong>Completed Approved Events</strong><div class="val"><?php echo $completedEventsCount; ?></div></div>
  </div>

  <h2>Most Active Members Leaderboard</h2>
  <?php if (empty($mostActive)): ?>
    <div class="alert alert-info">
      No attendance records have been recorded for your club yet. Once you mark attendance on completed events, the most active members will appear here.
    </div>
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
              <td><span class="badge badge-ok"><?php echo (int) $m['attendance_count']; ?> event(s)</span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>All Club Member Attendance Counts (Including 0 Attendance)</h2>
  <p class="muted">Uses a <code>LEFT JOIN</code> from <code>Person</code> to <code>Attendance</code> so members who have not attended any event yet still appear with count <code>0</code>.</p>

  <?php if (empty($allMemberCounts)): ?>
    <div class="alert alert-info">No club members found for your club.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Rank</th><th>Member Name</th><th>Email</th><th>Total Events Attended</th></tr>
        </thead>
        <tbody>
          <?php foreach ($allMemberCounts as $m): ?>
            <tr>
              <td>#<?php echo (int) $m['rank']; ?></td>
              <td><?php echo att_e($m['full_name']); ?></td>
              <td><?php echo att_e($m['email'] ?: '-'); ?></td>
              <td>
                <?php if ((int) $m['attendance_count'] === 0): ?>
                  <span class="badge badge-none">0</span>
                <?php else: ?>
                  <strong><?php echo (int) $m['attendance_count']; ?></strong>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
att_render_footer();
