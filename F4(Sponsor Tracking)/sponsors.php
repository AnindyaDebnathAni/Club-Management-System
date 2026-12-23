<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/sponsor_guard.php';
require_once __DIR__ . '/sponsor_lib.php';

$user = sp_require_club_member();
$clubId = (int) $user['club_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!sp_verify_csrf($_POST['csrf_token'] ?? null)) {
        sp_set_flash('error', 'Security token verification failed. Please try again.');
    } else {
        $sponsorId = (int) ($_POST['sponsor_id'] ?? 0);
        $result = sp_delete_sponsor($conn, $user, $sponsorId);
        if ($result['ok']) {
            sp_set_flash('success', 'Sponsor removed. Linked event records were preserved untouched.');
        } else {
            sp_set_flash('error', $result['error']);
        }
    }
    header('Location: sponsors.php');
    exit;
}

$search = trim((string) ($_GET['search'] ?? ''));
$eventFilter = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;

$evStmt = $conn->prepare('SELECT event_id, title, event_date, status FROM Event WHERE club_id = ? ORDER BY event_date DESC, event_id DESC');
$evStmt->bind_param('i', $clubId);
$evStmt->execute();
$clubEvents = $evStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$evStmt->close();

$where = ['s.club_id = ?'];
$types = 'i';
$params = [$clubId];

if ($search !== '') {
    $where[] = '(s.sponsor_name LIKE ? OR s.contact_person LIKE ? OR s.sponsorship_coverage LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($eventFilter > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM Event_Sponsor es2 WHERE es2.sponsor_id = s.sponsor_id AND es2.event_id = ?)';
    $types .= 'i';
    $params[] = $eventFilter;
}

$sql = "SELECT s.*,
               (SELECT COUNT(*) FROM Event_Sponsor es WHERE es.sponsor_id = s.sponsor_id) AS linked_event_count
        FROM Sponsor s
        WHERE " . implode(' AND ', $where) . "
        ORDER BY s.sponsor_name ASC, s.sponsor_id DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$sponsors = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

sp_render_header('My Club Sponsors', 'sponsors');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>My Club's External Sponsors</h1>
      <p class="muted">Track external sponsors, contact information, cash or non-cash coverage, and the events they support.</p>
    </div>
    <a class="btn btn-primary" href="sponsor_form.php">+ Add Sponsor</a>
  </div>

  <form method="GET" class="filter-grid">
    <div>
      <label for="search">Search Sponsors</label>
      <input type="text" id="search" name="search" placeholder="Name, contact, or coverage..." value="<?php echo sp_e($search); ?>">
    </div>
    <div>
      <label for="event_id">Filter by Linked Event</label>
      <select id="event_id" name="event_id">
        <option value="0">All Events</option>
        <?php foreach ($clubEvents as $ev): ?>
          <option value="<?php echo (int) $ev['event_id']; ?>" <?php echo $eventFilter === (int) $ev['event_id'] ? 'selected' : ''; ?>>
            <?php echo sp_e($ev['title'] . ' (' . $ev['event_date'] . ')'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="actions-row" style="margin-top:0;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a class="btn" href="sponsors.php">Reset</a>
    </div>
  </form>
</div>

<div class="card">
  <h2>Sponsor Records (<?php echo count($sponsors); ?>)</h2>

  <?php if (empty($sponsors)): ?>
    <div class="alert alert-info">
      No sponsors found for your club yet. Click <strong>+ Add Sponsor</strong> to log your first sponsor.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Sponsor Name</th>
            <th>Contact</th>
            <th>Sponsorship Coverage</th>
            <th>Linked Events</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($sponsors as $s): ?>
            <?php $sid = (int) $s['sponsor_id']; ?>
            <tr>
              <td><strong><?php echo sp_e($s['sponsor_name']); ?></strong></td>
              <td class="small">
                <?php if (!empty($s['contact_person'])): ?>
                  <?php echo sp_e($s['contact_person']); ?><br>
                <?php endif; ?>
                <?php if (!empty($s['contact_email'])): ?>
                  <?php echo sp_e($s['contact_email']); ?><br>
                <?php endif; ?>
                <?php if (!empty($s['contact_phone'])): ?>
                  <?php echo sp_e($s['contact_phone']); ?>
                <?php endif; ?>
                <?php if (empty($s['contact_person']) && empty($s['contact_email']) && empty($s['contact_phone'])): ?>
                  <span class="muted">No contact details added</span>
                <?php endif; ?>
              </td>
              <td><?php echo sp_e(mb_strimwidth((string) $s['sponsorship_coverage'], 0, 110, '...')); ?></td>
              <td>
                <?php if ((int) $s['linked_event_count'] === 0): ?>
                  <span class="badge badge-none">[0 linked events]</span>
                <?php else: ?>
                  <span class="badge badge-ok">[<?php echo (int) $s['linked_event_count']; ?> event(s)]</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="actions-row" style="margin-top:0;">
                  <a class="btn btn-sm" href="sponsor_detail.php?sponsor_id=<?php echo $sid; ?>">View</a>
                  <a class="btn btn-primary btn-sm" href="sponsor_form.php?sponsor_id=<?php echo $sid; ?>">Edit</a>
                  <form method="POST" class="inline-form"
                        data-confirm="Remove sponsor '<?php echo sp_e($s['sponsor_name']); ?>'? Linked events will NOT be deleted.">
                    <input type="hidden" name="csrf_token" value="<?php echo sp_e(sp_csrf_token()); ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="sponsor_id" value="<?php echo $sid; ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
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

<script src="assets/sponsor.js"></script>
<?php
sp_render_footer();
