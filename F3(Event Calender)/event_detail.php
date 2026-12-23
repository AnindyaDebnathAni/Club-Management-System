<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/calendar_guard.php';
require_once __DIR__ . '/calendar_lib.php';

$user = cal_require_page_login();

$eventIdRaw = $_GET['event_id'] ?? '';
$eventId = filter_var($eventIdRaw, FILTER_VALIDATE_INT);
if ($eventId === false || $eventId <= 0) {
    cal_render_error_page(400, 'Invalid Event ID', 'Please select a valid event from the calendar.', 'calendar.php', 'Back to Event Calendar');
}

$result = cal_fetch_event_detail($conn, $user, (int) $eventId);
if (!$result['ok']) {
    cal_render_error_page((int) ($result['code'] ?? 400), 'Unable to View Event', $result['error'], 'calendar.php', 'Back to Event Calendar');
}

$ev = $result['event'];
$isOca = cal_is_oca($user);
$backMonth = (int) date('n', strtotime((string) $ev['event_date']));
$backYear = (int) date('Y', strtotime((string) $ev['event_date']));

cal_render_header($ev['title'], 'calendar');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1><?php echo cal_e($ev['title']); ?></h1>
      <p class="muted" style="margin-bottom:0;">
        Organised by <strong><?php echo cal_e($ev['club_name']); ?></strong>
      </p>
    </div>
    <a class="btn" href="calendar.php?month=<?php echo $backMonth; ?>&year=<?php echo $backYear; ?>">&larr; Back to Calendar</a>
  </div>

  <?php if ($ev['clash_status'] === 'clash'): ?>
    <div class="alert alert-error" role="alert">
      <strong>ADVISORY VENUE / TIME CLASH WARNING:</strong>
      This event overlaps in time at the same venue with <?php echo count($ev['venue_clashes']); ?> other relevant event(s).
      This warning is advisory only and does not automatically modify, approve, or reject any event.
    </div>
  <?php elseif ($ev['clash_status'] === 'incomplete'): ?>
    <div class="alert alert-warning" role="alert">
      <strong>CLASH CHECK INCOMPLETE:</strong> <?php echo cal_e($ev['completeness_issue']); ?>
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box">
      <strong>Proposal / Event Status</strong>
      <div><span class="badge badge-<?php echo cal_e($ev['status']); ?>">[<?php echo cal_e($ev['status']); ?>]</span></div>
    </div>
    <div class="meta-box"><strong>Date</strong><div><?php echo cal_e($ev['event_date']); ?></div></div>
    <div class="meta-box"><strong>Time</strong><div><?php echo cal_e($ev['time_display']); ?></div></div>
    <div class="meta-box"><strong>Venue</strong><div><?php echo cal_e($ev['venue_display']); ?></div></div>
    <div class="meta-box"><strong>Organising Club</strong><div><?php echo cal_e($ev['club_name']); ?></div></div>
    <div class="meta-box"><strong>Event ID</strong><div>#<?php echo (int) $ev['event_id']; ?></div></div>
  </div>

  <h3>Description</h3>
  <div class="text-block"><?php echo !empty($ev['description']) ? cal_e($ev['description']) : 'No description provided.'; ?></div>

  <?php if (!empty($ev['venue_clashes'])): ?>
    <h3>Same-Venue Conflicting Events (Advisory)</h3>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Event</th><th>Organising Club</th><th>Date</th><th>Time</th><th>Venue</th><th>Status</th><th>View</th></tr>
        </thead>
        <tbody>
          <?php foreach ($ev['venue_clashes'] as $c): ?>
            <tr>
              <td><strong><?php echo cal_e($c['title']); ?></strong></td>
              <td><?php echo cal_e($c['club_name']); ?></td>
              <td><?php echo cal_e($c['event_date']); ?></td>
              <td><?php echo cal_e($c['time_display']); ?></td>
              <td><?php echo cal_e($c['venue']); ?></td>
              <td><span class="badge badge-<?php echo cal_e($c['status']); ?>">[<?php echo cal_e($c['status']); ?>]</span></td>
              <td><a class="btn btn-sm" href="event_detail.php?event_id=<?php echo (int) $c['event_id']; ?>">Details</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if (!empty($ev['other_venue_overlaps'])): ?>
    <h3>Separate Notice: Overlapping Times at Different Venues</h3>
    <p class="muted small">These events happen at the same time in <em>different</em> venues, so they are NOT same-venue clashes.</p>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Event</th><th>Organising Club</th><th>Date</th><th>Time</th><th>Venue</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($ev['other_venue_overlaps'] as $o): ?>
            <tr>
              <td><a href="event_detail.php?event_id=<?php echo (int) $o['event_id']; ?>"><?php echo cal_e($o['title']); ?></a></td>
              <td><?php echo cal_e($o['club_name']); ?></td>
              <td><?php echo cal_e($o['event_date']); ?></td>
              <td><?php echo cal_e($o['time_display']); ?></td>
              <td><?php echo cal_e($o['venue']); ?></td>
              <td><span class="badge badge-<?php echo cal_e($o['status']); ?>">[<?php echo cal_e($o['status']); ?>]</span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($isOca && $ev['status'] === 'Pending'): ?>
    <div class="actions-row" style="margin-top:18px;">
      <a class="btn btn-primary" href="../portal/event_oca.php">Review in OCA Event Proposals</a>
    </div>
  <?php endif; ?>
</div>
<?php
cal_render_footer();
