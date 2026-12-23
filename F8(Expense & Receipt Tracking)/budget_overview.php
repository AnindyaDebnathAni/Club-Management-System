<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';
require_once __DIR__ . '/expense_lib.php';

$user = exp_require_club_member();

// Single SQL query using COALESCE(SUM(...), 0) per eligible Budget Request
$sql = "SELECT br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
               br.status AS budget_status, br.reviewed_at,
               e.title AS event_title, e.event_date,
               COALESCE(SUM(CASE WHEN ex.entry_type = 'ACTUAL' AND ex.is_voided = 0 THEN ex.amount ELSE 0 END), 0) AS total_spent,
               SUM(CASE WHEN ex.entry_type = 'ACTUAL' AND ex.is_voided = 0 THEN 1 ELSE 0 END) AS expense_count
        FROM Budget_Request br
        INNER JOIN Event e ON e.event_id = br.event_id
        LEFT JOIN Expense ex ON ex.budget_id = br.budget_id
        WHERE e.club_id = ?
          AND LOWER(TRIM(br.status)) IN ('approved', 'partially approved')
          AND br.allocated_amount IS NOT NULL
        GROUP BY br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
                 br.status, br.reviewed_at, e.title, e.event_date
        ORDER BY e.event_date DESC, br.budget_id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $user['club_id']);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

exp_render_header('Club Budget Overview', 'overview');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>My Club's Approved Budgets &amp; Spending</h1>
      <p class="muted">
        Remaining funds are always calculated from the <strong>OCA-approved (allocated) amount</strong> &mdash; including partially approved budgets &mdash; minus actual recorded expenses using SQL <code>SUM()</code>.
      </p>
    </div>
    <a class="btn btn-primary" href="expense_form.php">+ Record Expense</a>
  </div>

  <?php if (empty($rows)): ?>
    <div class="alert alert-info">
      Your club has no Approved or Partially Approved Budget Requests yet. Only approved allocations can receive actual expense records.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Budget #</th>
            <th>Event</th>
            <th>Approval Status</th>
            <th class="num">Requested</th>
            <th class="num">Approved Budget</th>
            <th class="num">Total Expenses</th>
            <th class="num">Remaining</th>
            <th>Usage</th>
            <th>Financial Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <?php
            $fin = exp_compute_financials(
                (float) $r['allocated_amount'],
                (float) $r['total_spent'],
                (int) $r['expense_count']
            );
            $pct = $fin['usage_percent'];
            $barWidth = $pct !== null ? min(100, max(0, $pct)) : 0;
            $barClass = $fin['financial_status'] === 'Overspent' ? 'over' : ($fin['financial_status'] === 'Fully utilized' ? 'warn' : '');
            ?>
            <tr>
              <td>#<?php echo (int) $r['budget_id']; ?></td>
              <td>
                <strong><?php echo exp_e($r['event_title']); ?></strong><br>
                <span class="muted small"><?php echo exp_e($r['event_date']); ?></span>
              </td>
              <td><?php echo exp_e($r['budget_status']); ?></td>
              <td class="num muted"><?php echo exp_e(exp_money($r['requested_amount'])); ?></td>
              <td class="num"><strong><?php echo exp_e(exp_money($fin['approved_amount'])); ?></strong></td>
              <td class="num"><?php echo exp_e(exp_money($fin['total_spent'])); ?></td>
              <td class="num <?php echo $fin['remaining'] < 0 ? 'neg' : ''; ?>">
                <?php echo exp_e(exp_money($fin['remaining'])); ?>
                <?php if ($fin['overspent'] > 0): ?>
                  <br><span class="small neg">Overspent by <?php echo exp_e(exp_money($fin['overspent'])); ?></span>
                <?php endif; ?>
              </td>
              <td style="min-width:110px;">
                <?php if ($pct !== null): ?>
                  <div class="small"><strong><?php echo exp_e((string) $pct); ?>%</strong></div>
                  <div class="progress-track">
                    <div class="progress-fill <?php echo $barClass; ?>" style="width:<?php echo $barWidth; ?>%;"></div>
                  </div>
                <?php else: ?>
                  <span class="muted small">N/A</span>
                <?php endif; ?>
              </td>
              <td><?php echo exp_financial_badge($fin['financial_status']); ?></td>
              <td>
                <div class="actions-row" style="margin-top:0;">
                  <a class="btn btn-sm" href="expense_list.php?budget_id=<?php echo (int) $r['budget_id']; ?>">Expenses (<?php echo (int) $fin['expense_count']; ?>)</a>
                  <?php if ($fin['approved_amount'] > 0): ?>
                    <a class="btn btn-primary btn-sm" href="expense_form.php?budget_id=<?php echo (int) $r['budget_id']; ?>">+ Add</a>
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
