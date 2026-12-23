<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/panel_guard.php';
require_once __DIR__ . '/panel_lib.php';

$user = pan_require_oca();

$panelId = isset($_GET['panel_id']) ? (int) $_GET['panel_id'] : (isset($_POST['panel_id']) ? (int) $_POST['panel_id'] : 0);
$isEdit = $panelId > 0;
$existing = null;

if ($isEdit) {
    $st = $conn->prepare('SELECT * FROM Panel_History WHERE panel_id = ? LIMIT 1');
    $st->bind_param('i', $panelId);
    $st->execute();
    $existing = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$existing) {
        pan_render_error_page(404, 'Record Not Found', 'The requested appointment record does not exist.', 'oca_panels.php', 'Back to Panels');
    }
}

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$clubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$defaultClubId = $isEdit ? (int) $existing['club_id'] : (isset($_GET['club_id']) ? (int) $_GET['club_id'] : (int) ($clubs[0]['club_id'] ?? 0));

$errors = [];
$form = [
    'club_id'    => $defaultClubId,
    'person_id'  => $isEdit ? (int) $existing['person_id'] : 0,
    'role_title' => $existing['role_title'] ?? 'President',
    'term_label' => $existing['term_label'] ?? '',
    'term_start' => $existing['term_start'] ?? '',
    'term_end'   => $existing['term_end'] ?? '',
    'notes'      => $existing['notes'] ?? '',
    'reason'     => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'club_id'    => (int) ($_POST['club_id'] ?? 0),
        'person_id'  => (int) ($_POST['person_id'] ?? 0),
        'role_title' => trim((string) ($_POST['role_title'] ?? '')),
        'term_label' => trim((string) ($_POST['term_label'] ?? '')),
        'term_start' => trim((string) ($_POST['term_start'] ?? '')),
        'term_end'   => trim((string) ($_POST['term_end'] ?? '')),
        'notes'      => trim((string) ($_POST['notes'] ?? '')),
        'reason'     => trim((string) ($_POST['reason'] ?? '')),
    ];

    if (!pan_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh and try again.';
    } else {
        $check = pan_validate_appointment($form);
        if (!$check['ok']) {
            $errors = $check['errors'];
        } elseif ($isEdit) {
            $res = pan_update_appointment($conn, $user, $panelId, $check['data'], $form['reason']);
            if ($res['ok']) {
                pan_set_flash('success', 'Appointment record updated and logged in the audit trail.');
                header('Location: oca_panels.php?club_id=' . $check['data']['club_id'] . '&term=' . urlencode($check['data']['term_label']));
                exit;
            }
            $errors[] = $res['error'];
        } else {
            $res = pan_create_appointment($conn, $user, $check['data']);
            if ($res['ok']) {
                pan_set_flash('success', 'Executive appointment recorded successfully.');
                header('Location: oca_panels.php?club_id=' . $check['data']['club_id'] . '&term=' . urlencode($check['data']['term_label']));
                exit;
            }
            $errors[] = $res['error'];
        }
    }
}

$members = [];
if ($form['club_id'] > 0) {
    $mStmt = $conn->prepare("SELECT person_id, full_name, username FROM Person WHERE club_id = ? AND role = 'CLUB_MEMBER' ORDER BY full_name ASC");
    $mStmt->bind_param('i', $form['club_id']);
    $mStmt->execute();
    $members = $mStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $mStmt->close();
}

pan_render_header($isEdit ? 'Correct Appointment' : 'Record Appointment', $isEdit ? 'oca' : 'add');
?>
<div class="card" style="max-width:740px; margin:0 auto;">
  <div class="page-head">
    <div>
      <h1><?php echo $isEdit ? 'Correct Appointment #' . $panelId : 'Record Executive Appointment'; ?></h1>
      <p class="muted">
        Roles in scope: President, General Secretary, Treasurer.
        <?php echo PANEL_ALLOW_MULTI_ROLE_PER_TERM ? 'Multiple roles per member per overlapping term are permitted.' : 'Current policy: one member may hold only one executive role per overlapping term.'; ?>
      </p>
    </div>
    <a class="btn" href="oca_panels.php<?php echo $form['club_id'] > 0 ? '?club_id=' . (int) $form['club_id'] : ''; ?>">&larr; Back to Panels</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <?php foreach ($errors as $err): ?>
        <div><?php echo pan_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" id="panelAppointmentForm"
        data-confirm="<?php echo $isEdit ? 'Save this correction? Old values remain recorded in the audit log.' : 'Record this official executive appointment?'; ?>">
    <input type="hidden" name="csrf_token" value="<?php echo pan_e(pan_csrf_token()); ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="panel_id" value="<?php echo $panelId; ?>">
    <?php endif; ?>

    <div class="form-grid">
      <div class="form-group">
        <label for="club_id">Club <span class="req">*</span></label>
        <select id="club_id" name="club_id" required>
          <option value="">-- Select Club --</option>
          <?php foreach ($clubs as $c): ?>
            <option value="<?php echo (int) $c['club_id']; ?>" <?php echo (int) $form['club_id'] === (int) $c['club_id'] ? 'selected' : ''; ?>>
              <?php echo pan_e($c['club_name']); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="person_id">Club Member <span class="req">*</span></label>
        <select id="person_id" name="person_id" required data-selected="<?php echo (int) $form['person_id']; ?>">
          <option value="">-- Select Member --</option>
          <?php foreach ($members as $m): ?>
            <option value="<?php echo (int) $m['person_id']; ?>" <?php echo (int) $form['person_id'] === (int) $m['person_id'] ? 'selected' : ''; ?>>
              <?php echo pan_e($m['full_name'] . ' (' . $m['username'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="role_title">Executive Role <span class="req">*</span></label>
        <select id="role_title" name="role_title" required>
          <?php foreach (pan_roles() as $r): ?>
            <option value="<?php echo pan_e($r); ?>" <?php echo $form['role_title'] === $r ? 'selected' : ''; ?>>
              <?php echo pan_e($r); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="term_label">Term / Semester / Year <span class="req">*</span></label>
        <input type="text" id="term_label" name="term_label" maxlength="60" required
               placeholder="e.g., Spring 2026 or 2025-2026"
               value="<?php echo pan_e($form['term_label']); ?>">
      </div>

      <div class="form-group">
        <label for="term_start">Term Start Date <span class="req">*</span></label>
        <input type="date" id="term_start" name="term_start" required value="<?php echo pan_e($form['term_start']); ?>">
      </div>

      <div class="form-group">
        <label for="term_end">Term End Date <span class="req">*</span></label>
        <input type="date" id="term_end" name="term_end" required value="<?php echo pan_e($form['term_end']); ?>">
      </div>
    </div>

    <div class="form-group">
      <label for="notes">Appointment Notes (optional)</label>
      <input type="text" id="notes" name="notes" maxlength="500"
             placeholder="e.g., Elected in AGM 2026"
             value="<?php echo pan_e($form['notes']); ?>">
    </div>

    <?php if ($isEdit): ?>
      <div class="form-group">
        <label for="reason">Correction Reason (required, saved in audit log) <span class="req">*</span></label>
        <input type="text" id="reason" name="reason" maxlength="500" required
               placeholder="e.g., Corrected term end date typo"
               value="<?php echo pan_e($form['reason']); ?>">
      </div>
    <?php endif; ?>

    <div class="actions-row">
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Save Correction' : 'Record Appointment'; ?></button>
      <a class="btn" href="oca_panels.php">Cancel</a>
    </div>
  </form>
</div>

<script src="assets/panel.js"></script>
<?php
pan_render_footer();
