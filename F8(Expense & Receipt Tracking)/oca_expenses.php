<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';
require_once __DIR__ . '/expense_lib.php';

$user = exp_require_oca();

$clubFilter = isset($_GET['club_id']) ? (int) $_GET['club_id'] : 0;
$statusFilter = trim((string) ($_GET['fin_status'] ?? 'ALL'));
$eventSearch = trim((string) ($_GET['event_search'] ?? ''));
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));

$allowedFin = ['ALL', 'Overspent', 'Within budget', 'Fully utilized', 'No expenses recorded'];
if (!in_array($statusFilter, $allowedFin, true)) {
    $statusFilter = 'ALL';
}

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$clubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$where = ["(LOWER(TRIM(br.status)) IN ('approved', 'partially approved') OR EXISTS (SELECT 1 FROM Expense x WHERE x.budget_id = br.budget_id AND x.entry_type = 'ACTUAL'))"];
$types = '';
$params = [];

if ($clubFilter > 0) {
    $where[] = 'e.club_id = ?';
    $types .= 'i';
    $params[] = $clubFilter;
}
if ($eventSearch !== '') {
    $where[] = 'e.title LIKE ?';
    $types .= 's';
    $params[] = '%' . $eventSearch . '%';
}
if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $where[] = 'e.event_date >= ?';
    $types .= 's';
    $params[] = $fromDate;
} else {
    $fromDate = '';
}
if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $where[] = 'e.event_date <= ?';
    $types .= 's';
    $params[] = $toDate;
} else {
    $toDate = '';
}

$sql = "SELECT br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
               br.status AS budget_status, e.title AS event_title, e.event_date,
               c.club_id, c.club_name,
               COALESCE(SUM(CASE WHEN ex.entry_type = 'ACTUAL' AND ex.is_voided = 0 THEN ex.amount ELSE 0 END), 0) AS total_spent,
               SUM(CASE WHEN ex.entry_type = 'ACTUAL' AND ex.is_voided = 0 THEN 1 ELSE 0 END) AS expense_count
        FROM Budget_Request br
        INNER JOIN Event e ON e.event_id = br.event_id
        INNER JOIN Club c ON c.club_id = e.club_id
        LEFT JOIN Expense ex ON ex.budget_id = br.budget_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
                 br.status, e.title, e.event_date, c.club_id, c.club_name
        ORDER BY e.event_date DESC, br.budget_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rawRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$rows = [];
$overspentAlerts = [];
$totalAllocatedAll = 0.0;
$totalSpentAll = 0.0;

foreach ($rawRows as $r) {
    $approved = $r['allocated_amount'] !== null ? (float) $r['allocated_amount'] : 0.0;
    $spent = (float) $r['total_spent'];
    $count = (int) $r['expense_count'];
    $fin = exp_compute_financials($approved, $spent, $count);
    $item = array_merge($r, $fin);

    if ($statusFilter !== 'ALL' && $item['financial_status'] !== $statusFilter) {
        continue;
    }
    $rows[] = $item;
    $totalAllocatedAll += $item['approved_amount'];
    $totalSpentAll += $item['total_spent'];
    if ($item['financial_status'] === 'Overspent') {
        $overspentAlerts[] = $item;
    }
}

