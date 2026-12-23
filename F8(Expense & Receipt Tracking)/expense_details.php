<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';
require_once __DIR__ . '/expense_lib.php';

$user = exp_require_club_member();
$expenseId = isset($_GET['expense_id']) ? (int) $_GET['expense_id'] : (isset($_POST['expense_id']) ? (int) $_POST['expense_id'] : 0);

if ($expenseId <= 0) {
    exp_render_error_page(400, 'Invalid Expense ID', 'Please select a valid expense record.', 'budget_overview.php', 'Back to Budget Overview');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'void') {
    if (!exp_verify_csrf($_POST['csrf_token'] ?? null)) {
        exp_set_flash('error', 'Security token verification failed. Please try again.');
    } else {
        $reason = trim((string) ($_POST['void_reason'] ?? ''));
        $result = exp_void_expense($conn, $user, $expenseId, $reason);
        if ($result['ok']) {
            exp_set_flash('success', 'Expense #' . $expenseId . ' was voided (audit history preserved) and budget totals recalculated.');
        } else {
            exp_set_flash('error', $result['error']);
        }
    }
    header('Location: expense_details.php?expense_id=' . $expenseId);
    exit;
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
    exp_render_error_page(404, 'Expense Not Found', 'The requested expense record does not exist.', 'budget_overview.php', 'Back to Budget Overview');
}
if ((int) $expense['club_id'] !== $user['club_id']) {
    exp_render_error_page(403, '403 - Access Denied', 'You do not have permission to view another club\'s expense.', 'budget_overview.php', 'Back to Budget Overview');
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

$isVoided = (int) $expense['is_voided'] === 1;
$isEligible = $summary !== null && exp_is_budget_eligible($summary);

exp_render_header('Expense #' . $expenseId, 'overview');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Expense #<?php echo $expenseId; ?>: <?php echo exp_e($expense['expense_title'] ?: $expense['description']); ?></h1>
      <p class="muted"><?php echo exp_e($expense['event_title']); ?> &middot; Budget Request #<?php echo (int) $expense['budget_id']; ?></p>
    </div>
    <div class="actions-row" style="margin-top:0;">
      <?php if (!$isVoided && $isEligible): ?>
        <a class="btn btn-primary" href="expense_form.php?expense_id=<?php echo $expenseId; ?>">Edit Expense</a>
      <?php endif; ?>
      <a class="btn" href="expense_list.php?budget_id=<?php echo (int) $expense['budget_id']; ?>">&larr; Back to Expense List</a>
    </div>
  </div>

  <?php if ($isVoided): ?>
    <div class="alert alert-warning">
      <strong>This expense has been VOIDED</strong> (excluded from active SQL <code>SUM()</code> totals; kept for audit history).<br>
      Reason: <?php echo exp_e($expense['voided_reason'] ?: '-'); ?> &middot;
      By <?php echo exp_e($expense['voider_name'] ?: '-'); ?> on <?php echo exp_e($expense['voided_at'] ?: '-'); ?>
    </div>
  <?php endif; ?>

  <div class="meta-grid">
    <div class="meta-box"><strong>Amount</strong><div class="val"><?php echo exp_e(exp_money($expense['amount'])); ?></div></div>
    <div class="meta-box"><strong>Category</strong><div><?php echo exp_e($expense['category']); ?></div></div>
    <div class="meta-box"><strong>Expense Date</strong><div><?php echo exp_e($expense['expense_date'] ?: '-'); ?></div></div>
    <div class="meta-box"><strong>Vendor / Supplier</strong><div><?php echo exp_e($expense['vendor_name'] ?: '-'); ?></div></div>
    <div class="meta-box"><strong>Recorded By</strong><div><?php echo exp_e($expense['creator_name'] ?: '-'); ?><br><span class="muted small"><?php echo exp_e($expense['created_at']); ?></span></div></div>
    <div class="meta-box"><strong>Last Updated</strong><div><?php echo exp_e($expense['updater_name'] ?: '-'); ?><br><span class="muted small"><?php echo exp_e($expense['updated_at']); ?></span></div></div>
  </div>

  <h3>Description</h3>
  <div class="text-block"><?php echo exp_e($expense['description']); ?></div>

  <h3>Additional Notes</h3>
  <div class="text-block"><?php echo !empty($expense['notes']) ? exp_e($expense['notes']) : 'None.'; ?></div>

  <h3>Supporting Receipt / Invoice</h3>
  <?php if (empty($expense['receipt_stored_name'])): ?>
    <p class="muted">No receipt uploaded for this expense.</p>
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
    <h2>Current Financial Position for Budget #<?php echo (int) $summary['budget_id']; ?></h2>
    <div class="meta-grid">
      <div class="meta-box"><strong>Approved Budget</strong><div class="val"><?php echo exp_e(exp_money($summary['approved_amount'])); ?></div></div>
      <div class="meta-box"><strong>Total Expenses</strong><div class="val"><?php echo exp_e(exp_money($summary['total_spent'])); ?></div></div>
      <div class="meta-box"><strong>Remaining</strong><div class="val <?php echo $summary['remaining'] < 0 ? 'neg' : ''; ?>"><?php echo exp_e(exp_money($summary['remaining'])); ?></div></div>
      <div class="meta-box"><strong>Status</strong><div style="margin-top:4px;"><?php echo exp_financial_badge($summary['financial_status']); ?></div></div>
    </div>
  </div>
<?php endif; ?>

<?php if (!$isVoided): ?>
  <div class="card">
    <h2>Void This Expense (Safe Soft-Delete)</h2>
    <p class="muted">
      Instead of permanently deleting financial evidence, voiding excludes this item from the budget's active <code>SUM()</code> total while preserving its record and audit trail.
    </p>
    <form method="POST" data-confirm="Void expense #<?php echo $expenseId; ?>? It will be removed from active spending totals but preserved in history.">
      <input type="hidden" name="csrf_token" value="<?php echo exp_e(exp_csrf_token()); ?>">
      <input type="hidden" name="action" value="void">
      <input type="hidden" name="expense_id" value="<?php echo $expenseId; ?>">
      <div class="form-group">
        <label for="void_reason">Reason for Voiding <span class="req">*</span></label>
        <input type="text" id="void_reason" name="void_reason" maxlength="500" required
               placeholder="e.g., Duplicate entry or refunded purchase">
      </div>
      <button type="submit" class="btn btn-danger">Void Expense</button>
    </form>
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

<script src="assets/expense.js"></script>
<?php
exp_render_footer();
