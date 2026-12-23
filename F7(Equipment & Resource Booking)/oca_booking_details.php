<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_oca();
$bookingId = isset($_GET['booking_id']) ? (int) $_GET['booking_id'] : (isset($_POST['booking_id']) ? (int) $_POST['booking_id'] : 0);

if ($bookingId <= 0) {
    res_render_error_page(400, 'Invalid Booking ID', 'Please select a booking from the OCA Booking Requests page.', 'oca_bookings.php', 'Back to Bookings');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!res_verify_csrf($_POST['csrf_token'] ?? null)) {
        res_set_flash('error', 'Security token verification failed. Please refresh and try again.');
    } else {
        $action = trim((string) ($_POST['decision'] ?? ''));
        $comments = trim((string) ($_POST['oca_comments'] ?? ''));

        if ($action === 'approve') {
            $result = res_approve_booking($conn, $user, $bookingId, $comments);
            if ($result['ok']) {
                res_set_flash('success', 'Booking #' . $bookingId . ' has been Approved.');
            } else {
                res_set_flash('error', $result['error']);
            }
        } elseif ($action === 'reject') {
            $result = res_reject_booking($conn, $user, $bookingId, $comments);
            if ($result['ok']) {
                res_set_flash('success', 'Booking #' . $bookingId . ' has been Rejected and its temporary inventory hold was released.');
            } else {
                res_set_flash('error', $result['error']);
            }
        } elseif ($action === 'cancel') {
            $result = res_cancel_booking($conn, $user, $bookingId, $comments);
            if ($result['ok']) {
                res_set_flash('success', 'Booking #' . $bookingId . ' has been Cancelled and its reserved inventory was released.');
            } else {
                res_set_flash('error', $result['error']);
            }
        } else {
            res_set_flash('error', 'Invalid OCA action.');
        }
    }
    header('Location: oca_booking_details.php?booking_id=' . $bookingId);
    exit;
}

$sql = "SELECT er.*, e.club_id, e.title AS event_title, e.event_date,
               e.start_time AS event_start_time, e.end_time AS event_end_time,
               e.venue, e.status AS event_status,
               c.club_name,
               r.resource_name, r.category, r.total_quantity, r.is_active AS resource_active,
               req.full_name AS requester_name, req.email AS requester_email,
               rev.full_name AS reviewer_name
        FROM Event_Resource er
        INNER JOIN Event e ON e.event_id = er.event_id
        INNER JOIN Club c ON c.club_id = e.club_id
        INNER JOIN Resource r ON r.resource_id = er.resource_id
        INNER JOIN Person req ON req.person_id = er.requested_by
        LEFT JOIN Person rev ON rev.person_id = er.reviewed_by
        WHERE er.booking_id = ?
        LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $bookingId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    res_render_error_page(404, 'Booking Not Found', 'The requested booking record does not exist.', 'oca_bookings.php', 'Back to Bookings');
}

// Compute availability excluding this booking so OCA sees true remaining capacity for approving it
$availability = res_get_availability_breakdown(
    $conn,
    (int) $booking['resource_id'],
    (string) $booking['start_datetime'],
    (string) $booking['end_datetime'],
    $bookingId
);

$overlapping = res_find_overlapping_bookings(
    $conn,
    (int) $booking['resource_id'],
    (string) $booking['start_datetime'],
    (string) $booking['end_datetime'],
    $bookingId
);

$issue = ($booking['status'] === 'Pending' || $booking['status'] === 'Approved')
    ? res_check_event_schedule_issue($booking)
    : null;
$nowStr = date('Y-m-d H:i:s');
$canApprove = ($booking['status'] === 'Pending')
    && res_is_event_approved(['event_status' => $booking['event_status']])
    && (int) $booking['resource_active'] === 1
    && !empty($availability['ok'])
    && (int) $booking['requested_quantity'] <= (int) $availability['available'];
$canOcaCancelApproved = ($booking['status'] === 'Approved') && ((string) $booking['start_datetime'] > $nowStr);