exp_render_header('OCA Expense Monitoring', 'oca');
?>
<div class="card">
  <h1>OCA Expense &amp; Receipt Monitoring</h1>
  <p class="muted">
    Monitor actual spending across all university clubs against their <strong>OCA-approved budget allocations</strong>.
    All totals are computed live via SQL <code>SUM()</code>.
  </p>

  <div class="meta-grid" style="margin-top:14px;">
    <div class="meta-box"><strong>Budgets Shown</strong><div class="val"><?php echo count($rows); ?></div></div>
    <div class="meta-box"><strong>Combined Approved Budgets</strong><div class="val"><?php echo exp_e(exp_money($totalAllocatedAll)); ?></div></div>
    <div class="meta-box"><strong>Combined Actual Spending</strong><div class="val"><?php echo exp_e(exp_money($totalSpentAll)); ?></div></div>
    <div class="meta-box"><strong>Overspent Budgets</strong><div class="val <?php echo count($overspentAlerts) > 0 ? 'neg' : ''; ?>"><?php echo count($overspentAlerts); ?></div></div>
  </div>

  <?php if (!empty($overspentAlerts)): ?>
    <div class="alert alert-error" role="alert">
      <strong>OVERSPENDING ALERTS (<?php echo count($overspentAlerts); ?>):</strong>
      <ul style="margin:6px 0 0; padding-left:20px;">
        <?php foreach ($overspentAlerts as $ov): ?>
          <li>
            <strong><?php echo exp_e($ov['club_name']); ?></strong> &mdash;
            <?php echo exp_e($ov['event_title']); ?> (Budget #<?php echo (int) $ov['budget_id']; ?>):
            Approved <?php echo exp_e(exp_money($ov['approved_amount'])); ?>,
            Spent <?php echo exp_e(exp_money($ov['total_spent'])); ?>,
            <strong>Exceeded by <?php echo exp_e(exp_money($ov['overspent'])); ?></strong>.
            <a href="oca_budget_expenses.php?budget_id=<?php echo (int) $ov['budget_id']; ?>">Inspect</a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="GET" class="filter-grid">
    <div>
      <label for="club_id">Club</label>
      <select id="club_id" name="club_id">
        <option value="0">All Clubs</option>
        <?php foreach ($clubs as $c): ?>
          <option value="<?php echo (int) $c['club_id']; ?>" <?php echo $clubFilter === (int) $c['club_id'] ? 'selected' : ''; ?>>
            <?php echo exp_e($c['club_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label for="fin_status">Financial Status</label>
      <select id="fin_status" name="fin_status">
        <option value="ALL" <?php echo $statusFilter === 'ALL' ? 'selected' : ''; ?>>All Statuses</option>
        <option value="Overspent" <?php echo $statusFilter === 'Overspent' ? 'selected' : ''; ?>>Overspent</option>
        <option value="Within budget" <?php echo $statusFilter === 'Within budget' ? 'selected' : ''; ?>>Within budget</option>
        <option value="Fully utilized" <?php echo $statusFilter === 'Fully utilized' ? 'selected' : ''; ?>>Fully utilized</option>
        <option value="No expenses recorded" <?php echo $statusFilter === 'No expenses recorded' ? 'selected' : ''; ?>>No expenses recorded</option>
      </select>
    </div>

    <div>
      <label for="event_search">Event Name</label>
      <input type="text" id="event_search" name="event_search" placeholder="Search event..." value="<?php echo exp_e($eventSearch); ?>">
    </div>

    <div>
      <label for="from_date">Event From</label>
      <input type="date" id="from_date" name="from_date" value="<?php echo exp_e($fromDate); ?>">
    </div>

    <div>
      <label for="to_date">Event To</label>
      <input type="date" id="to_date" name="to_date" value="<?php echo exp_e($toDate); ?>">
    </div>

    <div class="actions-row" style="margin-top:0;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a class="btn" href="oca_expenses.php">Reset</a>
    </div>
  </form>
</div>

<div class="card">
  <h2>Budget Financial Summaries (<?php echo count($rows); ?>)</h2>

  <?php if (empty($rows)): ?>
    <div class="alert alert-info">No approved budgets or recorded expenses match your filters.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Club</th>
            <th>Event</th>
            <th>Budget #</th>
            <th class="num">Approved Budget</th>
            <th class="num">Total Expenses</th>
            <th class="num">Remaining</th>
            <th class="num">Overspent</th>
            <th>Usage</th>
            <th>Financial Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><strong><?php echo exp_e($r['club_name']); ?></strong></td>
              <td>
                <?php echo exp_e($r['event_title']); ?><br>
                <span class="muted small"><?php echo exp_e($r['event_date']); ?></span>
              </td>
              <td>#<?php echo (int) $r['budget_id']; ?><br><span class="muted small"><?php echo exp_e($r['budget_status']); ?></span></td>
              <td class="num"><?php echo exp_e(exp_money($r['approved_amount'])); ?></td>
              <td class="num"><?php echo exp_e(exp_money($r['total_spent'])); ?></td>
              <td class="num <?php echo $r['remaining'] < 0 ? 'neg' : ''; ?>"><?php echo exp_e(exp_money($r['remaining'])); ?></td>
              <td class="num <?php echo $r['overspent'] > 0 ? 'neg' : 'muted'; ?>">
                <?php echo $r['overspent'] > 0 ? exp_e(exp_money($r['overspent'])) : '-'; ?>
              </td>
              <td><?php echo $r['usage_percent'] !== null ? exp_e((string) $r['usage_percent']) . '%' : 'N/A'; ?></td>
              <td><?php echo exp_financial_badge($r['financial_status']); ?></td>
              <td>
                <a class="btn btn-primary btn-sm" href="oca_budget_expenses.php?budget_id=<?php echo (int) $r['budget_id']; ?>">
                  View Expenses (<?php echo (int) $r['expense_count']; ?>)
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
exp_render_footer();
