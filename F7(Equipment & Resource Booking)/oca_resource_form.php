<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/resource_guard.php';
require_once __DIR__ . '/booking_lib.php';

$user = res_require_oca();

$resourceId = isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : (isset($_POST['resource_id']) ? (int) $_POST['resource_id'] : 0);
$isEdit = $resourceId > 0;
$existing = null;

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM Resource WHERE resource_id = ? LIMIT 1');
    $stmt->bind_param('i', $resourceId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        res_render_error_page(404, 'Resource Not Found', 'The requested resource does not exist.', 'oca_resources.php', 'Back to Inventory');
    }
}

$errors = [];
$form = [
    'resource_name'  => $existing['resource_name'] ?? '',
    'category'       => $existing['category'] ?? 'Audio/Visual',
    'description'    => $existing['description'] ?? '',
    'total_quantity' => $existing['total_quantity'] ?? 1,
    'is_active'      => $existing ? (int) $existing['is_active'] : 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['resource_name'] ?? ''));
    $category = trim((string) ($_POST['category'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $qtyValid = filter_var($_POST['total_quantity'] ?? '', FILTER_VALIDATE_INT);
    $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

    $form = [
        'resource_name'  => $name,
        'category'       => $category,
        'description'    => $description,
        'total_quantity' => $_POST['total_quantity'] ?? '',
        'is_active'      => $isActive,
    ];

    if (!res_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh and try again.';
    } elseif ($qtyValid === false || $qtyValid < 1) {
        $errors[] = 'Total inventory quantity must be a positive whole number (at least 1).';
    } else {
        if ($isEdit) {
            $result = res_update_resource($conn, $resourceId, $name, $category, $description, $qtyValid, $isActive);
            if ($result['ok']) {
                res_set_flash('success', 'Resource "' . $name . '" updated successfully.');
                header('Location: oca_resources.php');
                exit;
            }
            $errors[] = $result['error'];
        } else {
            $result = res_create_resource($conn, $name, $category, $description, $qtyValid, $isActive);
            if ($result['ok']) {
                res_set_flash('success', 'New resource "' . $name . '" added to inventory.');
                header('Location: oca_resources.php');
                exit;
            }
            $errors[] = $result['error'];
        }
    }
}

res_render_header($isEdit ? 'Edit Resource' : 'Add Resource', 'oca_resources');
?>
<div class="card" style="max-width:720px; margin:0 auto;">
  <div class="page-head">
    <div>
      <h1><?php echo $isEdit ? 'Edit Resource #' . $resourceId : 'Add New Resource'; ?></h1>
      <p class="muted">
        <?php echo $isEdit
            ? 'Reducing inventory below overlapping active reservations (Approved + Pending) is automatically blocked.'
            : 'Register a shared equipment item or resource available for club event bookings.'; ?>
      </p>
    </div>
    <a href="oca_resources.php" class="btn">&larr; Back to Inventory</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <?php foreach ($errors as $err): ?>
        <div><?php echo res_e($err); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST"
        <?php if ($isEdit): ?>
        data-confirm="Save changes to this resource inventory record?"
        <?php endif; ?>>
    <input type="hidden" name="csrf_token" value="<?php echo res_e(res_csrf_token()); ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="resource_id" value="<?php echo $resourceId; ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="resource_name">Resource Name <span class="req">*</span></label>
      <input type="text" id="resource_name" name="resource_name" maxlength="150" required
             placeholder="e.g., Projector, Sound System, Event Booth"
             value="<?php echo res_e((string) $form['resource_name']); ?>">
    </div>

    <div class="form-grid">
      <div class="form-group">
        <label for="category">Category <span class="req">*</span></label>
        <input type="text" id="category" name="category" maxlength="100" required
               placeholder="e.g., Audio/Visual, Furniture, Booth, Cables"
               value="<?php echo res_e((string) $form['category']); ?>">
      </div>

      <div class="form-group">
        <label for="total_quantity">Total Inventory Quantity <span class="req">*</span></label>
        <input type="number" id="total_quantity" name="total_quantity" min="1" step="1" required
               value="<?php echo res_e((string) $form['total_quantity']); ?>">
      </div>
    </div>

    <div class="form-group">
      <label for="description">Description / Condition Notes</label>
      <textarea id="description" name="description" placeholder="Optional details such as model, included cables, or setup notes."><?php echo res_e((string) $form['description']); ?></textarea>
    </div>

    <div class="form-group">
      <label class="checkbox-row">
        <input type="checkbox" name="is_active" value="1" <?php echo (int) $form['is_active'] === 1 ? 'checked' : ''; ?>>
        <span>Active (available for new booking requests)</span>
      </label>
    </div>

    <div class="actions-row">
      <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Save Changes' : 'Add Resource'; ?></button>
      <a href="oca_resources.php" class="btn">Cancel</a>
    </div>
  </form>
</div>

<script src="assets/resource.js"></script>
<?php
res_render_footer();
