<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/report_guard.php';

$user = report_require_oca();

$clubFilter = isset($_GET['club_id']) ? (int) $_GET['club_id'] : 0;
$statusFilter = trim((string) ($_GET['status'] ?? 'ALL'));
$searchFilter = trim((string) ($_GET['search'] ?? ''));
$dateFilter = trim((string) ($_GET['submitted_date'] ?? ''));

$allowedStatuses = ['ALL', 'Submitted', 'Accepted', 'Declined'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'ALL';
}

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$clubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$where = ["r.status <> 'Draft'"];
$types = '';
$params = [];

if ($clubFilter > 0) {
    $where[] = 'r.club_id = ?';
    $types .= 'i';
    $params[] = $clubFilter;
}

if ($statusFilter !== 'ALL') {
    $where[] = 'r.status = ?';
    $types .= 's';
    $params[] = $statusFilter;
}

if ($searchFilter !== '') {
    $where[] = '(e.title LIKE ? OR r.report_title LIKE ?)';
    $like = '%' . $searchFilter . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}

if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
    $where[] = 'DATE(r.submitted_at) = ?';
    $types .= 's';
    $params[] = $dateFilter;
} else {
    $dateFilter = '';
}

$sql = "SELECT r.report_id, r.report_title, r.status, r.submitted_at, r.reviewed_at,
               c.club_name, e.title AS event_title, e.event_date,
               sub.full_name AS submitter_name,
               (SELECT COUNT(*) FROM Post_Event_Report_Attachment a WHERE a.report_id = r.report_id) AS attachment_count
        FROM Post_Event_Report r
        INNER JOIN Event e ON e.event_id = r.event_id
        INNER JOIN Club c ON c.club_id = r.club_id
        INNER JOIN Person sub ON sub.person_id = r.submitted_by
        WHERE " . implode(' AND ', $where) . "
        ORDER BY CASE WHEN r.status = 'Submitted' THEN 0 ELSE 1 END, r.submitted_at DESC, r.report_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

report_render_header('OCA Post-Event Reports Dashboard', 'oca_reports');
?>
<div class="card">
  <h1>OCA Post-Event Reports Dashboard</h1>
  <p class="muted">Review submitted post-event reports from university clubs, inspect supporting files, and record your decision.</p>

  <form method="GET" class="filter-grid" style="margin-top:16px;">
    <div>
      <label for="club_id">Filter by Club</label>
      <select id="club_id" name="club_id">
        <option value="0">All Clubs</option>
        <?php foreach ($clubs as $c): ?>
          <option value="<?php echo (int) $c['club_id']; ?>" <?php echo $clubFilter === (int) $c['club_id'] ? 'selected' : ''; ?>>
            <?php echo report_e($c['club_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label for="status">Filter by Status</label>
      <select id="status" name="status">
        <option value="ALL" <?php echo $statusFilter === 'ALL' ? 'selected' : ''; ?>>All Submitted &amp; Reviewed</option>
        <option value="Submitted" <?php echo $statusFilter === 'Submitted' ? 'selected' : ''; ?>>Submitted (Awaiting Decision)</option>
        <option value="Accepted" <?php echo $statusFilter === 'Accepted' ? 'selected' : ''; ?>>Accepted</option>
        <option value="Declined" <?php echo $statusFilter === 'Declined' ? 'selected' : ''; ?>>Declined</option>
      </select>
    </div>

    <div>
      <label for="search">Search Event or Report</label>
      <input type="text" id="search" name="search" placeholder="Event or report title..." value="<?php echo report_e($searchFilter); ?>">
    </div>

    <div>
      <label for="submitted_date">Submission Date</label>
      <input type="date" id="submitted_date" name="submitted_date" value="<?php echo report_e($dateFilter); ?>">
    </div>

    <div class="actions-row" style="margin-top:0;">
      <button type="submit" class="btn btn-primary">Apply Filters</button>
      <a href="oca_reports.php" class="btn">Reset</a>
    </div>
  </form>
</div>

<div class="card">
  <h2>Submitted Reports (<?php echo count($reports); ?>)</h2>

  <?php if (empty($reports)): ?>
    <div class="alert alert-info">No post-event reports match your current filters.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Club Name</th>
            <th>Event Name</th>
            <th>Report Title</th>
            <th>Submission Date</th>
            <th>Attachments</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reports as $r): ?>
            <tr>
              <td><strong><?php echo report_e($r['club_name']); ?></strong></td>
              <td>
                <?php echo report_e($r['event_title']); ?><br>
                <small class="muted">Event date: <?php echo report_e($r['event_date']); ?></small>
              </td>
              <td>
                <?php echo report_e($r['report_title']); ?><br>
                <small class="muted">By <?php echo report_e($r['submitter_name']); ?></small>
              </td>
              <td><?php echo report_e($r['submitted_at'] ?: '-'); ?></td>
              <td><?php echo (int) $r['attachment_count']; ?> file(s)</td>
              <td><span class="badge badge-<?php echo report_e($r['status']); ?>"><?php echo report_e($r['status']); ?></span></td>
              <td>
                <a class="btn btn-primary btn-sm" href="oca_review_report.php?report_id=<?php echo (int) $r['report_id']; ?>">
                  <?php echo $r['status'] === 'Submitted' ? 'Review Report' : 'View / Update'; ?>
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
report_render_footer();
