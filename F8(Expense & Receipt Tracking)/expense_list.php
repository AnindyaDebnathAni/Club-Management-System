<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';
require_once __DIR__ . '/expense_lib.php';

$user = exp_require_club_member();
$budgetId = isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0;

if ($budgetId <= 0) {
    exp_render_error_page(400, 'Missing Budget Request', 'Please select a Budget Request from your Budget Overview.', 'budget_overview.php', 'Back to Budget Overview');
}

$summary = exp_get_budget_summary($conn, $budgetId);
if (!$summary) {
    exp_render_error_page(404, 'Budget Request Not Found', 'The selected Budget Request does not exist.', 'budget_overview.php', 'Back to Budget Overview');
}
if ((int) $summary['club_id'] !== $user['club_id']) {
    exp_render_error_page(403, '403 - Access Denied', 'You can only view expenses belonging to your own club.', 'budget_overview.php', 'Back to Budget Overview');
}

$categoryFilter = trim((string) ($_GET['category'] ?? ''));
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));
$showVoided = isset($_GET['show_voided']) && $_GET['show_voided'] === '1';

$where = ["ex.budget_id = ?", "ex.entry_type = 'ACTUAL'"];
$types = 'i';
$params = [$budgetId];

if (!$showVoided) {
    $where[] = 'ex.is_voided = 0';
}
if ($categoryFilter !== '') {
    $where[] = 'ex.category = ?';
    $types .= 's';
    $params[] = $categoryFilter;
}
if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $where[] = 'ex.expense_date >= ?';
    $types .= 's';
    $params[] = $fromDate;
} else {
    $fromDate = '';
}
if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $where[] = 'ex.expense_date <= ?';
    $types .= 's';
    $params[] = $toDate;
} else {
    $toDate = '';
}

$catStmt = $conn->prepare("SELECT DISTINCT category FROM Expense WHERE budget_id = ? AND entry_type = 'ACTUAL' ORDER BY category ASC");
$catStmt->bind_param('i', $budgetId);
$catStmt->execute();
$categories = $catStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$catStmt->close();