res_render_header('Review Booking #' . $bookingId, 'oca_bookings');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Review Booking #<?php echo (int) $booking['booking_id']; ?></h1>
      <p class="muted"><?php echo res_e($booking['club_name']); ?> &middot; <?php echo res_e($booking['event_title']); ?></p>
    </div>
    <a class="btn" href="oca_bookings.php">&larr; Back to Booking Requests</a>
  </div>

  <?php if ($issue !== null): ?>
    <div class="alert alert-warning" role="alert">
      <strong>Event / Schedule Flag:</strong> <?php echo res_e($issue); ?>
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box"><strong>Booking Status</strong><div><?php echo res_status_badge((string) $booking['status']); ?></div></div>
    <div class="meta-box"><strong>Club</strong><div><?php echo res_e($booking['club_name']); ?></div></div>
    <div class="meta-box"><strong>Event</strong><div><?php echo res_e($booking['event_title']); ?> (Status: <?php echo res_e($booking['event_status']); ?>)</div></div>
    <div class="meta-box"><strong>Event Venue</strong><div><?php echo res_e($booking['venue'] ?: '-'); ?></div></div>
    <div class="meta-box">
      <strong>Resource</strong>
      <div>
        <?php echo res_e($booking['resource_name']); ?> [<?php echo res_e($booking['category']); ?>]
        <?php echo (int) $booking['resource_active'] === 0 ? ' (INACTIVE)' : ''; ?>
      </div>
    </div>
    <div class="meta-box"><strong>Requested Quantity</strong><div><strong><?php echo (int) $booking['requested_quantity']; ?></strong></div></div>
    <div class="meta-box"><strong>Booking Start</strong><div><?php echo res_e(res_format_datetime($booking['start_datetime'])); ?></div></div>
    <div class="meta-box"><strong>Booking End</strong><div><?php echo res_e(res_format_datetime($booking['end_datetime'])); ?></div></div>
    <div class="meta-box">
      <strong>Requested By</strong>
      <div>
        <?php echo res_e($booking['requester_name']); ?>
        <?php if (!empty($booking['requester_email'])): ?>
          <br><span class="muted small"><?php echo res_e($booking['requester_email']); ?></span>
        <?php endif; ?>
      </div>
    </div>
    <div class="meta-box"><strong>Requested At</strong><div><?php echo res_e(res_format_datetime($booking['requested_at'])); ?></div></div>
    <div class="meta-box"><strong>Reviewed By</strong><div><?php echo res_e($booking['reviewer_name'] ?: 'Not yet reviewed'); ?></div></div>
    <div class="meta-box"><strong>Reviewed At</strong><div><?php echo res_e(res_format_datetime($booking['reviewed_at'])); ?></div></div>
  </div>

  <h3>Club Notes</h3>
  <div class="text-block"><?php echo !empty($booking['notes']) ? res_e($booking['notes']) : 'No notes provided.'; ?></div>

  <h3>Current Inventory Check (Excluding This Booking)</h3>
  <?php if (!empty($availability['ok'])): ?>
    <div class="meta-grid">
      <div class="meta-box"><strong>Total Inventory</strong><div><?php echo (int) $availability['total']; ?></div></div>
      <div class="meta-box"><strong>Other Approved Reservations</strong><div><?php echo (int) $availability['approved_qty']; ?></div></div>
      <div class="meta-box"><strong>Other Pending Holds</strong><div><?php echo (int) $availability['pending_qty']; ?></div></div>
      <div class="meta-box"><strong>Remaining Available</strong><div><strong><?php echo (int) $availability['available']; ?></strong></div></div>
    </div>
    <?php if ($booking['status'] === 'Pending' && !$canApprove): ?>
      <div class="alert alert-error">
        This request cannot be approved right now (check event approval status, resource active status, and remaining available quantity above).
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <h3>Overlapping Active Reservations for This Resource (<?php echo count($overlapping); ?>)</h3>
  <?php if (empty($overlapping)): ?>
    <p class="muted">No other Pending or Approved bookings overlap this period.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Booking</th>
            <th>Club</th>
            <th>Event</th>
            <th>Qty</th>
            <th>Period</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($overlapping as $ov): ?>
            <tr>
              <td><a href="oca_booking_details.php?booking_id=<?php echo (int) $ov['booking_id']; ?>">#<?php echo (int) $ov['booking_id']; ?></a></td>
              <td><?php echo res_e($ov['club_name']); ?></td>
              <td><?php echo res_e($ov['event_title']); ?></td>
              <td><?php echo (int) $ov['requested_quantity']; ?></td>
              <td><?php echo res_e(res_format_datetime($ov['start_datetime'])); ?> &ndash; <?php echo res_e(res_format_datetime($ov['end_datetime'])); ?></td>
              <td><?php echo res_status_badge((string) $ov['status']); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>OCA Decision</h2>
  <?php if ($booking['status'] === 'Pending'): ?>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?php echo res_e(res_csrf_token()); ?>">
      <input type="hidden" name="booking_id" value="<?php echo (int) $booking['booking_id']; ?>">

      <div class="form-group">
        <label for="oca_comments">OCA Comments / Reason (visible to the club)</label>
        <textarea id="oca_comments" name="oca_comments" maxlength="1500"
                  placeholder="Enter pickup instructions, approval remarks, or reason for rejection."><?php echo res_e($booking['oca_comments'] ?? ''); ?></textarea>
      </div>

      <div class="actions-row">
        <button type="submit" name="decision" value="approve" class="btn btn-success"
                data-confirm="Approve booking #<?php echo (int) $booking['booking_id']; ?>? Availability will be re-checked inside a locked transaction.">
          Approve Booking
        </button>
        <button type="submit" name="decision" value="reject" class="btn btn-danger"
                data-confirm="Reject booking #<?php echo (int) $booking['booking_id']; ?>? Its temporary inventory hold will be released immediately.">
          Reject Booking
        </button>
      </div>
    </form>
  <?php elseif ($canOcaCancelApproved): ?>
    <p class="muted">This booking is already Approved. You may cancel it before its start time if the event was cancelled or rescheduled.</p>
    <div class="text-block"><strong>Previous OCA Comments:</strong><br><?php echo !empty($booking['oca_comments']) ? res_e($booking['oca_comments']) : 'None'; ?></div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?php echo res_e(res_csrf_token()); ?>">
      <input type="hidden" name="booking_id" value="<?php echo (int) $booking['booking_id']; ?>">

      <div class="form-group">
        <label for="oca_comments">Cancellation Reason (visible to the club)</label>
        <textarea id="oca_comments" name="oca_comments" maxlength="1500"
                  placeholder="Explain why this approved booking is being cancelled."><?php echo res_e($booking['oca_comments'] ?? ''); ?></textarea>
      </div>
      <button type="submit" name="decision" value="cancel" class="btn btn-danger"
              data-confirm="Cancel approved booking #<?php echo (int) $booking['booking_id']; ?> and release its inventory?">
        Cancel Approved Booking
      </button>
    </form>
  <?php else: ?>
    <p class="muted">This booking is already finalized (<?php echo res_e((string) $booking['status']); ?>) and preserved for booking history.</p>
    <div class="text-block"><strong>OCA Comments:</strong><br><?php echo !empty($booking['oca_comments']) ? res_e($booking['oca_comments']) : 'None recorded.'; ?></div>
  <?php endif; ?>
</div>

<script src="assets/resource.js"></script>
<?php
res_render_footer();
