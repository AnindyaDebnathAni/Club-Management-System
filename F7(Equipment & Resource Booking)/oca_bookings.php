<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_oca();

$resourceFilter = isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : 0;
$clubFilter = isset($_GET['club_id']) ? (int) $_GET['club_id'] : 0;
$statusFilter = trim((string) ($_GET['status'] ?? 'ALL'));
$eventSearch = trim((string) ($_GET['event_search'] ?? ''));
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));

$allowedStatuses = ['ALL', 'Pending', 'Approved', 'Rejected', 'Cancelled'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'ALL';
}

$resourcesRes = $conn->query('SELECT resource_id, resource_name, is_active FROM Resource ORDER BY resource_name ASC');
$allResources = $resourcesRes ? $resourcesRes->fetch_all(MYSQLI_ASSOC) : [];

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$allClubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$where = [];
$types = '';
$params = [];

if ($resourceFilter > 0) {
    $where[] = 'er.resource_id = ?';
    $types .= 'i';
    $params[] = $resourceFilter;
}
if ($clubFilter > 0) {
    $where[] = 'e.club_id = ?';
    $types .= 'i';
    $params[] = $clubFilter;
}
if ($statusFilter !== 'ALL') {
    $where[] = 'er.status = ?';
    $types .= 's';
    $params[] = $statusFilter;
}
if ($eventSearch !== '') {
    $where[] = 'e.title LIKE ?';
    $types .= 's';
    $params[] = '%' . $eventSearch . '%';
}
if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $where[] = 'er.end_datetime >= ?';
    $types .= 's';
    $params[] = $fromDate . ' 00:00:00';
} else {
    $fromDate = '';
}
if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $where[] = 'er.start_datetime <= ?';
    $types .= 's';
    $params[] = $toDate . ' 23:59:59';
} else {
    $toDate = '';
}

$sql = "SELECT er.*, e.title AS event_title, e.event_date, e.start_time AS event_start_time,
               e.end_time AS event_end_time, e.status AS event_status,
               c.club_name, r.resource_name, r.category, r.is_active AS resource_active,
               req.full_name AS requester_name
        FROM Event_Resource er
        INNER JOIN Event e ON e.event_id = er.event_id
        INNER JOIN Club c ON c.club_id = e.club_id
        INNER JOIN Resource r ON r.resource_id = er.resource_id
        INNER JOIN Person req ON req.person_id = er.requested_by";
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY CASE WHEN er.status = 'Pending' THEN 0 ELSE 1 END, er.requested_at DESC, er.booking_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

res_render_header('OCA Booking Requests & History', 'oca_bookings');
?>
<div class="card">
  <h1>Booking Requests &amp; History</h1>
  <p class="muted">
    Review pending resource requests (which temporarily hold inventory) and browse complete booking history across all clubs and resources.
  </p>

  <form method="GET" class="filter-grid" style="margin-top:14px;">
    <div>
      <label for="status">Booking Status</label>
      <select id="status" name="status">
        <option value="ALL" <?php echo $statusFilter === 'ALL' ? 'selected' : ''; ?>>All Statuses</option>
        <option value="Pending" <?php echo $statusFilter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
        <option value="Approved" <?php echo $statusFilter === 'Approved' ? 'selected' : ''; ?>>Approved</option>
        <option value="Rejected" <?php echo $statusFilter === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
        <option value="Cancelled" <?php echo $statusFilter === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
      </select>
    </div>

    <div>
      <label for="resource_id">Resource</label>
      <select id="resource_id" name="resource_id">
        <option value="0">All Resources</option>
        <?php foreach ($allResources as $r): ?>
          <option value="<?php echo (int) $r['resource_id']; ?>" <?php echo $resourceFilter === (int) $r['resource_id'] ? 'selected' : ''; ?>>
            <?php echo res_e($r['resource_name'] . ((int) $r['is_active'] === 0 ? ' (Inactive)' : '')); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label for="club_id">Club</label>
      <select id="club_id" name="club_id">
        <option value="0">All Clubs</option>
        <?php foreach ($allClubs as $c): ?>
          <option value="<?php echo (int) $c['club_id']; ?>" <?php echo $clubFilter === (int) $c['club_id'] ? 'selected' : ''; ?>>
            <?php echo res_e($c['club_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label for="event_search">Event Name</label>
      <input type="text" id="event_search" name="event_search" placeholder="Search event..." value="<?php echo res_e($eventSearch); ?>">
    </div>

    <div>
      <label for="from_date">From Date</label>
      <input type="date" id="from_date" name="from_date" value="<?php echo res_e($fromDate); ?>">
    </div>

    <div>
      <label for="to_date">To Date</label>
      <input type="date" id="to_date" name="to_date" value="<?php echo res_e($toDate); ?>">
    </div>

    <div class="actions-row" style="margin-top:0;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a href="oca_bookings.php" class="btn">Reset</a>
    </div>
  </form>
</div>

<div class="card">
  <h2>Matching Records (<?php echo count($bookings); ?>)</h2>

  <?php if (empty($bookings)): ?>
    <div class="alert alert-info">No resource bookings match your filters.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Club</th>
            <th>Event</th>
            <th>Resource</th>
            <th>Qty</th>
            <th>Requested Period</th>
            <th>Request Date</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($bookings as $b): ?>
            <?php
            $issue = ($b['status'] === 'Pending' || $b['status'] === 'Approved')
                ? res_check_event_schedule_issue($b)
                : null;
            ?>
            <tr>
              <td>#<?php echo (int) $b['booking_id']; ?></td>
              <td><strong><?php echo res_e($b['club_name']); ?></strong></td>
              <td>
                <?php echo res_e($b['event_title']); ?>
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
              <td><?php echo res_e(res_format_datetime($b['requested_at'])); ?></td>
              <td><?php echo res_status_badge((string) $b['status']); ?></td>
              <td>
                <a class="btn btn-primary btn-sm" href="oca_booking_details.php?booking_id=<?php echo (int) $b['booking_id']; ?>">
                  <?php echo $b['status'] === 'Pending' ? 'Review' : 'Details'; ?>
                </a>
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
