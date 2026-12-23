<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/sponsor_guard.php';

$user = sp_require_oca();

$clubFilter = isset($_GET['club_id']) ? (int) $_GET['club_id'] : 0;
$search = trim((string) ($_GET['search'] ?? ''));

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$clubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$where = [];
$types = '';
$params = [];

if ($clubFilter > 0) {
    $where[] = 's.club_id = ?';
    $types .= 'i';
    $params[] = $clubFilter;
}
if ($search !== '') {
    $where[] = '(s.sponsor_name LIKE ? OR s.contact_person LIKE ? OR s.sponsorship_coverage LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = "SELECT s.*, c.club_name,
               (SELECT COUNT(*) FROM Event_Sponsor es WHERE es.sponsor_id = s.sponsor_id) AS linked_event_count
        FROM Sponsor s
        INNER JOIN Club c ON c.club_id = s.club_id";
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY c.club_name ASC, s.sponsor_name ASC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$sponsors = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

sp_render_header('OCA Sponsor Overview', 'oca');
?>
<div class="card">
  <h1>All Club Sponsors (OCA Read-Only View)</h1>
  <p class="muted">Inspect external sponsor records across all university clubs. Club-owned sponsor records can only be edited by the owning club.</p>

  <form method="GET" class="filter-grid">
    <div>
      <label for="club_id">Club</label>
      <select id="club_id" name="club_id">
        <option value="0">All Clubs</option>
        <?php foreach ($clubs as $c): ?>
          <option value="<?php echo (int) $c['club_id']; ?>" <?php echo $clubFilter === (int) $c['club_id'] ? 'selected' : ''; ?>>
            <?php echo sp_e($c['club_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="search">Search</label>
      <input type="text" id="search" name="search" placeholder="Sponsor, contact, or coverage..." value="<?php echo sp_e($search); ?>">
    </div>
    <div class="actions-row" style="margin-top:0;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a class="btn" href="oca_sponsors.php">Reset</a>
    </div>
  </form>
</div>

<div class="card">
  <h2>Sponsor Records (<?php echo count($sponsors); ?>)</h2>

  <?php if (empty($sponsors)): ?>
    <div class="alert alert-info">No sponsors match your filters.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Club</th><th>Sponsor Name</th><th>Contact</th><th>Coverage</th><th>Linked Events</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($sponsors as $s): ?>
            <tr>
              <td><strong><?php echo sp_e($s['club_name']); ?></strong></td>
              <td><strong><?php echo sp_e($s['sponsor_name']); ?></strong></td>
              <td class="small">
                <?php echo sp_e($s['contact_person'] ?: '-'); ?><br>
                <?php echo sp_e($s['contact_email'] ?: ''); ?>
                <?php echo !empty($s['contact_phone']) ? ' · ' . sp_e($s['contact_phone']) : ''; ?>
              </td>
              <td><?php echo sp_e(mb_strimwidth((string) $s['sponsorship_coverage'], 0, 110, '...')); ?></td>
              <td><?php echo (int) $s['linked_event_count']; ?> event(s)</td>
              <td><a class="btn btn-sm" href="oca_sponsor_detail.php?sponsor_id=<?php echo (int) $s['sponsor_id']; ?>">View</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
sp_render_footer();
