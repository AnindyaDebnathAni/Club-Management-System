<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';
require_once __DIR__ . '/expense_lib.php';

$user = exp_require_club_member();

$expenseId = isset($_GET['expense_id']) ? (int) $_GET['expense_id'] : (isset($_POST['expense_id']) ? (int) $_POST['expense_id'] : 0);
$isEdit = $expenseId > 0;
$existing = null;
$budgetSummary = null;

if ($isEdit) {
    $stmt = $conn->prepare(
        "SELECT ex.*, e.club_id
         FROM Expense ex
         INNER JOIN Budget_Request br ON br.budget_id = ex.budget_id
         INNER JOIN Event e ON e.event_id = br.event_id
         WHERE ex.expense_id = ? AND ex.entry_type = 'ACTUAL'
         LIMIT 1"
    );
    $stmt->bind_param('i', $expenseId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        exp_render_error_page(404, 'Expense Not Found', 'The requested expense record does not exist.', 'budget_overview.php', 'Back to Overview');
    }
    if ((int) $existing['club_id'] !== $user['club_id']) {
        exp_render_error_page(403, '403 - Access Denied', 'You can only edit expenses belonging to your own club.', 'budget_overview.php', 'Back to Overview');
    }
    if ((int) $existing['is_voided'] === 1) {
        exp_render_error_page(409, 'Expense Voided', 'Voided expenses are preserved for audit history and cannot be edited.', 'expense_details.php?expense_id=' . $expenseId, 'View Details');
    }
    $budgetSummary = exp_get_budget_summary($conn, (int) $existing['budget_id']);
    if (!$budgetSummary || !exp_is_budget_eligible($budgetSummary)) {
        exp_render_error_page(409, 'Budget Not Eligible', 'This Budget Request is no longer eligible for expense edits.', 'budget_overview.php', 'Back to Overview');
    }
}

// Fetch eligible budgets for the Add dropdown
$bSql = "SELECT br.budget_id, br.status AS budget_status, br.allocated_amount,
                e.title AS event_title, e.event_date,
                COALESCE(SUM(CASE WHEN ex.entry_type = 'ACTUAL' AND ex.is_voided = 0 THEN ex.amount ELSE 0 END), 0) AS total_spent
         FROM Budget_Request br
         INNER JOIN Event e ON e.event_id = br.event_id
         LEFT JOIN Expense ex ON ex.budget_id = br.budget_id
         WHERE e.club_id = ?
           AND LOWER(TRIM(br.status)) IN ('approved', 'partially approved')
           AND br.allocated_amount > 0
         GROUP BY br.budget_id, br.status, br.allocated_amount, e.title, e.event_date
         ORDER BY e.event_date DESC, br.budget_id DESC";
$bStmt = $conn->prepare($bSql);
$bStmt->bind_param('i', $user['club_id']);
$bStmt->execute();
$eligibleBudgets = $bStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$bStmt->close();

$preselectedBudgetId = $isEdit ? (int) $existing['budget_id'] : (isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0);

$errors = [];
$form = [
    'budget_id'     => $preselectedBudgetId,
    'expense_title' => $existing['expense_title'] ?? '',
    'category'      => $existing['category'] ?? 'General',
    'description'   => $existing['description'] ?? '',
    'amount'        => $existing['amount'] ?? '',
    'expense_date'  => $existing['expense_date'] ?? date('Y-m-d'),
    'vendor_name'   => $existing['vendor_name'] ?? '',
    'notes'         => $existing['notes'] ?? '',
    'edit_note'     => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $budgetIdPost = $isEdit ? (int) $existing['budget_id'] : (int) ($_POST['budget_id'] ?? 0);
    $form = [
        'budget_id'     => $budgetIdPost,
        'expense_title' => trim((string) ($_POST['expense_title'] ?? '')),
        'category'      => trim((string) ($_POST['category'] ?? '')),
        'description'   => trim((string) ($_POST['description'] ?? '')),
        'amount'        => trim((string) ($_POST['amount'] ?? '')),
        'expense_date'  => trim((string) ($_POST['expense_date'] ?? '')),
        'vendor_name'   => trim((string) ($_POST['vendor_name'] ?? '')),
        'notes'         => trim((string) ($_POST['notes'] ?? '')),
        'edit_note'     => trim((string) ($_POST['edit_note'] ?? '')),
    ];

    $removeReceipt = isset($_POST['remove_receipt']) && $_POST['remove_receipt'] === '1';

    if (!exp_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh and try again.';
    } elseif (!exp_consume_nonce($isEdit ? 'exp_edit_' . $expenseId : 'exp_add', $_POST['form_nonce'] ?? null)) {
        $errors[] = 'This form submission was already processed or expired. Please check the expense list before submitting again.';
    } else {
        $receiptCheck = isset($_FILES['receipt'])
            ? exp_validate_receipt_upload($_FILES['receipt'])
            : ['ok' => true, 'empty' => true];

        if ($isEdit) {
            $result = exp_update_expense(
                $conn,
                $user,
                $expenseId,
                $form['expense_title'],
                $form['category'],
                $form['description'],
                $form['amount'],
                $form['expense_date'],
                $form['vendor_name'],
                $form['notes'],
                $receiptCheck,
                $removeReceipt,
                $form['edit_note']
            );
            if ($result['ok']) {
                if ($result['overspent'] > 0) {
                    exp_set_flash('warning', 'Expense updated. WARNING: This budget is now OVERSPENT by ' . exp_money($result['overspent']) . '.');
                } else {
                    exp_set_flash('success', 'Expense updated successfully and budget summary recalculated.');
                }
                header('Location: expense_details.php?expense_id=' . $expenseId);
                exit;
            }
            $errors[] = $result['error'];
        } else {
            $result = exp_create_expense(
                $conn,
                $user,
                $budgetIdPost,
                $form['expense_title'],
                $form['category'],
                $form['description'],
                $form['amount'],
                $form['expense_date'],
                $form['vendor_name'],
                $form['notes'],
                $receiptCheck
            );
            if ($result['ok']) {
                if ($result['overspent'] > 0) {
                    exp_set_flash('warning', 'Expense saved. WARNING: This budget is now OVERSPENT by ' . exp_money($result['overspent']) . '. OCA can see this overspending flag.');
                } else {
                    exp_set_flash('success', 'Expense recorded successfully and remaining budget updated.');
                }
                header('Location: expense_details.php?expense_id=' . $result['expense_id']);
                exit;
            }
            $errors[] = $result['error'];
        }
    }
}

