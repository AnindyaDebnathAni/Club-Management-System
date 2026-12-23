<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/panel_guard.php';
require_once __DIR__ . '/panel_lib.php';

$user = pan_require_club_member();
$clubId = (int) $user['club_id'];

$terms = pan_get_club_terms($conn, $clubId);
$selectedTerm = trim((string) ($_GET['term'] ?? 'CURRENT'));
if ($selectedTerm !== 'CURRENT' && !in_array($selectedTerm, $terms, true)) {
    $selectedTerm = 'CURRENT';
}

$slots = pan_get_panel_slots($conn, $clubId, $selectedTerm);

$histStmt = $conn->prepare(
    'SELECT ph.*, p.full_name, p.username, p.email
     FROM Panel_History ph
     INNER JOIN Person p ON p.person_id = ph.person_id
     WHERE ph.club_id = ?
     ORDER BY ph.term_start DESC, FIELD(ph.role_title, \'President\', \'General Secretary\', \'Treasurer\'), ph.panel_id DESC'
);
$histStmt->bind_param('i', $clubId);
$histStmt->execute();
$history = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$histStmt->close();

pan_render_header('My Club Executive Panel', 'club');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Executive Panel &mdash; <?php echo pan_e($user['club_name']); ?></h1>
      <p class="muted">Read-only view of your club's authorised leaders. Official appointments and corrections are managed by OCA.</p>
    </div>
  </div>

  <form method="GET" class="filter-grid" style="margin-bottom:16px;">
    <div>
      <label for="term">View Panel For Term</label>
      <select id="term" name="term">
        <option value="CURRENT" <?php echo $selectedTerm === 'CURRENT' ? 'selected' : ''; ?>>Current Active Panel (Today: <?php echo pan_e(date('Y-m-d')); ?>)</option>
        <?php foreach ($terms as $t): ?>
          <option value="<?php echo pan_e($t); ?>" <?php echo $selectedTerm === $t ? 'selected' : ''; ?>>
            <?php echo pan_e($t); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">Show Panel</button>
    </div>
  </form>

  <h2><?php echo $selectedTerm === 'CURRENT' ? 'Current Executive Panel' : 'Panel for Term: ' . pan_e($selectedTerm); ?></h2>
  <div class="role-grid">
    <?php foreach (pan_roles() as $role): ?>
      <?php $entry = $slots[$role]; ?>
      <div class="role-card">
        <div class="role-name"><?php echo pan_e($role); ?></div>
        <?php if ($entry === null): ?>
          <p class="muted" style="margin:8px 0 0;"><em>Vacant / Not recorded for this period</em></p>
        <?php else: ?>
          <div class="holder-name"><?php echo pan_e($entry['full_name']); ?></div>
          <div class="muted small">
            <?php echo pan_e($entry['username']); ?>
            <?php if (!empty($entry['email'])): ?> &middot; <?php echo pan_e($entry['email']); ?><?php endif; ?>
          </div>
          <div class="small" style="margin-top:6px;">
            <strong>Term:</strong> <?php echo pan_e($entry['term_label']); ?> (<?php echo pan_e($entry['term_start']); ?> to <?php echo pan_e($entry['term_end']); ?>)
          </div>
          <div style="margin-top:6px;">
            <span class="badge badge-<?php echo pan_e(str_replace(' ', '-', $entry['period_status'])); ?>">
              [<?php echo pan_e($entry['period_status']); ?>]
            </span>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <h2>Complete Role History (<?php echo count($history); ?>)</h2>
  <?php if (empty($history)): ?>
    <div class="alert alert-info">No executive panel appointments have been recorded for your club yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Term</th><th>Role</th><th>Member</th><th>Dates</th><th>Status</th><th>Notes</th></tr>
        </thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <?php $st = pan_classify_status($h); ?>
            <tr>
              <td><strong><?php echo pan_e($h['term_label']); ?></strong></td>
              <td><?php echo pan_e($h['role_title']); ?></td>
              <td><?php echo pan_e($h['full_name']); ?><br><span class="muted small"><?php echo pan_e($h['username']); ?></span></td>
              <td class="small"><?php echo pan_e($h['term_start']); ?> to <?php echo pan_e($h['term_end']); ?></td>
              <td><span class="badge badge-<?php echo pan_e(str_replace(' ', '-', $st)); ?>">[<?php echo pan_e($st); ?>]</span></td>
              <td class="small"><?php echo pan_e($h['notes'] ?: '-'); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
pan_render_footer();
