<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/sponsor_guard.php';

sp_render_header('Connection Check', '');
?>
<div class="card">
  <h1>Feature 4 (Sponsor Tracking) Database Check</h1>
  <p class="alert alert-success">Database connection succeeded (<code>club_management_db</code>).</p>

  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Table</th><th>Status</th><th>Engine</th></tr>
      </thead>
      <tbody>
        <?php foreach (['Club', 'Person', 'Event', 'Sponsor', 'Event_Sponsor'] as $tbl):
            $esc = $conn->real_escape_string($tbl);
            $res = $conn->query("SHOW TABLE STATUS LIKE '{$esc}'");
            $row = $res ? $res->fetch_assoc() : null;
            ?>
          <tr>
            <td><code><?php echo sp_e($tbl); ?></code></td>
            <td><?php echo $row ? 'Exists' : 'MISSING — import database/schema.sql'; ?></td>
            <td><?php echo $row ? sp_e((string) ($row['Engine'] ?? '-')) : '-'; ?></td>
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
sp_render_footer();
