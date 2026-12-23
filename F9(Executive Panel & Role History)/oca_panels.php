<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/panel_guard.php';
require_once __DIR__ . '/panel_lib.php';

$user = pan_require_oca();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'end') {
    $panelId = (int) ($_POST['panel_id'] ?? 0);
    $reason = trim((string) ($_POST['end_reason'] ?? ''));
    $returnClub = (int) ($_POST['return_club_id'] ?? 0);
    $returnTerm = trim((string) ($_POST['return_term'] ?? 'CURRENT'));

    if (!pan_verify_csrf($_POST['csrf_token'] ?? null)) {
        pan_set_flash('error', 'Security token verification failed. Please try again.');
    } else {
        $res = pan_end_appointment($conn, $user, $panelId, $reason);
        pan_set_flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Appointment marked as Ended Early (history preserved).' : $res['error']);
    }
    header('Location: oca_panels.php?club_id=' . $returnClub . '&term=' . urlencode($returnTerm));
    exit;
}

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$clubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$selectedClubId = isset($_GET['club_id']) ? (int) $_GET['club_id'] : ((int) ($clubs[0]['club_id'] ?? 0));
$selectedClubName = '';
foreach ($clubs as $c) {
    if ((int) $c['club_id'] === $selectedClubId) {
        $selectedClubName = (string) $c['club_name'];
        break;
    }
}

$terms = $selectedClubId > 0 ? pan_get_club_terms($conn, $selectedClubId) : [];
$selectedTerm = trim((string) ($_GET['term'] ?? 'CURRENT'));
if ($selectedTerm !== 'CURRENT' && !in_array($selectedTerm, $terms, true)) {
    $selectedTerm = 'CURRENT';
}

