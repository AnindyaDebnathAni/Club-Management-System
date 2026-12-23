<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';
require_once __DIR__ . '/expense_lib.php';

$user = exp_require_oca();
$budgetId = isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0;

if ($budgetId <= 0) {
    exp_render_error_page(400, 'Invalid Budget ID', 'Please select a Budget Request from OCA Expense Monitoring.', 'oca_expenses.php', 'Back to Monitoring');
}

$summary = exp_get_budget_summary($conn, $budgetId);
if (!$summary) {
    exp_render_error_page(404, 'Budget Request Not Found', 'The requested Budget Request does not exist.', 'oca_expenses.php', 'Back to Monitoring');
}

$stmt = $conn->prepare(
    "SELECT ex.*, p.full_name AS creator_name
     FROM Expense ex
     LEFT JOIN Person p ON p.person_id = ex.created_by
     WHERE ex.budget_id = ? AND ex.entry_type = 'ACTUAL'
     ORDER BY ex.is_voided ASC, ex.expense_date DESC, ex.expense_id DESC"
);
$stmt->bind_param('i', $budgetId);
$stmt->execute();
$expenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

exp_render_header('OCA Budget #' . $budgetId . ' Expenses', 'oca');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Budget #<?php echo $budgetId; ?>: <?php echo exp_e($summary['event_title']); ?></h1>
      <p class="muted">
        <?php echo exp_e($summary['club_name']); ?> &middot; Event Date: <?php echo exp_e($summary['event_date']); ?> &middot;
        Budget Approval Status: <?php echo exp_e($summary['status']); ?> (Read-only OCA monitoring view)
      </p>
    </div>
    <a class="btn" href="oca_expenses.php">&larr; Back to Monitoring</a>
  </div>

  <?php if ($summary['financial_status'] === 'Overspent'): ?>
    <div class="alert alert-error" role="alert">
      <strong>OVERSPENDING ALERT:</strong>
      <?php echo exp_e($summary['club_name']); ?> exceeded its approved budget for
      <strong><?php echo exp_e($summary['event_title']); ?></strong> by
      <strong><?php echo exp_e(exp_money($summary['overspent'])); ?></strong>.
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box"><strong>Originally Requested</strong><div class="val muted"><?php echo exp_e(exp_money($summary['requested_amount'])); ?></div></div>
    <div class="meta-box"><strong>Approved Budget</strong><div class="val"><?php echo exp_e(exp_money($summary['approved_amount'])); ?></div></div>
    <div class="meta-box"><strong>Total Actual Expenses</strong><div class="val"><?php echo exp_e(exp_money($summary['total_spent'])); ?></div></div>
    <div class="meta-box"><strong>Remaining Funds</strong><div class="val <?php echo $summary['remaining'] < 0 ? 'neg' : ''; ?>"><?php echo exp_e(exp_money($summary['remaining'])); ?></div></div>
    <div class="meta-box"><strong>Usage %</strong><div class="val"><?php echo $summary['usage_percent'] !== null ? exp_e((string) $summary['usage_percent']) . '%' : 'N/A'; ?></div></div>
    <div class="meta-box"><strong>Financial Status</strong><div style="margin-top:4px;"><?php echo exp_financial_badge($summary['financial_status']); ?></div></div>
  </div>
</div>

<div class="card">
  <h2>All Recorded Actual Expenses (Including Voided History)</h2>

  <?php if (empty($expenses)): ?>
    <div class="alert alert-info">No actual expenses have been recorded for this Budget Request yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Expense Item</th>
            <th>Category</th>
            <th>Date</th>
            <th>Vendor</th>
            <th class="num">Amount</th>
            <th>Receipt</th>
            <th>Recorded By</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($expenses as $ex): ?>
            <?php $isVoided = (int) $ex['is_voided'] === 1; ?>
            <tr class="<?php echo $isVoided ? 'voided-row' : ''; ?>">
              <td>#<?php echo (int) $ex['expense_id']; ?></td>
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
                  <a class="btn btn-sm" href="view_receipt.php?expense_id=<?php echo (int) $ex['expense_id']; ?>" target="_blank" rel="noopener">View</a>
                <?php else: ?>
                  <span class="muted small">None</span>
                <?php endif; ?>
              </td>
              <td class="small">
                <?php echo exp_e($ex['creator_name'] ?: '-'); ?><br>
                <span class="muted"><?php echo exp_e($ex['created_at']); ?></span>
              </td>
              <td>
                <a class="btn btn-sm" href="oca_expense_details.php?expense_id=<?php echo (int) $ex['expense_id']; ?>">Details</a>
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
