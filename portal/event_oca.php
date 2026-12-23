<?php
declare(strict_types=1);

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../portal_auth.php';

$user = portal_require_oca('../login.php', '../index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!portal_verify_csrf($_POST['csrf_token'] ?? null)) {
        portal_set_flash('error', 'Security check failed.');
    } else {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        $note = trim((string) ($_POST['oca_note'] ?? ''));

        if ($eventId > 0 && in_array($action, ['Approved', 'Rejected'], true)) {
            $stmt = $conn->prepare('UPDATE Event SET status = ?, oca_note = ? WHERE event_id = ?');
            $stmt->bind_param('ssi', $action, $note, $eventId);
            $stmt->execute();
            $stmt->close();
            portal_set_flash('success', "Event #{$eventId} marked as {$action}.");
        } else {
            portal_set_flash('error', 'Invalid action.');
        }
    }
    header('Location: event_oca.php');
    exit;
}

$res = $conn->query('SELECT e.*, c.club_name FROM Event e INNER JOIN Club c ON c.club_id = e.club_id ORDER BY CASE WHEN LOWER(TRIM(e.status)) = \'pending\' THEN 0 ELSE 1 END, e.event_date ASC, e.event_id DESC');
$rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

// Clash detection among non-rejected events
$byDate = [];
foreach ($rows as $r) {
    if (strcasecmp($r['status'], 'Rejected') === 0) continue;
    $byDate[$r['event_date']][] = $r;
}
$conflicts = [];
foreach ($byDate as $list) {
    $n = count($list);
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $a = $list[$i]; $b = $list[$j];
            if ($a['venue'] && $b['venue'] && strcasecmp(trim($a['venue']), trim($b['venue'])) === 0 &&
                $a['start_time'] < $b['end_time'] && $b['start_time'] < $a['end_time']) {
                $conflicts[(int) $a['event_id']] = true;
                $conflicts[(int) $b['event_id']] = true;
            }
        }
    }
}

portal_render_header('OCA Event Approval', 'event_oca', '../');
?>
<div class="card">
  <h1>OCA Event Proposal Approvals</h1>
  <p class="muted">Approving an event immediately enables F2 Budget Requests, F7 Resource Booking, and (once held) F5 Post-Event Reports.</p>
</div>

<?php if (empty($rows)): ?>
  <div class="card"><p class="muted">No event proposals found.</p></div>
<?php else: ?>
  <?php foreach ($rows as $ev): ?>
    <div class="card">
      <h2 style="margin-bottom:4px;">
        <?php echo portal_e($ev['title']); ?>
        <span class="badge badge-<?php echo portal_e($ev['status']); ?>"><?php echo portal_e($ev['status']); ?></span>
      </h2>
      <?php if (isset($conflicts[(int) $ev['event_id']])): ?>
        <div class="clash-tag">VENUE / TIME CLASH DETECTED</div>
      <?php endif; ?>
      <p class="muted" style="margin-top:8px;">
        <strong>Club:</strong> <?php echo portal_e($ev['club_name']); ?> &middot;
        <strong>Date:</strong> <?php echo portal_e($ev['event_date']); ?> &middot;
        <strong>Time:</strong> <?php echo portal_e(($ev['start_time'] ?: '-') . ' - ' . ($ev['end_time'] ?: '-')); ?> &middot;
        <strong>Venue:</strong> <?php echo portal_e($ev['venue'] ?: '-'); ?>
      </p>
      <p><?php echo nl2br(portal_e($ev['description'] ?: '')); ?></p>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo portal_e(portal_csrf_token()); ?>">
        <input type="hidden" name="event_id" value="<?php echo (int) $ev['event_id']; ?>">
        <div class="form-group">
          <label>OCA Note</label>
          <textarea name="oca_note" rows="2"><?php echo portal_e($ev['oca_note'] ?? ''); ?></textarea>
        </div>
        <div class="actions-row">
          <button type="submit" name="action" value="Approved" class="btn btn-success btn-sm">Approve</button>
          <button type="submit" name="action" value="Rejected" class="btn btn-danger btn-sm">Reject</button>
        </div>
      </form>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
<?php
portal_render_footer();