$slots = $selectedClubName !== '' ? pan_get_panel_slots($conn, $selectedClubId, $selectedTerm) : [];
$history = [];
if ($selectedClubName !== '') {
    $hStmt = $conn->prepare(
        'SELECT ph.*, p.full_name, p.username, p.email, p.club_id AS member_current_club_id,
                rec.full_name AS recorder_name
         FROM Panel_History ph
         INNER JOIN Person p ON p.person_id = ph.person_id
         LEFT JOIN Person rec ON rec.person_id = ph.recorded_by
         WHERE ph.club_id = ?
         ORDER BY ph.term_start DESC, FIELD(ph.role_title, \'President\', \'General Secretary\', \'Treasurer\'), ph.panel_id DESC'
    );
    $hStmt->bind_param('i', $selectedClubId);
    $hStmt->execute();
    $history = $hStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $hStmt->close();
}

pan_render_header('OCA Panel Verification', 'oca');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>OCA Executive Panel Verification</h1>
      <p class="muted">Select a club and semester/term to verify authorised leaders (President, General Secretary, Treasurer) and inspect past history.</p>
    </div>
    <a class="btn btn-primary" href="oca_panel_form.php<?php echo $selectedClubId > 0 ? '?club_id=' . $selectedClubId : ''; ?>">+ Record Appointment</a>
  </div>

  <form method="GET" class="filter-grid">
    <div>
      <label for="club_id">Select Club</label>
      <select id="club_id" name="club_id">
        <?php foreach ($clubs as $c): ?>
          <option value="<?php echo (int) $c['club_id']; ?>" <?php echo $selectedClubId === (int) $c['club_id'] ? 'selected' : ''; ?>>
            <?php echo pan_e($c['club_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="term">Select Term</label>
      <select id="term" name="term">
        <option value="CURRENT" <?php echo $selectedTerm === 'CURRENT' ? 'selected' : ''; ?>>Current Active Panel (<?php echo pan_e(date('Y-m-d')); ?>)</option>
        <?php foreach ($terms as $t): ?>
          <option value="<?php echo pan_e($t); ?>" <?php echo $selectedTerm === $t ? 'selected' : ''; ?>>
            <?php echo pan_e($t); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">Verify Panel</button>
    </div>
  </form>
</div>

<?php if ($selectedClubName !== ''): ?>
  <div class="card">
    <h2>
      <?php echo pan_e($selectedClubName); ?> &mdash;
      <?php echo $selectedTerm === 'CURRENT' ? 'Current Authorised Panel' : 'Term: ' . pan_e($selectedTerm); ?>
    </h2>

    <div class="role-grid">
      <?php foreach (pan_roles() as $role): ?>
        <?php $entry = $slots[$role]; ?>
        <div class="role-card">
          <div class="role-name"><?php echo pan_e($role); ?></div>
          <?php if ($entry === null): ?>
            <p class="muted" style="margin:8px 0 0;"><em>Vacant / No appointment recorded</em></p>
          <?php else: ?>
            <div class="holder-name"><?php echo pan_e($entry['full_name']); ?></div>
            <div class="muted small">
              Username: <code><?php echo pan_e($entry['username']); ?></code><br>
              Email: <?php echo pan_e($entry['email'] ?: '-'); ?><br>
              Club Link Verified: <?php echo ((int) $entry['member_current_club_id'] === $selectedClubId) ? 'Yes (current member)' : 'Historical (club changed)'; ?>
            </div>
            <div class="small" style="margin-top:6px;">
              <strong>Term:</strong> <?php echo pan_e($entry['term_label']); ?><br>
              <strong>Dates:</strong> <?php echo pan_e($entry['term_start']); ?> to <?php echo pan_e($entry['term_end']); ?>
            </div>
            <div style="margin-top:8px;">
              <span class="badge badge-<?php echo pan_e(str_replace(' ', '-', $entry['period_status'])); ?>">
                [<?php echo pan_e($entry['period_status']); ?>]
              </span>
            </div>
            <div class="actions-row" style="margin-top:10px;">
              <a class="btn btn-sm" href="oca_panel_form.php?panel_id=<?php echo (int) $entry['panel_id']; ?>">Correct</a>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <h2>Full Role History &mdash; <?php echo pan_e($selectedClubName); ?> (<?php echo count($history); ?>)</h2>
    <?php if (empty($history)): ?>
      <div class="alert alert-info">No appointments have been recorded for this club yet.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Term</th><th>Role</th><th>Member</th><th>Dates</th><th>Status</th><th>Recorded By</th><th>Actions</th></tr>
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
                <td class="small"><?php echo pan_e($h['recorder_name'] ?: '-'); ?></td>
                <td>
                  <div class="actions-row" style="margin-top:0;">
                    <a class="btn btn-sm" href="oca_panel_form.php?panel_id=<?php echo (int) $h['panel_id']; ?>">Correct</a>
                    <a class="btn btn-sm" href="oca_panel_audit.php?panel_id=<?php echo (int) $h['panel_id']; ?>">Audit</a>
                    <?php if ((int) $h['is_active'] === 1): ?>
                      <form method="POST" class="end-form"
                            data-confirm="End <?php echo pan_e($h['full_name']); ?>'s appointment as <?php echo pan_e($h['role_title']); ?>? Historical record will be preserved.">
                        <input type="hidden" name="csrf_token" value="<?php echo pan_e(pan_csrf_token()); ?>">
                        <input type="hidden" name="action" value="end">
                        <input type="hidden" name="panel_id" value="<?php echo (int) $h['panel_id']; ?>">
                        <input type="hidden" name="return_club_id" value="<?php echo $selectedClubId; ?>">
                        <input type="hidden" name="return_term" value="<?php echo pan_e($selectedTerm); ?>">
                        <input type="text" name="end_reason" required maxlength="500" placeholder="Reason to end..." class="end-reason-input">
                        <button type="submit" class="btn btn-danger btn-sm">End Early</button>
                      </form>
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
<?php endif; ?>

<script src="assets/panel.js"></script>
<?php
pan_render_footer();
