<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';
require_once __DIR__ . '/expense_lib.php';

$user = exp_require_oca();
$expenseId = isset($_GET['expense_id']) ? (int) $_GET['expense_id'] : 0;

if ($expenseId <= 0) {
    exp_render_error_page(400, 'Invalid Expense ID', 'Please select an expense record from OCA Expense Monitoring.', 'oca_expenses.php', 'Back to Monitoring');
}

$sql = "SELECT ex.*, br.status AS budget_status, br.allocated_amount, br.requested_amount,
               e.club_id, e.title AS event_title, e.event_date, c.club_name,
               cr.full_name AS creator_name, up.full_name AS updater_name, vd.full_name AS voider_name
        FROM Expense ex
        INNER JOIN Budget_Request br ON br.budget_id = ex.budget_id
        INNER JOIN Event e ON e.event_id = br.event_id
        INNER JOIN Club c ON c.club_id = e.club_id
        LEFT JOIN Person cr ON cr.person_id = ex.created_by
        LEFT JOIN Person up ON up.person_id = ex.updated_by
        LEFT JOIN Person vd ON vd.person_id = ex.voided_by
        WHERE ex.expense_id = ? AND ex.entry_type = 'ACTUAL'
        LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $expenseId);
$stmt->execute();
$expense = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$expense) {
    exp_render_error_page(404, 'Expense Not Found', 'The requested expense record does not exist.', 'oca_expenses.php', 'Back to Monitoring');
}

$summary = exp_get_budget_summary($conn, (int) $expense['budget_id']);
$audStmt = $conn->prepare(
    'SELECT a.*, p.full_name AS actor_name
     FROM Expense_Audit_Log a
     LEFT JOIN Person p ON p.person_id = a.changed_by
     WHERE a.expense_id = ?
     ORDER BY a.created_at DESC, a.audit_id DESC'
);
$audStmt->bind_param('i', $expenseId);
$audStmt->execute();
$auditLogs = $audStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$audStmt->close();

exp_render_header('OCA View Expense #' . $expenseId, 'oca');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Expense #<?php echo $expenseId; ?>: <?php echo exp_e($expense['expense_title'] ?: $expense['description']); ?></h1>
      <p class="muted"><?php echo exp_e($expense['club_name']); ?> &middot; <?php echo exp_e($expense['event_title']); ?> (Budget #<?php echo (int) $expense['budget_id']; ?>)</p>
    </div>
    <a class="btn" href="oca_budget_expenses.php?budget_id=<?php echo (int) $expense['budget_id']; ?>">&larr; Back to Budget Expenses</a>
  </div>

  <?php if ((int) $expense['is_voided'] === 1): ?>
    <div class="alert alert-warning">
      <strong>VOIDED EXPENSE</strong> (excluded from active SQL <code>SUM()</code> total; preserved for audit trail).<br>
      Reason: <?php echo exp_e($expense['voided_reason'] ?: '-'); ?> &middot;
      By <?php echo exp_e($expense['voider_name'] ?: '-'); ?> on <?php echo exp_e($expense['voided_at'] ?: '-'); ?>
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box"><strong>Amount</strong><div class="val"><?php echo exp_e(exp_money($expense['amount'])); ?></div></div>
    <div class="meta-box"><strong>Category</strong><div><?php echo exp_e($expense['category']); ?></div></div>
    <div class="meta-box"><strong>Expense Date</strong><div><?php echo exp_e($expense['expense_date'] ?: '-'); ?></div></div>
    <div class="meta-box"><strong>Vendor</strong><div><?php echo exp_e($expense['vendor_name'] ?: '-'); ?></div></div>
    <div class="meta-box"><strong>Recorded By</strong><div><?php echo exp_e($expense['creator_name'] ?: '-'); ?><br><span class="muted small"><?php echo exp_e($expense['created_at']); ?></span></div></div>
    <div class="meta-box"><strong>Last Updated</strong><div><?php echo exp_e($expense['updater_name'] ?: '-'); ?><br><span class="muted small"><?php echo exp_e($expense['updated_at']); ?></span></div></div>
  </div>

  <h3>Description</h3>
  <div class="text-block"><?php echo exp_e($expense['description']); ?></div>

  <h3>Additional Notes</h3>
  <div class="text-block"><?php echo !empty($expense['notes']) ? exp_e($expense['notes']) : 'None.'; ?></div>

  <h3>Supporting Receipt / Invoice</h3>
  <?php if (empty($expense['receipt_stored_name'])): ?>
    <p class="muted">No receipt attached to this expense.</p>
  <?php else: ?>
    <?php $isImage = str_starts_with((string) $expense['receipt_mime_type'], 'image/'); ?>
    <?php if ($isImage): ?>
      <img class="receipt-preview" src="view_receipt.php?expense_id=<?php echo $expenseId; ?>" alt="Receipt for expense #<?php echo $expenseId; ?>">
    <?php endif; ?>
    <p>
      <strong><?php echo exp_e($expense['receipt_original_name']); ?></strong>
      <span class="muted small">(<?php echo exp_e($expense['receipt_mime_type']); ?> &middot; <?php echo exp_e(exp_format_bytes((int) $expense['receipt_size'])); ?>)</span>
    </p>
    <div class="actions-row" style="margin-top:6px;">
      <a class="btn btn-sm" href="view_receipt.php?expense_id=<?php echo $expenseId; ?>" target="_blank" rel="noopener">Open Receipt</a>
      <a class="btn btn-sm" href="view_receipt.php?expense_id=<?php echo $expenseId; ?>&download=1">Download Receipt</a>
    </div>
  <?php endif; ?>
</div>

<?php if ($summary !== null): ?>
  <div class="card">
    <h2>Budget #<?php echo (int) $summary['budget_id']; ?> Summary</h2>
    <div class="meta-grid">
      <div class="meta-box"><strong>Approved Budget</strong><div class="val"><?php echo exp_e(exp_money($summary['approved_amount'])); ?></div></div>
      <div class="meta-box"><strong>Total Spent</strong><div class="val"><?php echo exp_e(exp_money($summary['total_spent'])); ?></div></div>
      <div class="meta-box"><strong>Remaining</strong><div class="val <?php echo $summary['remaining'] < 0 ? 'neg' : ''; ?>"><?php echo exp_e(exp_money($summary['remaining'])); ?></div></div>
      <div class="meta-box"><strong>Status</strong><div style="margin-top:4px;"><?php echo exp_financial_badge($summary['financial_status']); ?></div></div>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <h2>Change &amp; Audit History</h2>
  <?php if (empty($auditLogs)): ?>
    <p class="muted">No audit history entries recorded.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>When</th>
            <th>Action</th>
            <th>Changed By</th>
            <th>Amount Change</th>
            <th>Date Change</th>
            <th>Note</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($auditLogs as $log): ?>
            <tr>
              <td><?php echo exp_e($log['created_at']); ?></td>
              <td><strong><?php echo exp_e($log['action_type']); ?></strong></td>
              <td><?php echo exp_e($log['actor_name'] ?: '-'); ?></td>
              <td>
                <?php echo $log['old_amount'] !== null ? exp_e(exp_money($log['old_amount'])) : '-'; ?>
                &rarr;
                <?php echo $log['new_amount'] !== null ? exp_e(exp_money($log['new_amount'])) : '-'; ?>
              </td>
              <td><?php echo exp_e(($log['old_date'] ?: '-') . ' → ' . ($log['new_date'] ?: '-')); ?></td>
              <td><?php echo exp_e($log['note'] ?: '-'); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
exp_render_footer();
