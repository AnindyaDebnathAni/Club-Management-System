<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_club_member();

// Fetch club's OCA-approved events only
$evStmt = $conn->prepare(
    "SELECT event_id, title, event_date, start_time, end_time, venue, status
     FROM Event
     WHERE club_id = ? AND LOWER(TRIM(status)) = 'approved'
     ORDER BY event_date ASC, event_id DESC"
);
$evStmt->bind_param('i', $user['club_id']);
$evStmt->execute();
$approvedEvents = $evStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$evStmt->close();

// Fetch active resources for dropdown
$resStmt = $conn->query('SELECT resource_id, resource_name, category, total_quantity FROM Resource WHERE is_active = 1 ORDER BY resource_name ASC');
$activeResources = $resStmt ? $resStmt->fetch_all(MYSQLI_ASSOC) : [];

$errors = [];
$form = [
    'event_id'           => isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0,
    'resource_id'        => isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : 0,
    'requested_quantity' => 1,
    'start_datetime'     => trim((string) ($_GET['start'] ?? '')),
    'end_datetime'       => trim((string) ($_GET['end'] ?? '')),
    'notes'              => '',
];

// Auto-fill period if event_id was passed without explicit start/end
if ($form['event_id'] > 0 && $form['start_datetime'] === '' && $form['end_datetime'] === '') {
    foreach ($approvedEvents as $ev) {
        if ((int) $ev['event_id'] === $form['event_id']) {
            $form['start_datetime'] = $ev['event_date'] . 'T' . substr((string) ($ev['start_time'] ?: '09:00:00'), 0, 5);
            $form['end_datetime'] = $ev['event_date'] . 'T' . substr((string) ($ev['end_time'] ?: '17:00:00'), 0, 5);
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eventId = isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0;
    $resourceId = isset($_POST['resource_id']) ? (int) $_POST['resource_id'] : 0;
    $qtyRaw = $_POST['requested_quantity'] ?? '';
    $qtyValid = filter_var($qtyRaw, FILTER_VALIDATE_INT);
    $startRaw = trim((string) ($_POST['start_datetime'] ?? ''));
    $endRaw = trim((string) ($_POST['end_datetime'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));

    $form = [
        'event_id'           => $eventId,
        'resource_id'        => $resourceId,
        'requested_quantity' => $qtyRaw,
        'start_datetime'     => $startRaw,
        'end_datetime'       => $endRaw,
        'notes'              => $notes,
    ];

    if (!res_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh and try again.';
    } elseif (!res_consume_form_nonce('booking_create', $_POST['form_nonce'] ?? null)) {
        $errors[] = 'This form submission was already processed or expired. Please check My Requests before submitting again.';
    } elseif ($qtyValid === false || $qtyValid < 1) {
        $errors[] = 'Requested quantity must be a positive whole number (at least 1).';
    } else {
        $result = res_create_booking($conn, $user, $eventId, $resourceId, $qtyValid, $startRaw, $endRaw, $notes);
        if ($result['ok']) {
            res_set_flash(
                'success',
                'Resource booking request #' . $result['booking_id'] . ' submitted (Pending OCA review). Inventory is temporarily reserved.'
            );
            header('Location: booking_details.php?booking_id=' . $result['booking_id']);
            exit;
        }
        $errors[] = $result['error'];
    }
}

$formNonce = res_issue_form_nonce('booking_create');
res_render_header('Request Resource', 'request');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Request Shared Resource</h1>
      <p class="muted">
        Request equipment or booths for one of your club's <strong>OCA-approved</strong> events.
        Pending requests temporarily reserve inventory while awaiting OCA approval.
      </p>
    </div>
    <a href="available_resources.php" class="btn">Check Availability First</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <?php foreach ($errors as $err): ?>
        <div><?php echo res_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($approvedEvents)): ?>
    <div class="alert alert-warning">
      Your club currently has no OCA-approved events. Only approved events can submit resource booking requests.
    </div>
  <?php elseif (empty($activeResources)): ?>
    <div class="alert alert-info">
      No active shared resources are available in the inventory yet. Please check back once OCA adds resources.
    </div>
  <?php else: ?>
    <form method="POST" id="requestResourceForm">
      <input type="hidden" name="csrf_token" value="<?php echo res_e(res_csrf_token()); ?>">
      <input type="hidden" name="form_nonce" value="<?php echo res_e($formNonce); ?>">

      <div class="form-grid">
        <div class="form-group">
          <label for="event_id">Approved Event <span class="req">*</span></label>
          <select id="event_id" name="event_id" required>
            <option value="">-- Select an Approved Event --</option>
            <?php foreach ($approvedEvents as $ev): ?>
              <?php
              $evStart = $ev['event_date'] . 'T' . substr((string) ($ev['start_time'] ?: '09:00:00'), 0, 5);
              $evEnd = $ev['event_date'] . 'T' . substr((string) ($ev['end_time'] ?: '17:00:00'), 0, 5);
              ?>
              <option value="<?php echo (int) $ev['event_id']; ?>"
                      data-start="<?php echo res_e($evStart); ?>"
                      data-end="<?php echo res_e($evEnd); ?>"
                      <?php echo (int) $form['event_id'] === (int) $ev['event_id'] ? 'selected' : ''; ?>>
                <?php echo res_e($ev['title'] . ' (' . $ev['event_date'] . ')'); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="resource_id">Resource <span class="req">*</span></label>
          <select id="resource_id" name="resource_id" required>
            <option value="">-- Select a Resource --</option>
            <?php foreach ($activeResources as $res): ?>
              <option value="<?php echo (int) $res['resource_id']; ?>"
                      <?php echo (int) $form['resource_id'] === (int) $res['resource_id'] ? 'selected' : ''; ?>>
                <?php echo res_e($res['resource_name'] . ' [' . $res['category'] . '] (Total stock: ' . $res['total_quantity'] . ')'); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="requested_quantity">Requested Quantity <span class="req">*</span></label>
          <input type="number" id="requested_quantity" name="requested_quantity" min="1" step="1" required
                 value="<?php echo res_e((string) $form['requested_quantity']); ?>">
        </div>

        <div class="form-group">
          <label for="start_datetime">Start Date &amp; Time <span class="req">*</span></label>
          <input type="datetime-local" id="start_datetime" name="start_datetime" required
                 value="<?php echo res_e($form['start_datetime']); ?>">
        </div>

        <div class="form-group">
          <label for="end_datetime">End Date &amp; Time <span class="req">*</span></label>
          <input type="datetime-local" id="end_datetime" name="end_datetime" required
                 value="<?php echo res_e($form['end_datetime']); ?>">
        </div>
      </div>

      <div id="liveAvailabilityBox" class="alert" style="display:none;"></div>

      <div class="form-group">
        <label for="notes">Usage / Setup Notes (optional)</label>
        <textarea id="notes" name="notes" maxlength="1000" placeholder="Pickup time, room/booth setup instructions, or special handling notes."><?php echo res_e($form['notes']); ?></textarea>
      </div>

      <div class="actions-row">
        <button type="button" id="reviewBeforeSubmitBtn" class="btn">Review Request Before Submitting</button>
        <button type="submit" class="btn btn-primary">Submit Request</button>
        <a href="my_requests.php" class="btn">Cancel</a>
      </div>

      <div id="bookingReviewPanel" class="review-box" style="display:none;">
        <h3>Review Your Booking Request</h3>
        <div class="meta-grid">
          <div class="meta-box"><strong>Event</strong><div id="revEvent">-</div></div>
          <div class="meta-box"><strong>Resource</strong><div id="revResource">-</div></div>
          <div class="meta-box"><strong>Quantity</strong><div id="revQty">-</div></div>
          <div class="meta-box"><strong>Period</strong><div id="revPeriod">-</div></div>
        </div>
        <p><strong>Notes:</strong> <span id="revNotes">-</span></p>
        <p class="muted small">
          Submitting creates a <strong>Pending</strong> booking that temporarily reserves these units until OCA approves or rejects your request.
        </p>
        <div class="actions-row">
          <button type="submit" class="btn btn-primary">Confirm &amp; Submit Request</button>
          <button type="button" id="editBackBtn" class="btn">Edit Request</button>
        </div>
      </div>
    </form>
  <?php endif; ?>
</div>

<script src="assets/resource.js"></script>
<?php
res_render_footer();
