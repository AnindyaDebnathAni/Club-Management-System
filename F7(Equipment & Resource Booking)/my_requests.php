<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_club_member();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    if (!res_verify_csrf($_POST['csrf_token'] ?? null)) {
        res_set_flash('error', 'Security token verification failed. Please try again.');
    } else {
        $bookingId = isset($_POST['booking_id']) ? (int) $_POST['booking_id'] : 0;
        $result = res_cancel_booking($conn, $user, $bookingId);
        if ($result['ok']) {
            res_set_flash('success', 'Booking #' . $bookingId . ' has been cancelled and its reserved units were released.');
        } else {
            res_set_flash('error', $result['error']);
        }
    }
    header('Location: my_requests.php');
    exit;
}

$sql = "SELECT er.*, e.title AS event_title, e.event_date, e.start_time AS event_start_time,
               e.end_time AS event_end_time, e.status AS event_status,
               r.resource_name, r.category, r.is_active AS resource_active
        FROM Event_Resource er
        INNER JOIN Event e ON e.event_id = er.event_id
        INNER JOIN Resource r ON r.resource_id = er.resource_id
        WHERE e.club_id = ?
        ORDER BY er.requested_at DESC, er.booking_id DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $user['club_id']);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$nowStr = date('Y-m-d H:i:s');
res_render_header('My Resource Requests', 'my_requests');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>My Club's Resource Requests</h1>
      <p class="muted">
        Track pending holds, approved allocations, rejected requests, and cancellations.
        You may cancel a <strong>Pending</strong> request anytime, or an <strong>Approved</strong> request before its start time.
      </p>
    </div>
    <a class="btn btn-primary" href="request_resource.php">+ Request Resource</a>
  </div>

  <?php if (empty($bookings)): ?>
    <div class="alert alert-info">
      Your club has not submitted any resource booking requests yet.
      <a href="available_resources.php">Browse available resources</a> to get started.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Event</th>
            <th>Resource</th>
            <th>Qty</th>
            <th>Requested Period</th>
            <th>Status</th>
            <th>OCA Comments</th>
            <th>Request Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($bookings as $b): ?>
            <?php
            $issue = ($b['status'] === 'Pending' || $b['status'] === 'Approved') ? res_check_event_schedule_issue($b) : null;
            $canCancel = ($b['status'] === 'Pending') || ($b['status'] === 'Approved' && (string) $b['start_datetime'] > $nowStr);
            ?>
            <tr>
              <td>#<?php echo (int) $b['booking_id']; ?></td>
              <td>
                <strong><?php echo res_e($b['event_title']); ?></strong>
                <?php if ($issue !== null): ?>
                  <span class="issue-flag">Warning: <?php echo res_e($issue); ?></span>
                <?php endif; ?>
              </td>
              <td>
                <?php echo res_e($b['resource_name']); ?><br>
                <span class="muted small"><?php echo res_e($b['category']); ?><?php echo (int) $b['resource_active'] === 0 ? ' (Inactive)' : ''; ?></span>
              </td>
              <td><?php echo (int) $b['requested_quantity']; ?></td>
              <td>
                <?php echo res_e(res_format_datetime($b['start_datetime'])); ?><br>
                <span class="muted small">to <?php echo res_e(res_format_datetime($b['end_datetime'])); ?></span>
              </td>
              <td><?php echo res_status_badge((string) $b['status']); ?></td>
              <td><?php echo !empty($b['oca_comments']) ? res_e($b['oca_comments']) : '<span class="muted">-</span>'; ?></td>
              <td><?php echo res_e(res_format_datetime($b['requested_at'])); ?></td>
              <td>
                <div class="actions-row" style="margin-top:0;">
                  <a class="btn btn-sm" href="booking_details.php?booking_id=<?php echo (int) $b['booking_id']; ?>">Details</a>
                  <?php if ($canCancel): ?>
                    <form method="POST" class="inline-form"
                          data-confirm="Cancel booking #<?php echo (int) $b['booking_id']; ?> for <?php echo res_e($b['resource_name']); ?>? Reserved units will be released immediately.">
                      <input type="hidden" name="csrf_token" value="<?php echo res_e(res_csrf_token()); ?>">
                      <input type="hidden" name="action" value="cancel">
                      <input type="hidden" name="booking_id" value="<?php echo (int) $b['booking_id']; ?>">
                      <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script src="assets/resource.js"></script>
<?php
res_render_footer();
