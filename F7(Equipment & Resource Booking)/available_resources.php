<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_club_member();

// Fetch club's approved events to allow quick schedule selection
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

$selectedEventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;
$startRaw = trim((string) ($_GET['start'] ?? ''));
$endRaw = trim((string) ($_GET['end'] ?? ''));
$categoryFilter = trim((string) ($_GET['category'] ?? ''));

$periodError = '';
$validRange = null;

if ($startRaw !== '' || $endRaw !== '') {
    $check = res_validate_datetime_range($startRaw, $endRaw);
    if ($check['ok']) {
        $validRange = $check;
    } else {
        $periodError = $check['error'];
    }
}

// Fetch categories for dropdown
$catRes = $conn->query('SELECT DISTINCT category FROM Resource ORDER BY category ASC');
$categories = $catRes ? $catRes->fetch_all(MYSQLI_ASSOC) : [];

// Fetch resources
if ($categoryFilter !== '') {
    $rStmt = $conn->prepare('SELECT * FROM Resource WHERE category = ? ORDER BY is_active DESC, resource_name ASC');
    $rStmt->bind_param('s', $categoryFilter);
    $rStmt->execute();
    $resources = $rStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $rStmt->close();
} else {
    $rRes = $conn->query('SELECT * FROM Resource ORDER BY is_active DESC, category ASC, resource_name ASC');
    $resources = $rRes ? $rRes->fetch_all(MYSQLI_ASSOC) : [];
}

// If a valid period was selected, calculate overlapping reservations for each resource
$reservedByResource = [];
if ($validRange !== null) {
    $ovSql = "SELECT resource_id,
                     COALESCE(SUM(CASE WHEN status = 'Approved' THEN requested_quantity ELSE 0 END), 0) AS approved_qty,
                     COALESCE(SUM(CASE WHEN status = 'Pending'  THEN requested_quantity ELSE 0 END), 0) AS pending_qty
              FROM Event_Resource
              WHERE status IN ('Pending', 'Approved')
                AND start_datetime < ?
                AND end_datetime > ?
              GROUP BY resource_id";
    $ovStmt = $conn->prepare($ovSql);
    $ovStmt->bind_param('ss', $validRange['end'], $validRange['start']);
    $ovStmt->execute();
    $ovRes = $ovStmt->get_result();
    while ($row = $ovRes->fetch_assoc()) {
        $reservedByResource[(int) $row['resource_id']] = [
            'approved' => (int) $row['approved_qty'],
            'pending'  => (int) $row['pending_qty'],
        ];
    }
    $ovStmt->close();
}

res_render_header('Available Resources', 'resources');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Shared Equipment &amp; Resources</h1>
      <p class="muted">
        Select an approved event or a start/end date &amp; time window below to see accurate availability for that period.
        Pending requests temporarily hold units until OCA decides.
      </p>
    </div>
    <a class="btn btn-primary" href="request_resource.php">Request Resource</a>
  </div>

  <?php if ($periodError !== ''): ?>
    <div class="alert alert-error"><?php echo res_e($periodError); ?></div>
  <?php endif; ?>

  <form method="GET" class="filter-grid">
    <div>
      <label for="filter_event_id">Quick-Fill From Approved Event</label>
      <select id="filter_event_id" name="event_id">
        <option value="0">-- Optional: Choose Event --</option>
        <?php foreach ($approvedEvents as $ev): ?>
          <?php
          $evStart = $ev['event_date'] . 'T' . substr((string) ($ev['start_time'] ?: '09:00:00'), 0, 5);
          $evEnd = $ev['event_date'] . 'T' . substr((string) ($ev['end_time'] ?: '17:00:00'), 0, 5);
          ?>
          <option value="<?php echo (int) $ev['event_id']; ?>"
                  data-start="<?php echo res_e($evStart); ?>"
                  data-end="<?php echo res_e($evEnd); ?>"
                  <?php echo $selectedEventId === (int) $ev['event_id'] ? 'selected' : ''; ?>>
            <?php echo res_e($ev['title'] . ' (' . $ev['event_date'] . ')'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label for="filter_start">Start Date &amp; Time</label>
      <input type="datetime-local" id="filter_start" name="start" value="<?php echo res_e(res_to_datetime_local($validRange['start'] ?? $startRaw)); ?>">
    </div>

    <div>
      <label for="filter_end">End Date &amp; Time</label>
      <input type="datetime-local" id="filter_end" name="end" value="<?php echo res_e(res_to_datetime_local($validRange['end'] ?? $endRaw)); ?>">
    </div>

    <div>
      <label for="category">Category</label>
      <select id="category" name="category">
        <option value="">All Categories</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?php echo res_e($cat['category']); ?>" <?php echo $categoryFilter === $cat['category'] ? 'selected' : ''; ?>>
            <?php echo res_e($cat['category']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="actions-row" style="margin-top:0;">
      <button type="submit" class="btn btn-primary">Check Availability</button>
      <a href="available_resources.php" class="btn">Reset</a>
    </div>
  </form>
</div>

<div class="card">
  <h2>
    Resource Catalogue
    <?php if ($validRange !== null): ?>
      <small class="muted" style="font-weight:500;">
        (Availability for <?php echo res_e(res_format_datetime($validRange['start'])); ?> &ndash; <?php echo res_e(res_format_datetime($validRange['end'])); ?>)
      </small>
    <?php endif; ?>
  </h2>

  <?php if (empty($resources)): ?>
    <div class="alert alert-info">
      No resources have been added to the shared inventory by OCA yet.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Resource</th>
            <th>Category</th>
            <th>Description</th>
            <th>Total Inventory</th>
            <th>Availability for Selected Period</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($resources as $r): ?>
            <?php
            $rid = (int) $r['resource_id'];
            $total = (int) $r['total_quantity'];
            $isActive = (int) $r['is_active'] === 1;
            $resInfo = $reservedByResource[$rid] ?? ['approved' => 0, 'pending' => 0];
            $available = max(0, $total - $resInfo['approved'] - $resInfo['pending']);
            ?>
            <tr>
              <td><strong><?php echo res_e($r['resource_name']); ?></strong></td>
              <td><?php echo res_e($r['category']); ?></td>
              <td><?php echo res_e($r['description'] ?: '-'); ?></td>
              <td><?php echo $total; ?></td>
              <td>
                <?php if ($validRange === null): ?>
                  <span class="muted small">Enter start &amp; end date/time above to calculate</span>
                <?php elseif (!$isActive): ?>
                  <span class="muted small">Unavailable (Inactive)</span>
                <?php else: ?>
                  <strong><?php echo $available; ?> available</strong><br>
                  <span class="muted small">
                    Approved: <?php echo $resInfo['approved']; ?> &middot;
                    Pending holds: <?php echo $resInfo['pending']; ?>
                  </span>
                <?php endif; ?>
              </td>
              <td><?php echo res_status_badge($isActive ? 'Active' : 'Inactive'); ?></td>
              <td>
                <?php if ($isActive): ?>
                  <?php
                  $query = ['resource_id' => $rid];
                  if ($selectedEventId > 0) {
                      $query['event_id'] = $selectedEventId;
                  }
                  if ($validRange !== null) {
                      $query['start'] = res_to_datetime_local($validRange['start']);
                      $query['end'] = res_to_datetime_local($validRange['end']);
                  }
                  ?>
                  <a class="btn btn-primary btn-sm" href="request_resource.php?<?php echo res_e(http_build_query($query)); ?>">
                    Request
                  </a>
                <?php else: ?>
                  <span class="muted small">Not bookable</span>
                <?php endif; ?>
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