$listSql = 'SELECT ex.*, p.full_name AS creator_name
            FROM Expense ex
            LEFT JOIN Person p ON p.person_id = ex.created_by
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ex.expense_date DESC, ex.expense_id DESC';
$stmt = $conn->prepare($listSql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$expenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$isEligible = exp_is_budget_eligible($summary);
$barWidth = $summary['usage_percent'] !== null ? min(100, max(0, $summary['usage_percent'])) : 0;
$barClass = $summary['financial_status'] === 'Overspent' ? 'over' : ($summary['financial_status'] === 'Fully utilized' ? 'warn' : '');

exp_render_header('Expenses - Budget #' . $budgetId, 'overview');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Expenses: <?php echo exp_e($summary['event_title']); ?></h1>
      <p class="muted">Budget Request #<?php echo $budgetId; ?> (OCA Status: <?php echo exp_e($summary['status']); ?>)</p>
    </div>
    <div class="actions-row" style="margin-top:0;">
      <?php if ($isEligible): ?>
        <a class="btn btn-primary" href="expense_form.php?budget_id=<?php echo $budgetId; ?>">+ Add Expense</a>
      <?php endif; ?>
      <a class="btn" href="budget_overview.php">&larr; Back to Overview</a>
    </div>
  </div>

  <?php if ($summary['financial_status'] === 'Overspent'): ?>
    <div class="alert alert-error" role="alert">
      <strong>OVERSPENDING ALERT:</strong> Actual recorded expenses exceed the approved budget by
      <strong><?php echo exp_e(exp_money($summary['overspent'])); ?></strong>.
      (Approved: <?php echo exp_e(exp_money($summary['approved_amount'])); ?> |
       Total Spent: <?php echo exp_e(exp_money($summary['total_spent'])); ?>)
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box"><strong>Approved Budget</strong><div class="val"><?php echo exp_e(exp_money($summary['approved_amount'])); ?></div><span class="muted small">Requested: <?php echo exp_e(exp_money($summary['requested_amount'])); ?></span></div>
    <div class="meta-box"><strong>Total Expenses (SQL SUM)</strong><div class="val"><?php echo exp_e(exp_money($summary['total_spent'])); ?></div><span class="muted small"><?php echo (int) $summary['expense_count']; ?> active item(s)</span></div>
    <div class="meta-box"><strong>Remaining Budget</strong><div class="val <?php echo $summary['remaining'] < 0 ? 'neg' : ''; ?>"><?php echo exp_e(exp_money($summary['remaining'])); ?></div></div>
    <div class="meta-box"><strong>Budget Usage</strong><div class="val"><?php echo $summary['usage_percent'] !== null ? exp_e((string) $summary['usage_percent']) . '%' : 'N/A'; ?></div></div>
    <div class="meta-box"><strong>Financial Status</strong><div style="margin-top:4px;"><?php echo exp_financial_badge($summary['financial_status']); ?></div></div>
  </div>

  <?php if ($summary['usage_percent'] !== null): ?>
    <div class="progress-track">
      <div class="progress-fill <?php echo $barClass; ?>" style="width:<?php echo $barWidth; ?>%;"></div>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Recorded Actual Expenses</h2>

  <form method="GET" class="filter-grid" style="margin-bottom:14px;">
    <input type="hidden" name="budget_id" value="<?php echo $budgetId; ?>">

    <div>
      <label for="category">Category</label>
      <select id="category" name="category">
        <option value="">All Categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?php echo exp_e($c['category']); ?>" <?php echo $categoryFilter === $c['category'] ? 'selected' : ''; ?>>
            <?php echo exp_e($c['category']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label for="from_date">From Date</label>
      <input type="date" id="from_date" name="from_date" value="<?php echo exp_e($fromDate); ?>">
    </div>

    <div>
      <label for="to_date">To Date</label>
      <input type="date" id="to_date" name="to_date" value="<?php echo exp_e($toDate); ?>">
    </div>

    <div>
      <label class="checkbox-row" style="padding:9px 0;">
        <input type="checkbox" name="show_voided" value="1" <?php echo $showVoided ? 'checked' : ''; ?>>
        <span>Show voided entries</span>
      </label>
    </div>

    <div class="actions-row" style="margin-top:0;">
      <button type="submit" class="btn btn-primary">Filter</button>
      <a class="btn" href="expense_list.php?budget_id=<?php echo $budgetId; ?>">Reset</a>
    </div>
  </form>

  <?php if (empty($expenses)): ?>
    <div class="alert alert-info">No actual expenses match your filter for this Budget Request.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Expense Item</th>
            <th>Category</th>
            <th>Date</th>
            <th>Vendor</th>
            <th class="num">Amount</th>
            <th>Receipt</th>
            <th>Recorded</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($expenses as $ex): ?>
            <?php $isVoided = (int) $ex['is_voided'] === 1; ?>
            <tr class="<?php echo $isVoided ? 'voided-row' : ''; ?>">
              <td>
                <strong><?php echo exp_e($ex['expense_title'] ?: $ex['description']); ?></strong>
                <?php if ($isVoided): ?>
                  <br><span class="badge badge-none">[VOIDED]</span>
                <?php endif; ?>
              </td>
              <td><?php echo exp_e($ex['category']); ?></td>
              <td><?php echo exp_e($ex['expense_date'] ?: '-'); ?></td>
              <td><?php echo exp_e($ex['vendor_name'] ?: '-'); ?></td>
              <td class="num"><?php echo exp_e(exp_money($ex['amount'])); ?></td>
              <td>
                <?php if (!empty($ex['receipt_stored_name'])): ?>
                  <a class="btn btn-sm" href="view_receipt.php?expense_id=<?php echo (int) $ex['expense_id']; ?>" target="_blank" rel="noopener">View Receipt</a>
                <?php else: ?>
                  <span class="muted small">No receipt</span>
                <?php endif; ?>
              </td>
              <td class="small">
                <?php echo exp_e($ex['created_at']); ?><br>
                <span class="muted"><?php echo exp_e($ex['creator_name'] ?: '-'); ?></span>
              </td>
              <td>
                <div class="actions-row" style="margin-top:0;">
                  <a class="btn btn-sm" href="expense_details.php?expense_id=<?php echo (int) $ex['expense_id']; ?>">Details</a>
                  <?php if (!$isVoided && $isEligible): ?>
                    <a class="btn btn-primary btn-sm" href="expense_form.php?expense_id=<?php echo (int) $ex['expense_id']; ?>">Edit</a>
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
<?php
exp_render_footer();
