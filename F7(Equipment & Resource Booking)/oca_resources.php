<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_oca();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['activate', 'deactivate'], true)) {
    if (!res_verify_csrf($_POST['csrf_token'] ?? null)) {
        res_set_flash('error', 'Security token verification failed. Please try again.');
    } else {
        $resourceId = isset($_POST['resource_id']) ? (int) $_POST['resource_id'] : 0;
        $activate = ($_POST['action'] === 'activate');
        $result = res_set_resource_active($conn, $resourceId, $activate);
        if ($result['ok']) {
            res_set_flash(
                'success',
                $activate
                    ? 'Resource #' . $resourceId . ' is now Active and can receive new bookings.'
                    : 'Resource #' . $resourceId . ' is now Inactive. Historical bookings are preserved, and new bookings are blocked.'
            );
        } else {
            res_set_flash('error', $result['error']);
        }
    }
    header('Location: oca_resources.php');
    exit;
}

$sql = "SELECT r.*,
               (SELECT COUNT(*) FROM Event_Resource er WHERE er.resource_id = r.resource_id) AS total_bookings,
               (SELECT COUNT(*) FROM Event_Resource er WHERE er.resource_id = r.resource_id AND er.status = 'Pending') AS pending_bookings,
               (SELECT COUNT(*) FROM Event_Resource er WHERE er.resource_id = r.resource_id AND er.status = 'Approved' AND er.end_datetime > NOW()) AS upcoming_approved
        FROM Resource r
        ORDER BY r.is_active DESC, r.category ASC, r.resource_name ASC";
$res = $conn->query($sql);
$resources = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

res_render_header('OCA Resource Inventory', 'oca_resources');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Shared Resource Inventory</h1>
      <p class="muted">
        Add, edit, activate, or deactivate equipment shared across university clubs.
        Resources with existing booking history are never permanently deleted &mdash; deactivate them instead to preserve records.
      </p>
    </div>
    <a class="btn btn-primary" href="oca_resource_form.php">+ Add New Resource</a>
  </div>

  <?php if (empty($resources)): ?>
    <div class="alert alert-info">
      Your resource inventory is currently empty. Click <strong>+ Add New Resource</strong> to register shared equipment (for example: Projector, Sound System, Microphone, Speaker, Event Booth).
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Resource Name</th>
            <th>Category</th>
            <th>Total Qty</th>
            <th>Status</th>
            <th>Bookings Summary</th>
            <th>Last Updated</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($resources as $r): ?>
            <?php
            $rid = (int) $r['resource_id'];
            $isActive = (int) $r['is_active'] === 1;
            ?>
            <tr>
              <td>#<?php echo $rid; ?></td>
              <td>
                <strong><?php echo res_e($r['resource_name']); ?></strong>
                <?php if (!empty($r['description'])): ?>
                  <br><span class="muted small"><?php echo res_e(mb_strimwidth($r['description'], 0, 90, '...')); ?></span>
                <?php endif; ?>
              </td>
              <td><?php echo res_e($r['category']); ?></td>
              <td><strong><?php echo (int) $r['total_quantity']; ?></strong></td>
              <td><?php echo res_status_badge($isActive ? 'Active' : 'Inactive'); ?></td>
              <td>
                Total: <?php echo (int) $r['total_bookings']; ?><br>
                <span class="muted small">
                  Pending: <?php echo (int) $r['pending_bookings']; ?> &middot;
                  Active/Upcoming Approved: <?php echo (int) $r['upcoming_approved']; ?>
                </span>
              </td>
              <td><?php echo res_e(res_format_datetime($r['updated_at'])); ?></td>
              <td>
                <div class="actions-row" style="margin-top:0;">
                  <a class="btn btn-sm" href="oca_resource_form.php?resource_id=<?php echo $rid; ?>">Edit</a>
                  <a class="btn btn-sm" href="oca_resource_history.php?resource_id=<?php echo $rid; ?>">History</a>
                  <form method="POST" class="inline-form"
                        data-confirm="<?php echo $isActive ? 'Deactivate ' . res_e($r['resource_name']) . '? It will stop accepting new bookings while keeping historical records.' : 'Reactivate ' . res_e($r['resource_name']) . '?'; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo res_e(res_csrf_token()); ?>">
                    <input type="hidden" name="resource_id" value="<?php echo $rid; ?>">
                    <input type="hidden" name="action" value="<?php echo $isActive ? 'deactivate' : 'activate'; ?>">
                    <button type="submit" class="btn btn-sm <?php echo $isActive ? 'btn-danger' : 'btn-success'; ?>">
                      <?php echo $isActive ? 'Deactivate' : 'Activate'; ?>
                    </button>
                  </form>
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
