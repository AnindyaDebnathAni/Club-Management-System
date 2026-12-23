<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/sponsor_guard.php';
require_once __DIR__ . '/sponsor_lib.php';

$user = sp_require_club_member();
$clubId = (int) $user['club_id'];

$sponsorId = isset($_GET['sponsor_id']) ? (int) $_GET['sponsor_id'] : (isset($_POST['sponsor_id']) ? (int) $_POST['sponsor_id'] : 0);
$isEdit = $sponsorId > 0;
$existing = null;
$linkedEventIds = [];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM Sponsor WHERE sponsor_id = ? LIMIT 1');
    $stmt->bind_param('i', $sponsorId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        sp_render_error_page(404, 'Sponsor Not Found', 'The requested sponsor record does not exist.', 'sponsors.php', 'Back to Sponsors');
    }
    if ((int) $existing['club_id'] !== $clubId) {
        sp_render_error_page(403, '403 - Access Denied', 'You can only edit sponsor records belonging to your own club.', 'sponsors.php', 'Back to Sponsors');
    }

    $lnkStmt = $conn->prepare('SELECT event_id FROM Event_Sponsor WHERE sponsor_id = ?');
    $lnkStmt->bind_param('i', $sponsorId);
    $lnkStmt->execute();
    $res = $lnkStmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $linkedEventIds[] = (int) $r['event_id'];
    }
    $lnkStmt->close();
}

// Only show events belonging strictly to the current user's club
$evStmt = $conn->prepare('SELECT event_id, title, event_date, status FROM Event WHERE club_id = ? ORDER BY event_date DESC, event_id DESC');
$evStmt->bind_param('i', $clubId);
$evStmt->execute();
$clubEvents = $evStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$evStmt->close();

$errors = [];
$form = [
    'sponsor_name'         => $existing['sponsor_name'] ?? '',
    'contact_person'       => $existing['contact_person'] ?? '',
    'contact_email'        => $existing['contact_email'] ?? '',
    'contact_phone'        => $existing['contact_phone'] ?? '',
    'website_url'          => $existing['website_url'] ?? '',
    'sponsorship_coverage' => $existing['sponsorship_coverage'] ?? '',
    'notes'                => $existing['notes'] ?? '',
];
$selectedEvents = $linkedEventIds;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedEventsRaw = isset($_POST['event_ids']) && is_array($_POST['event_ids']) ? $_POST['event_ids'] : [];
    $selectedEvents = array_map('intval', $selectedEventsRaw);
    $syncLinksFlag = isset($_POST['sync_event_links']) && $_POST['sync_event_links'] === '1';

    $form = [
        'sponsor_name'         => trim((string) ($_POST['sponsor_name'] ?? '')),
        'contact_person'       => trim((string) ($_POST['contact_person'] ?? '')),
        'contact_email'        => trim((string) ($_POST['contact_email'] ?? '')),
        'contact_phone'        => trim((string) ($_POST['contact_phone'] ?? '')),
        'website_url'          => trim((string) ($_POST['website_url'] ?? '')),
        'sponsorship_coverage' => trim((string) ($_POST['sponsorship_coverage'] ?? '')),
        'notes'                => trim((string) ($_POST['notes'] ?? '')),
    ];

    if (!sp_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh and try again.';
    } else {
        $check = sp_validate_sponsor_input($form);
        if (!$check['ok']) {
            $errors = $check['errors'];
        } else {
            if ($isEdit) {
                $res = sp_update_sponsor($conn, $user, $sponsorId, $check['data'], $syncLinksFlag, $selectedEventsRaw);
                if ($res['ok']) {
                    sp_set_flash('success', 'Sponsor record updated successfully.');
                    header('Location: sponsor_detail.php?sponsor_id=' . $sponsorId);
                    exit;
                }
                $errors[] = $res['error'];
            } else {
                $res = sp_create_sponsor($conn, $user, $check['data'], $selectedEventsRaw);
                if ($res['ok']) {
                    sp_set_flash('success', 'Sponsor "' . $check['data']['sponsor_name'] . '" saved successfully.');
                    header('Location: sponsor_detail.php?sponsor_id=' . $res['sponsor_id']);
                    exit;
                }
                $errors[] = $res['error'];
            }
        }
    }
}

