<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/expense_guard.php';

$requiredCols = [
    'expense_id', 'budget_id', 'entry_type', 'expense_title', 'category',
    'description', 'amount', 'vendor_name', 'receipt_stored_name',
    'receipt_mime_type', 'expense_date', 'is_voided', 'created_by',
];

$existingCols = [];
$colRes = $conn->query('SHOW COLUMNS FROM Expense');
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) {
        $existingCols[] = (string) $c['Field'];
    }
}
$missingCols = array_values(array_diff($requiredCols, $existingCols));

exp_render_header('Connection & Schema Check');
?>
<div class="card">
  <h1>Feature 8 Database &amp; Schema Check</h1>
  <p class="alert alert-success">Database connection succeeded (<code>club_management_db</code>).</p>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Table</th>
          <th>Status</th>
          <th>Engine</th>
        </tr>
      </thead>
      <tbody>
        <?php
        foreach (['Club', 'Person', 'Event', 'Budget_Request', 'Expense', 'Expense_Audit_Log'] as $tbl):
            $esc = $conn->real_escape_string($tbl);
            $r = $conn->query("SHOW TABLE STATUS LIKE '{$esc}'");
            $row = $r ? $r->fetch_assoc() : null;
            ?>
          <tr>
            <td><code><?php echo exp_e($tbl); ?></code></td>
            <td><?php echo $row ? 'Exists' : 'MISSING — import database/schema.sql'; ?></td>
            <td><?php echo $row ? exp_e((string) ($row['Engine'] ?? '-')) : '-'; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if (!empty($existingCols) && !empty($missingCols)): ?>
    <div class="alert alert-warning" style="margin-top:16px;">
      <strong>Migration Needed:</strong> Your existing <code>Expense</code> table (from F2) is missing these Feature 8 columns:
      <code><?php echo exp_e(implode(', ', $missingCols)); ?></code>.<br>
      Please back up your database, then recreate the database from <code>database/schema.sql</code>.
    </div>
  <?php elseif (!empty($existingCols)): ?>
    <div class="alert alert-success" style="margin-top:16px;">
      All required <code>Expense</code> columns are present and ready!
    </div>
  <?php endif; ?>

  <div class="actions-row">
    <a class="btn btn-primary" href="login.php">Go to Login</a>
  </div>
</div>
<?php
exp_render_footer();
