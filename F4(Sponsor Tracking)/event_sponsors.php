<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/sponsor_guard.php';

$user = sp_require_login();
$isOca = sp_is_oca($user);
$clubId = (int) ($user['club_id'] ?? 0);
$selectedEventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;

if ($isOca) {
    $evRes = $conn->query('SELECT e.event_id, e.title, e.event_date, e.status, c.club_name FROM Event e INNER JOIN Club c ON c.club_id = e.club_id ORDER BY e.event_date DESC, e.event_id DESC');
    $events = $evRes ? $evRes->fetch_all(MYSQLI_ASSOC) : [];
} else {
    $evStmt = $conn->prepare('SELECT e.event_id, e.title, e.event_date, e.status, c.club_name FROM Event e INNER JOIN Club c ON c.club_id = e.club_id WHERE e.club_id = ? ORDER BY e.event_date DESC, e.event_id DESC');
    $evStmt->bind_param('i', $clubId);
    $evStmt->execute();
    $events = $evStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $evStmt->close();
}

$selectedEvent = null;
$sponsors = [];
$accessError = '';

if ($selectedEventId > 0) {
    $chk = $conn->prepare('SELECT e.*, c.club_name FROM Event e INNER JOIN Club c ON c.club_id = e.club_id WHERE e.event_id = ? LIMIT 1');
    $chk->bind_param('i', $selectedEventId);
    $chk->execute();
    $candidate = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$candidate) {
        $accessError = 'Selected event was not found.';
    } elseif (!$isOca && (int) $candidate['club_id'] !== $clubId) {
        http_response_code(403);
        $accessError = '403 - Access Denied: You can only view sponsors linked to your own club\'s events.';
    } else {
        $selectedEvent = $candidate;
        $spStmt = $conn->prepare(
            'SELECT s.*, es.linked_at
             FROM Event_Sponsor es
             INNER JOIN Sponsor s ON s.sponsor_id = es.sponsor_id
             WHERE es.event_id = ?
             ORDER BY s.sponsor_name ASC'
        );
        $spStmt->bind_param('i', $selectedEventId);
        $spStmt->execute();
        $sponsors = $spStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $spStmt->close();
    }
}

sp_render_header('Sponsors by Event', 'events');
?>
<div class="card">
  <h1>Sponsors Linked to an Event</h1>
  <p class="muted">Select an event to inspect every external sponsor linked to it (many-to-many view).</p>

  <form method="GET" class="filter-grid">
    <div>
      <label for="event_id">Choose Event</label>
      <select id="event_id" name="event_id" required>
        <option value="0">-- Select an Event --</option>
        <?php foreach ($events as $ev): ?>
          <option value="<?php echo (int) $ev['event_id']; ?>" <?php echo $selectedEventId === (int) $ev['event_id'] ? 'selected' : ''; ?>>
            <?php echo sp_e(($isOca ? $ev['club_name'] . ' — ' : '') . $ev['title'] . ' (' . $ev['event_date'] . ')'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">Show Sponsors</button>
    </div>
  </form>
</div>

<?php if ($accessError !== ''): ?>
  <div class="alert alert-error" role="alert"><?php echo sp_e($accessError); ?></div>
<?php elseif ($selectedEvent !== null): ?>
  <div class="card">
    <h2><?php echo sp_e($selectedEvent['title']); ?> (<?php echo count($sponsors); ?> sponsor(s))</h2>
    <p class="muted">
      <?php echo sp_e($selectedEvent['club_name']); ?> &middot; Date: <?php echo sp_e($selectedEvent['event_date']); ?> &middot;
      Venue: <?php echo sp_e($selectedEvent['venue'] ?: '-'); ?> &middot; Status: [<?php echo sp_e($selectedEvent['status']); ?>]
    </p>

    <?php if (empty($sponsors)): ?>
      <div class="alert alert-info">No sponsors are linked to this event yet.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Sponsor Name</th><th>Contact</th><th>Sponsorship Coverage</th><th>Linked At</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($sponsors as $s): ?>
              <tr>
                <td><strong><?php echo sp_e($s['sponsor_name']); ?></strong></td>
                <td class="small">
                  <?php echo sp_e($s['contact_person'] ?: '-'); ?><br>
                  <?php echo sp_e($s['contact_email'] ?: ''); ?>
                  <?php echo !empty($s['contact_phone']) ? ' · ' . sp_e($s['contact_phone']) : ''; ?>
                </td>
                <td><?php echo sp_e($s['sponsorship_coverage']); ?></td>
                <td class="small"><?php echo sp_e($s['linked_at']); ?></td>
                <td>
                  <a class="btn btn-sm" href="<?php echo $isOca ? 'oca_sponsor_detail.php' : 'sponsor_detail.php'; ?>?sponsor_id=<?php echo (int) $s['sponsor_id']; ?>">
                    View Sponsor
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php
sp_render_footer();
