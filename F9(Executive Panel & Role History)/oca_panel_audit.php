<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/panel_guard.php';

$user = pan_require_oca();
$panelIdFilter = isset($_GET['panel_id']) ? (int) $_GET['panel_id'] : 0;

if ($panelIdFilter > 0) {
    $stmt = $conn->prepare(
        'SELECT l.*, actor.full_name AS actor_name, c.club_name,
                op.full_name AS old_member_name, np.full_name AS new_member_name
         FROM Panel_History_Log l
         INNER JOIN Panel_History ph ON ph.panel_id = l.panel_id
         INNER JOIN Club c ON c.club_id = ph.club_id
         INNER JOIN Person actor ON actor.person_id = l.changed_by
         LEFT JOIN Person op ON op.person_id = l.old_person_id
         LEFT JOIN Person np ON np.person_id = l.new_person_id
         WHERE l.panel_id = ?
         ORDER BY l.created_at DESC, l.log_id DESC'
    );
    $stmt->bind_param('i', $panelIdFilter);
    $stmt->execute();
    $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $res = $conn->query(
        'SELECT l.*, actor.full_name AS actor_name, c.club_name,
                op.full_name AS old_member_name, np.full_name AS new_member_name
         FROM Panel_History_Log l
         INNER JOIN Panel_History ph ON ph.panel_id = l.panel_id
         INNER JOIN Club c ON c.club_id = ph.club_id
         INNER JOIN Person actor ON actor.person_id = l.changed_by
         LEFT JOIN Person op ON op.person_id = l.old_person_id
         LEFT JOIN Person np ON np.person_id = l.new_person_id
         ORDER BY l.created_at DESC, l.log_id DESC
         LIMIT 200'
    );
    $logs = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

pan_render_header('Panel Audit Log', 'audit');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Executive Panel Audit Log<?php echo $panelIdFilter > 0 ? ' (Record #' . $panelIdFilter . ')' : ''; ?></h1>
      <p class="muted">Traceable history of every appointment creation, correction, and early termination.</p>
    </div>
    <div class="actions-row" style="margin-top:0;">
      <?php if ($panelIdFilter > 0): ?>
        <a class="btn" href="oca_panel_audit.php">Show All Logs</a>
      <?php endif; ?>
      <a class="btn" href="oca_panels.php">&larr; Back to Panels</a>
    </div>
  </div>

  <?php if (empty($logs)): ?>
    <div class="alert alert-info">No audit log records found.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>When</th><th>Club</th><th>Action</th><th>By</th><th>Member Change</th><th>Role / Term Change</th><th>Reason</th></tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td class="small"><?php echo pan_e($l['created_at']); ?></td>
              <td><?php echo pan_e($l['club_name']); ?> (#<?php echo (int) $l['panel_id']; ?>)</td>
              <td><strong><?php echo pan_e($l['action_type']); ?></strong></td>
              <td><?php echo pan_e($l['actor_name']); ?></td>
              <td class="small"><?php echo pan_e(($l['old_member_name'] ?: '-') . ' → ' . ($l['new_member_name'] ?: '-')); ?></td>
              <td class="small">
                <?php echo pan_e(($l['old_role_title'] ?: '-') . ' / ' . ($l['old_term_label'] ?: '-')); ?>
                &rarr;
                <?php echo pan_e(($l['new_role_title'] ?: '-') . ' / ' . ($l['new_term_label'] ?: '-')); ?><br>
                <span class="muted"><?php echo pan_e(($l['old_term_start'] ?: '') . '..' . ($l['old_term_end'] ?: '') . ' → ' . ($l['new_term_start'] ?: '') . '..' . ($l['new_term_end'] ?: '')); ?></span>
              </td>
              <td class="small"><?php echo pan_e($l['reason'] ?: '-'); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
pan_render_footer();
