<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';

res_render_header('Connection Check');
?>
<div class="card">
  <h1>Feature 7 Database &amp; Engine Check</h1>
  <p class="alert alert-success">Database connection succeeded (<code>club_management_db</code>).</p>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Table</th>
          <th>Status</th>
          <th>Storage Engine</th>
          <th>Transactions &amp; Row Locking</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $tables = ['Club', 'Person', 'Event', 'Resource', 'Event_Resource'];
        foreach ($tables as $tbl):
            $escaped = $conn->real_escape_string($tbl);
            $res = $conn->query("SHOW TABLE STATUS LIKE '{$escaped}'");
            $row = $res ? $res->fetch_assoc() : null;
            $exists = $row !== null;
            $engine = $exists ? (string) ($row['Engine'] ?? 'Unknown') : '-';
            $isInnoDb = strcasecmp($engine, 'InnoDB') === 0;
            ?>
          <tr>
            <td><code><?php echo res_e($tbl); ?></code></td>
            <td><?php echo $exists ? 'Exists' : 'MISSING — import database/schema.sql'; ?></td>
            <td><?php echo res_e($engine); ?></td>
            <td><?php echo $exists ? ($isInnoDb ? 'Supported (InnoDB)' : 'WARNING: Convert to InnoDB for locking!') : '-'; ?></td>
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
res_render_footer();
