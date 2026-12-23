<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/calendar_guard.php';

cal_render_header('Connection Check', '');
?>
<div class="card">
  <h1>Feature 3 (Event Calendar) Database Check</h1>
  <p class="alert alert-success">Database connection succeeded (<code>club_management_db</code>). No extra tables are required &mdash; Event Calendar reuses existing <code>Event</code> and <code>Club</code> tables.</p>

  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Table</th><th>Status</th><th>Rows</th></tr>
      </thead>
      <tbody>
        <?php foreach (['Club', 'Person', 'Event'] as $tbl):
            $esc = $conn->real_escape_string($tbl);
            $chk = $conn->query("SHOW TABLES LIKE '{$esc}'");
            $exists = $chk && $chk->num_rows > 0;
            $cnt = $exists ? (int) ($conn->query("SELECT COUNT(*) AS c FROM `{$esc}`")->fetch_assoc()['c'] ?? 0) : 0;
            ?>
          <tr>
            <td><code><?php echo cal_e($tbl); ?></code></td>
            <td><?php echo $exists ? 'Exists' : 'MISSING — import database/schema.sql'; ?></td>
            <td><?php echo $exists ? $cnt : '-'; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="actions-row">
    <a class="btn btn-primary" href="login.php">Go to Login</a>
  </div>
</div>
<?php
cal_render_footer();