$nonceKey = $isEdit ? 'exp_edit_' . $expenseId : 'exp_add';
$formNonce = exp_issue_nonce($nonceKey);
exp_render_header($isEdit ? 'Edit Expense #' . $expenseId : 'Record Expense', $isEdit ? 'overview' : 'add');
?>
<div class="card" style="max-width:780px; margin:0 auto;">
  <div class="page-head">
    <div>
      <h1><?php echo $isEdit ? 'Edit Expense #' . $expenseId : 'Record Actual Expense'; ?></h1>
      <p class="muted">
        Expenses are tracked against the <strong>OCA-approved budget allocation</strong>. Actual expenses may still be saved if they exceed the budget, and the budget will be clearly flagged as <strong>Overspent</strong>.
      </p>
    </div>
    <a class="btn" href="<?php echo $isEdit ? 'expense_details.php?expense_id=' . $expenseId : 'budget_overview.php'; ?>">&larr; Back</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <?php foreach ($errors as $err): ?>
        <div><?php echo exp_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (!$isEdit && empty($eligibleBudgets)): ?>
    <div class="alert alert-warning">
      No Approved or Partially Approved Budget Requests with a positive allocation were found for your club.
    </div>
  <?php else: ?>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?php echo exp_e(exp_csrf_token()); ?>">
      <input type="hidden" name="form_nonce" value="<?php echo exp_e($formNonce); ?>">
      <?php if ($isEdit): ?>
        <input type="hidden" name="expense_id" value="<?php echo $expenseId; ?>">
      <?php else: ?>
        <div class="form-group">
          <label for="budget_id">Eligible Approved Budget Request <span class="req">*</span></label>
          <select id="budget_id" name="budget_id" required>
            <option value="">-- Select Approved Budget Request --</option>
            <?php foreach ($eligibleBudgets as $b): ?>
              <option value="<?php echo (int) $b['budget_id']; ?>"
                      data-approved="<?php echo exp_e((string) $b['allocated_amount']); ?>"
                      data-spent="<?php echo exp_e((string) $b['total_spent']); ?>"
                      <?php echo (int) $form['budget_id'] === (int) $b['budget_id'] ? 'selected' : ''; ?>>
                #<?php echo (int) $b['budget_id']; ?> &mdash; <?php echo exp_e($b['event_title']); ?>
                (<?php echo exp_e($b['budget_status']); ?>: <?php echo exp_e(exp_money($b['allocated_amount'])); ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div id="liveBudgetPreview" class="card" style="background:#f8fafc; padding:14px; margin-bottom:16px; display:none;"
           data-currency="<?php echo exp_e(EXP_CURRENCY_SYMBOL); ?>"
           data-is-edit="<?php echo $isEdit ? '1' : '0'; ?>"
           data-old-amount="<?php echo $isEdit ? exp_e((string) $existing['amount']) : '0'; ?>"
           data-approved="<?php echo $budgetSummary ? exp_e((string) $budgetSummary['approved_amount']) : '0'; ?>"
           data-spent="<?php echo $budgetSummary ? exp_e((string) $budgetSummary['total_spent']) : '0'; ?>">
        <div class="meta-grid" style="margin-bottom:6px;">
          <div class="meta-box"><strong>Approved Budget</strong><div class="val" id="prevApproved">-</div></div>
          <div class="meta-box"><strong>Currently Spent</strong><div class="val" id="prevSpent">-</div></div>
          <div class="meta-box"><strong>Projected Total</strong><div class="val" id="prevProjected">-</div></div>
          <div class="meta-box"><strong>Projected Remaining</strong><div class="val" id="prevRemaining">-</div></div>
        </div>
        <div id="prevOverWarn" class="alert alert-error" style="display:none; margin-bottom:0;"></div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label for="expense_title">Expense Item / Title <span class="req">*</span></label>
          <input type="text" id="expense_title" name="expense_title" maxlength="180" required
                 placeholder="e.g., Banner Printing, Event Catering"
                 value="<?php echo exp_e($form['expense_title']); ?>">
        </div>

        <div class="form-group">
          <label for="category">Category <span class="req">*</span></label>
          <input type="text" id="category" name="category" maxlength="100" required
                 placeholder="e.g., Printing, Food, Decorations, Transport"
                 value="<?php echo exp_e($form['category']); ?>">
        </div>

        <div class="form-group">
          <label for="amount">Amount Spent (<?php echo exp_e(EXP_CURRENCY_SYMBOL); ?>) <span class="req">*</span></label>
          <input type="number" id="amount" name="amount" min="0.01" step="0.01" required
                 placeholder="0.00" value="<?php echo exp_e((string) $form['amount']); ?>">
        </div>

        <div class="form-group">
          <label for="expense_date">Date of Expense <span class="req">*</span></label>
          <input type="date" id="expense_date" name="expense_date" required
                 value="<?php echo exp_e($form['expense_date']); ?>">
        </div>
      </div>

      <div class="form-group">
        <label for="vendor_name">Vendor / Supplier (optional)</label>
        <input type="text" id="vendor_name" name="vendor_name" maxlength="150"
               placeholder="Shop, caterer, or service provider name"
               value="<?php echo exp_e($form['vendor_name']); ?>">
      </div>

      <div class="form-group">
        <label for="description">Description <span class="req">*</span></label>
        <textarea id="description" name="description" maxlength="500" required
                  placeholder="Describe what was purchased or paid for."><?php echo exp_e($form['description']); ?></textarea>
      </div>

      <div class="form-group">
        <label for="notes">Additional Notes (optional)</label>
        <textarea id="notes" name="notes" maxlength="2000"
                  placeholder="Invoice number, payment method, or context for OCA."><?php echo exp_e($form['notes']); ?></textarea>
      </div>

      <?php if ($isEdit && !empty($existing['receipt_stored_name'])): ?>
        <div class="form-group">
          <label>Current Receipt</label>
          <div class="alert alert-info" style="margin-bottom:8px;">
            <strong><?php echo exp_e($existing['receipt_original_name']); ?></strong>
            (<?php echo exp_e(exp_format_bytes((int) $existing['receipt_size'])); ?>)
            &nbsp;
            <a class="btn btn-sm" href="view_receipt.php?expense_id=<?php echo $expenseId; ?>" target="_blank" rel="noopener">View</a>
          </div>
          <label class="checkbox-row">
            <input type="checkbox" name="remove_receipt" value="1">
            <span>Remove existing receipt (unless uploading a replacement below)</span>
          </label>
        </div>
      <?php endif; ?>

      <div class="form-group">
        <label for="receipt"><?php echo $isEdit ? 'Upload New / Replacement Receipt' : 'Supporting Receipt / Invoice (optional)'; ?> (JPG, PNG, or PDF &middot; max 5 MB)</label>
        <input type="file" id="receipt" name="receipt" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf">
        <div id="receiptClientWarn" class="alert alert-error" style="display:none; margin-top:8px;"></div>
      </div>

      <?php if ($isEdit): ?>
        <div class="form-group">
          <label for="edit_note">Reason for Correction / Edit (saved in audit log)</label>
          <input type="text" id="edit_note" name="edit_note" maxlength="500"
                 placeholder="e.g., Fixed typo on invoice amount"
                 value="<?php echo exp_e($form['edit_note']); ?>">
        </div>
      <?php endif; ?>

      <div class="actions-row">
        <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Save Changes' : 'Save Expense'; ?></button>
        <a class="btn" href="<?php echo $isEdit ? 'expense_details.php?expense_id=' . $expenseId : 'budget_overview.php'; ?>">Cancel</a>
      </div>
    </form>
  <?php endif; ?>
</div>

<script src="assets/expense.js"></script>
<?php
exp_render_footer();
