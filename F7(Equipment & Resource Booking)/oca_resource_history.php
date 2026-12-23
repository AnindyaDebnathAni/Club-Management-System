<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_oca();
$resourceId = isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : 0;

if ($resourceId <= 0) {
    res_render_error_page(400, 'Invalid Resource ID', 'Please select a resource from the inventory table.', 'oca_resources.php', 'Back to Inventory');
}

$rStmt = $conn->prepare('SELECT * FROM Resource WHERE resource_id = ? LIMIT 1');
$rStmt->bind_param('i', $resourceId);
$rStmt->execute();
$resource = $rStmt->get_result()->fetch_assoc();
$rStmt->close();

if (!$resource) {
    res_render_error_page(404, 'Resource Not Found', 'The requested resource does not exist.', 'oca_resources.php', 'Back to Inventory');
}

$hSql = "SELECT er.*, e.title AS event_title, e.event_date, e.start_time AS event_start_time,
                e.end_time AS event_end_time, e.status AS event_status,
                c.club_name, req.full_name AS requester_name, rev.full_name AS reviewer_name
         FROM Event_Resource er
         INNER JOIN Event e ON e.event_id = er.event_id
         INNER JOIN Club c ON c.club_id = e.club_id
         INNER JOIN Person req ON req.person_id = er.requested_by
         LEFT JOIN Person rev ON rev.person_id = er.reviewed_by
         WHERE er.resource_id = ?
         ORDER BY er.start_datetime DESC, er.booking_id DESC";
$hStmt = $conn->prepare($hSql);
$hStmt->bind_param('i', $resourceId);
$hStmt->execute();
$history = $hStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$hStmt->close();

res_render_header('Resource Booking History', 'oca_resources');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Booking History: <?php echo res_e($resource['resource_name']); ?></h1>
      <p class="muted">All past, active, and upcoming bookings for this resource are preserved even if the resource is deactivated.</p>
    </div>
    <a class="btn" href="oca_resources.php">&larr; Back to Inventory</a>
  </div>

  <div class="meta-grid">
    <div class="meta-box"><strong>Category</strong><div><?php echo res_e($resource['category']); ?></div></div>
    <div class="meta-box"><strong>Total Quantity</strong><div><?php echo (int) $resource['total_quantity']; ?></div></div>
    <div class="meta-box"><strong>Status</strong><div><?php echo res_status_badge((int) $resource['is_active'] === 1 ? 'Active' : 'Inactive'); ?></div></div>
    <div class="meta-box"><strong>Total Historical Records</strong><div><?php echo count($history); ?></div></div>
  </div>

  <?php if (empty($history)): ?>
    <div class="alert alert-info">No bookings have been made for this resource yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Club</th>
            <th>Event</th>
            <th>Qty</th>
            <th>Booking Period</th>
            <th>Status</th>
            <th>Requested By</th>
            <th>Reviewed By</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $b): ?>
            <tr>
              <td>#<?php echo (int) $b['booking_id']; ?></td>
              <td><?php echo res_e($b['club_name']); ?></td>
              <td><?php echo res_e($b['event_title']); ?></td>
              <td><?php echo (int) $b['requested_quantity']; ?></td>
              <td>
                <?php echo res_e(res_format_datetime($b['start_datetime'])); ?><br>
                <span class="muted small">to <?php echo res_e(res_format_datetime($b['end_datetime'])); ?></span>
              </td>
              <td><?php echo res_status_badge((string) $b['status']); ?></td>
              <td><?php echo res_e($b['requester_name']); ?></td>
              <td><?php echo res_e($b['reviewer_name'] ?: '-'); ?></td>
              <td>
                <a class="btn btn-sm" href="oca_booking_details.php?booking_id=<?php echo (int) $b['booking_id']; ?>">View</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
res_render_footer();
