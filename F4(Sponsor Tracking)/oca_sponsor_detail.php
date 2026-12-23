<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/sponsor_guard.php';

$user = sp_require_oca();
$sponsorId = isset($_GET['sponsor_id']) ? (int) $_GET['sponsor_id'] : 0;

if ($sponsorId <= 0) {
    sp_render_error_page(400, 'Invalid Sponsor ID', 'Please select a sponsor from the OCA Sponsor Overview.', 'oca_sponsors.php', 'Back to Overview');
}

$stmt = $conn->prepare(
    'SELECT s.*, c.club_name, cr.full_name AS creator_name, up.full_name AS updater_name
     FROM Sponsor s
     INNER JOIN Club c ON c.club_id = s.club_id
     LEFT JOIN Person cr ON cr.person_id = s.created_by
     LEFT JOIN Person up ON up.person_id = s.updated_by
     WHERE s.sponsor_id = ?
     LIMIT 1'
);
$stmt->bind_param('i', $sponsorId);
$stmt->execute();
$sponsor = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$sponsor) {
    sp_render_error_page(404, 'Sponsor Not Found', 'The requested sponsor record does not exist.', 'oca_sponsors.php', 'Back to Overview');
}

$lnkStmt = $conn->prepare(
    'SELECT e.event_id, e.title, e.event_date, e.venue, e.status, es.linked_at
     FROM Event_Sponsor es
     INNER JOIN Event e ON e.event_id = es.event_id
     WHERE es.sponsor_id = ?
     ORDER BY e.event_date DESC, e.event_id DESC'
);
$lnkStmt->bind_param('i', $sponsorId);
$lnkStmt->execute();
$linkedEvents = $lnkStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$lnkStmt->close();

$safeUrl = sp_safe_url($sponsor['website_url'] ?? null);

sp_render_header('OCA View Sponsor', 'oca');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1><?php echo sp_e($sponsor['sponsor_name']); ?></h1>
      <p class="muted"><?php echo sp_e($sponsor['club_name']); ?> &middot; Read-Only OCA View (#<?php echo $sponsorId; ?>)</p>
    </div>
    <a class="btn" href="oca_sponsors.php">&larr; Back to All Sponsors</a>
  </div>

  <div class="meta-grid">
    <div class="meta-box"><strong>Club</strong><div><?php echo sp_e($sponsor['club_name']); ?></div></div>
    <div class="meta-box"><strong>Contact Person</strong><div><?php echo sp_e($sponsor['contact_person'] ?: 'Not provided'); ?></div></div>
    <div class="meta-box"><strong>Email</strong><div><?php echo sp_e($sponsor['contact_email'] ?: 'Not provided'); ?></div></div>
    <div class="meta-box"><strong>Phone</strong><div><?php echo sp_e($sponsor['contact_phone'] ?: 'Not provided'); ?></div></div>
    <div class="meta-box">
      <strong>Website</strong>
      <div>
        <?php if ($safeUrl !== null): ?>
          <a href="<?php echo sp_e($safeUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo sp_e($safeUrl); ?></a>
        <?php else: ?>
          Not provided
        <?php endif; ?>
      </div>
    </div>
    <div class="meta-box"><strong>Last Updated</strong><div><?php echo sp_e($sponsor['updater_name'] ?: '-'); ?><br><span class="muted small"><?php echo sp_e($sponsor['updated_at']); ?></span></div></div>
  </div>

  <h3>Sponsorship Coverage</h3>
  <div class="text-block"><?php echo sp_e($sponsor['sponsorship_coverage']); ?></div>

  <h3>Notes</h3>
  <div class="text-block"><?php echo !empty($sponsor['notes']) ? sp_e($sponsor['notes']) : 'No additional notes.'; ?></div>
</div>

<div class="card">
  <h2>Linked Events (<?php echo count($linkedEvents); ?>)</h2>
  <?php if (empty($linkedEvents)): ?>
    <div class="alert alert-info">Not linked to any events yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Event</th><th>Date</th><th>Venue</th><th>Status</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($linkedEvents as $ev): ?>
            <tr>
              <td><strong><?php echo sp_e($ev['title']); ?></strong></td>
              <td><?php echo sp_e($ev['event_date']); ?></td>
              <td><?php echo sp_e($ev['venue'] ?: '-'); ?></td>
              <td>[<?php echo sp_e($ev['status']); ?>]</td>
              <td><a class="btn btn-sm" href="event_sponsors.php?event_id=<?php echo (int) $ev['event_id']; ?>">All Event Sponsors</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
sp_render_footer();
