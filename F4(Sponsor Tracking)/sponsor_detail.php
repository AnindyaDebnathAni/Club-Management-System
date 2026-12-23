<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/sponsor_guard.php';
require_once __DIR__ . '/sponsor_lib.php';

$user = sp_require_club_member();
$clubId = (int) $user['club_id'];
$sponsorId = isset($_GET['sponsor_id']) ? (int) $_GET['sponsor_id'] : (isset($_POST['sponsor_id']) ? (int) $_POST['sponsor_id'] : 0);

if ($sponsorId <= 0) {
    sp_render_error_page(400, 'Invalid Sponsor ID', 'Please select a valid sponsor from your club list.', 'sponsors.php', 'Back to Sponsors');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sp_verify_csrf($_POST['csrf_token'] ?? null)) {
        sp_set_flash('error', 'Security token verification failed. Please try again.');
        header('Location: sponsor_detail.php?sponsor_id=' . $sponsorId);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add_link') {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $res = sp_add_event_link($conn, $user, $sponsorId, $eventId);
        sp_set_flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Event linked to sponsor.' : $res['error']);
        header('Location: sponsor_detail.php?sponsor_id=' . $sponsorId);
        exit;
    } elseif ($action === 'remove_link') {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $res = sp_remove_event_link($conn, $user, $sponsorId, $eventId);
        sp_set_flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Event unlinked. Both the sponsor and event remain intact.' : $res['error']);
        header('Location: sponsor_detail.php?sponsor_id=' . $sponsorId);
        exit;
    } elseif ($action === 'delete_sponsor') {
        $res = sp_delete_sponsor($conn, $user, $sponsorId);
        if ($res['ok']) {
            sp_set_flash('success', 'Sponsor removed. Linked event records were not affected.');
            header('Location: sponsors.php');
            exit;
        }
        sp_set_flash('error', $res['error']);
        header('Location: sponsor_detail.php?sponsor_id=' . $sponsorId);
        exit;
    }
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
    sp_render_error_page(404, 'Sponsor Not Found', 'The requested sponsor record does not exist.', 'sponsors.php', 'Back to Sponsors');
}
if ((int) $sponsor['club_id'] !== $clubId) {
    sp_render_error_page(403, '403 - Access Denied', 'You cannot view another club\'s sponsor details.', 'sponsors.php', 'Back to Sponsors');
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

// Available own-club events not yet linked to this sponsor
$availStmt = $conn->prepare(
    'SELECT e.event_id, e.title, e.event_date, e.status
     FROM Event e
     WHERE e.club_id = ?
       AND NOT EXISTS (
         SELECT 1 FROM Event_Sponsor es WHERE es.event_id = e.event_id AND es.sponsor_id = ?
       )
     ORDER BY e.event_date DESC, e.event_id DESC'
);
$availStmt->bind_param('ii', $clubId, $sponsorId);
$availStmt->execute();
$unlinkedEvents = $availStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$availStmt->close();

$safeUrl = sp_safe_url($sponsor['website_url'] ?? null);

sp_render_header($sponsor['sponsor_name'], 'sponsors');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1><?php echo sp_e($sponsor['sponsor_name']); ?></h1>
      <p class="muted" style="margin-bottom:0;"><?php echo sp_e($sponsor['club_name']); ?> &middot; External Sponsor Record #<?php echo $sponsorId; ?></p>
    </div>
    <div class="actions-row" style="margin-top:0;">
      <a class="btn btn-primary" href="sponsor_form.php?sponsor_id=<?php echo $sponsorId; ?>">Edit Sponsor</a>
      <a class="btn" href="sponsors.php">&larr; Back to List</a>
    </div>
  </div>

  <div class="meta-grid">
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
    <div class="meta-box"><strong>Created By</strong><div><?php echo sp_e($sponsor['creator_name'] ?: '-'); ?><br><span class="muted small"><?php echo sp_e($sponsor['created_at']); ?></span></div></div>
    <div class="meta-box"><strong>Last Updated</strong><div><?php echo sp_e($sponsor['updater_name'] ?: '-'); ?><br><span class="muted small"><?php echo sp_e($sponsor['updated_at']); ?></span></div></div>
  </div>

  <h3>Sponsorship Coverage</h3>
  <div class="text-block"><?php echo sp_e($sponsor['sponsorship_coverage']); ?></div>

  <h3>Notes</h3>
  <div class="text-block"><?php echo !empty($sponsor['notes']) ? sp_e($sponsor['notes']) : 'No additional notes.'; ?></div>
</div>

<div class="card">
  <h2>Linked Events (<?php echo count($linkedEvents); ?>)</h2>
  <p class="muted">Removing an event link only removes the connection &mdash; neither this sponsor nor the event will be deleted.</p>

  <?php if (empty($linkedEvents)): ?>
    <div class="alert alert-info">This sponsor is not linked to any events yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Event</th><th>Date</th><th>Venue</th><th>Status</th><th>Linked At</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($linkedEvents as $ev): ?>
            <tr>
              <td><strong><?php echo sp_e($ev['title']); ?></strong></td>
              <td><?php echo sp_e($ev['event_date']); ?></td>
              <td><?php echo sp_e($ev['venue'] ?: '-'); ?></td>
              <td><span class="badge badge-ok">[<?php echo sp_e($ev['status']); ?>]</span></td>
              <td class="small"><?php echo sp_e($ev['linked_at']); ?></td>
              <td>
                <div class="actions-row" style="margin-top:0;">
                  <a class="btn btn-sm" href="event_sponsors.php?event_id=<?php echo (int) $ev['event_id']; ?>">All Event Sponsors</a>
                  <form method="POST" class="inline-form"
                        data-confirm="Unlink '<?php echo sp_e($ev['title']); ?>' from this sponsor? Neither record will be deleted.">
                    <input type="hidden" name="csrf_token" value="<?php echo sp_e(sp_csrf_token()); ?>">
                    <input type="hidden" name="action" value="remove_link">
                    <input type="hidden" name="sponsor_id" value="<?php echo $sponsorId; ?>">
                    <input type="hidden" name="event_id" value="<?php echo (int) $ev['event_id']; ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Unlink</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if (!empty($unlinkedEvents)): ?>
    <form method="POST" class="filter-grid" style="margin-top:16px; padding-top:14px; border-top:1px solid #e2e8f0;">
      <input type="hidden" name="csrf_token" value="<?php echo sp_e(sp_csrf_token()); ?>">
      <input type="hidden" name="action" value="add_link">
      <input type="hidden" name="sponsor_id" value="<?php echo $sponsorId; ?>">
      <div>
        <label for="add_event_id">Link Another Club Event</label>
        <select id="add_event_id" name="event_id" required>
          <option value="">-- Select Event --</option>
          <?php foreach ($unlinkedEvents as $ue): ?>
            <option value="<?php echo (int) $ue['event_id']; ?>">
              <?php echo sp_e($ue['title'] . ' (' . $ue['event_date'] . ' · ' . $ue['status'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <button type="submit" class="btn btn-primary">+ Link Event</button>
      </div>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Remove Sponsor</h2>
  <p class="muted">Deleting this sponsor removes only the sponsor record and its event links. Events are preserved untouched.</p>
  <form method="POST" data-confirm="Permanently remove sponsor '<?php echo sp_e($sponsor['sponsor_name']); ?>'? Events will NOT be deleted.">
    <input type="hidden" name="csrf_token" value="<?php echo sp_e(sp_csrf_token()); ?>">
    <input type="hidden" name="action" value="delete_sponsor">
    <input type="hidden" name="sponsor_id" value="<?php echo $sponsorId; ?>">
    <button type="submit" class="btn btn-danger">Delete Sponsor</button>
  </form>
</div>

<script src="assets/sponsor.js"></script>
<?php
sp_render_footer();
