<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_login();
$bookingId = isset($_GET['booking_id']) ? (int) $_GET['booking_id'] : 0;

if ($bookingId <= 0) {
    res_render_error_page(400, 'Invalid Booking ID', 'Please select a valid booking request.', 'my_requests.php', 'Back to Requests');
}

$sql = "SELECT er.*, e.club_id, e.title AS event_title, e.event_date,
               e.start_time AS event_start_time, e.end_time AS event_end_time,
               e.venue, e.status AS event_status,
               c.club_name,
               r.resource_name, r.category, r.description AS resource_description,
               r.total_quantity, r.is_active AS resource_active,
               req.full_name AS requester_name,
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
    res_render_error_page(404, 'Booking Not Found', 'The requested booking record does not exist.', res_is_oca($user) ? 'oca_bookings.php' : 'my_requests.php', 'Go Back');
}

// Strict club ownership check
if (!res_is_oca($user) && (int) $booking['club_id'] !== $user['club_id']) {
    res_render_error_page(403, '403 - Access Denied', 'You do not have permission to view another club\'s resource booking.', 'my_requests.php', 'Back to My Requests');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    if (!res_verify_csrf($_POST['csrf_token'] ?? null)) {
        res_set_flash('error', 'Security token verification failed. Please try again.');
    } else {
        $result = res_cancel_booking($conn, $user, $bookingId);
        if ($result['ok']) {
            res_set_flash('success', 'Booking #' . $bookingId . ' has been cancelled.');
        } else {
            res_set_flash('error', $result['error']);
        }
    }
    header('Location: booking_details.php?booking_id=' . $bookingId);
    exit;
}

$issue = ($booking['status'] === 'Pending' || $booking['status'] === 'Approved')
    ? res_check_event_schedule_issue($booking)
    : null;
$nowStr = date('Y-m-d H:i:s');
$canCancel = !res_is_oca($user) && (
    $booking['status'] === 'Pending' ||
    ($booking['status'] === 'Approved' && (string) $booking['start_datetime'] > $nowStr)
);

res_render_header('Booking #' . $bookingId, res_is_oca($user) ? 'oca_bookings' : 'my_requests');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Resource Booking #<?php echo (int) $booking['booking_id']; ?></h1>
      <p class="muted"><?php echo res_e($booking['club_name']); ?> &middot; <?php echo res_e($booking['event_title']); ?></p>
    </div>
    <a class="btn" href="<?php echo res_is_oca($user) ? 'oca_bookings.php' : 'my_requests.php'; ?>">&larr; Back to List</a>
  </div>

  <?php if ($issue !== null): ?>
    <div class="alert alert-warning" role="alert">
      <strong>Event/Schedule Warning:</strong> <?php echo res_e($issue); ?>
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
        <?php echo (int) $booking['resource_active'] === 0 ? ' (Inactive)' : ''; ?>
      </div>
    </div>
    <div class="meta-box"><strong>Requested Quantity</strong><div><?php echo (int) $booking['requested_quantity']; ?> of <?php echo (int) $booking['total_quantity']; ?> total</div></div>
    <div class="meta-box"><strong>Start Time</strong><div><?php echo res_e(res_format_datetime($booking['start_datetime'])); ?></div></div>
    <div class="meta-box"><strong>End Time</strong><div><?php echo res_e(res_format_datetime($booking['end_datetime'])); ?></div></div>
    <div class="meta-box"><strong>Requested By</strong><div><?php echo res_e($booking['requester_name']); ?></div></div>
    <div class="meta-box"><strong>Requested At</strong><div><?php echo res_e(res_format_datetime($booking['requested_at'])); ?></div></div>
    <div class="meta-box"><strong>Reviewed By</strong><div><?php echo res_e($booking['reviewer_name'] ?: 'Not yet reviewed'); ?></div></div>
    <div class="meta-box"><strong>Reviewed At</strong><div><?php echo res_e(res_format_datetime($booking['reviewed_at'])); ?></div></div>
  </div>

  <h3>Club Usage / Setup Notes</h3>
  <div class="text-block"><?php echo !empty($booking['notes']) ? res_e($booking['notes']) : 'No notes provided.'; ?></div>

  <h3>OCA Comments</h3>
  <div class="text-block"><?php echo !empty($booking['oca_comments']) ? res_e($booking['oca_comments']) : 'No OCA comments recorded yet.'; ?></div>

  <div class="actions-row">
    <?php if (res_is_oca($user)): ?>
      <a class="btn btn-primary" href="oca_booking_details.php?booking_id=<?php echo (int) $booking['booking_id']; ?>">Open in OCA Review Console</a>
    <?php elseif ($canCancel): ?>
      <form method="POST" class="inline-form"
            data-confirm="Cancel this resource booking? Any reserved units will be released immediately.">
        <input type="hidden" name="csrf_token" value="<?php echo res_e(res_csrf_token()); ?>">
        <input type="hidden" name="action" value="cancel">
        <button type="submit" class="btn btn-danger">Cancel Booking Request</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<script src="assets/resource.js"></script>
<?php
res_render_footer();