sp_render_header($isEdit ? 'Edit Sponsor' : 'Add Sponsor', $isEdit ? 'sponsors' : 'add');
?>
<div class="card" style="max-width:780px; margin:0 auto;">
  <div class="page-head">
    <div>
      <h1><?php echo $isEdit ? 'Edit Sponsor Record' : 'Add External Sponsor'; ?></h1>
      <p class="muted">
        Only the sponsor name and sponsorship coverage description are required. Coverage can describe cash or non-cash support (e.g., venue, food, materials, prizes, transport).
      </p>
    </div>
    <a class="btn" href="<?php echo $isEdit ? 'sponsor_detail.php?sponsor_id=' . $sponsorId : 'sponsors.php'; ?>">&larr; Back</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <?php foreach ($errors as $err): ?>
        <div><?php echo sp_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" id="sponsorForm">
    <input type="hidden" name="csrf_token" value="<?php echo sp_e(sp_csrf_token()); ?>">
    <input type="hidden" name="sync_event_links" value="1">
    <?php if ($isEdit): ?>
      <input type="hidden" name="sponsor_id" value="<?php echo $sponsorId; ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="sponsor_name">Sponsor / Organisation Name <span class="req">*</span></label>
      <input type="text" id="sponsor_name" name="sponsor_name" maxlength="150" required
             placeholder="e.g., Acme Tech Solutions or Alumni Supporter"
             value="<?php echo sp_e($form['sponsor_name']); ?>">
    </div>

    <div class="form-grid">
      <div class="form-group">
        <label for="contact_person">Contact Person Name (optional)</label>
        <input type="text" id="contact_person" name="contact_person" maxlength="150"
               value="<?php echo sp_e($form['contact_person']); ?>">
      </div>

      <div class="form-group">
        <label for="contact_email">Email Address (optional)</label>
        <input type="email" id="contact_email" name="contact_email" maxlength="150"
               placeholder="name@organisation.com"
               value="<?php echo sp_e($form['contact_email']); ?>">
      </div>

      <div class="form-group">
        <label for="contact_phone">Phone Number (optional)</label>
        <input type="text" id="contact_phone" name="contact_phone" maxlength="50"
               placeholder="+880 1XXX-XXXXXX"
               value="<?php echo sp_e($form['contact_phone']); ?>">
      </div>

      <div class="form-group">
        <label for="website_url">Website URL (optional, http:// or https://)</label>
        <input type="url" id="website_url" name="website_url" maxlength="255"
               placeholder="https://example.org"
               value="<?php echo sp_e($form['website_url']); ?>">
      </div>
    </div>

    <div class="form-group">
      <label for="sponsorship_coverage">Sponsorship Coverage <span class="req">*</span></label>
      <textarea id="sponsorship_coverage" name="sponsorship_coverage" maxlength="3000" required
                placeholder="Describe what the sponsor provides (e.g., refreshments for 150 participants, stage banner printing, prizes, transport, or financial contribution)."><?php echo sp_e($form['sponsorship_coverage']); ?></textarea>
    </div>

    <div class="form-group">
      <label for="notes">Additional Notes / Coordination Details (optional)</label>
      <textarea id="notes" name="notes" maxlength="3000"
                placeholder="Conditions, logo placement notes, or pickup details."><?php echo sp_e($form['notes']); ?></textarea>
    </div>

    <div class="form-group">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:6px;">
        <label style="margin:0;">Link to Your Club's Events (select one or more, or leave empty for now)</label>
        <?php if (!empty($clubEvents)): ?>
          <div class="actions-row" style="margin-top:0;">
            <button type="button" id="selectAllEventsBtn" class="btn btn-sm">Select All</button>
            <button type="button" id="clearAllEventsBtn" class="btn btn-sm">Clear All</button>
          </div>
        <?php endif; ?>
      </div>

      <?php if (empty($clubEvents)): ?>
        <div class="alert alert-info" style="margin-bottom:0;">
          Your club has no events recorded yet. You can save this sponsor now and link events later once they exist.
        </div>
      <?php else: ?>
        <div class="event-check-list">
          <?php foreach ($clubEvents as $ev): ?>
            <?php $eid = (int) $ev['event_id']; ?>
            <label class="event-check-item">
              <input type="checkbox" class="event-cb" name="event_ids[]" value="<?php echo $eid; ?>"
                     <?php echo in_array($eid, $selectedEvents, true) ? 'checked' : ''; ?>>
              <span>
                <strong><?php echo sp_e($ev['title']); ?></strong>
                <span class="muted small"> &middot; <?php echo sp_e($ev['event_date']); ?> &middot; [<?php echo sp_e($ev['status']); ?>]</span>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="actions-row">
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Save Changes' : 'Save Sponsor'; ?></button>
      <a class="btn" href="<?php echo $isEdit ? 'sponsor_detail.php?sponsor_id=' . $sponsorId : 'sponsors.php'; ?>">Cancel</a>
    </div>
  </form>
</div>

<script src="assets/sponsor.js"></script>
<?php
sp_render_footer();
