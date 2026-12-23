<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/attendance_guard.php';

att_render_header('Connection Check', '');
?>
<div class="card">
  <h1>Feature 6 (Member Attendance Tracking) Database Check</h1>
  <p class="alert alert-success">Database connection succeeded (<code>club_management_db</code>).</p>

  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Table</th><th>Status</th><th>Engine</th></tr>
      </thead>
      <tbody>
        <?php foreach (['Club', 'Person', 'Event', 'Attendance'] as $tbl):
            $esc = $conn->real_escape_string($tbl);
            $res = $conn->query("SHOW TABLE STATUS LIKE '{$esc}'");
            $row = $res ? $res->fetch_assoc() : null;
            ?>
          <tr>
            <td><code><?php echo att_e($tbl); ?></code></td>
            <td><?php echo $row ? 'Exists' : 'MISSING — import database/schema.sql'; ?></td>
            <td><?php echo $row ? att_e((string) ($row['Engine'] ?? '-')) : '-'; ?></td>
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
att_render_footer();
