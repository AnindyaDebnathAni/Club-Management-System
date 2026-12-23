<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/auth.php';

$user = require_oca();
$flash = get_flash();

$allowedFilters = ['All', 'Pending', 'Approved', 'Rejected'];
$statusFilter = $_GET['status'] ?? 'All';
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'All';
}

// Handle approval or rejection
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $redirectStatus = $_POST['current_filter'] ?? 'All';
    if (!in_array($redirectStatus, $allowedFilters, true)) {
        $redirectStatus = 'All';
    }

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Security check failed. Please try again.');
    } else {
        $id = intval($_POST['proposal_id'] ?? 0);
        $action = $_POST['action'] ?? '';
        $note = trim($_POST['oca_note'] ?? '');

        if ($id > 0 && in_array($action, ['Approved', 'Rejected'], true)) {
            $sql = "UPDATE event_proposals
                    SET status = ?, oca_note = ?
                    WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("ssi", $action, $note, $id);
                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    set_flash('success', "Proposal #{$id} marked as {$action}.");
                } else {
                    set_flash('error', 'Error updating proposal.');
                }
                $stmt->close();
            } else {
                set_flash('error', 'Database query error.');
            }
        } else {
            set_flash('error', 'Invalid proposal or action.');
        }
    }

    header("Location: oca_dashboard.php?status=" . urlencode($redirectStatus));
    exit;
}

// Fetch all proposals first to detect any active venue/time clashes
$allSql = "SELECT id, proposed_date, start_time, end_time, venue, status FROM event_proposals WHERE status != 'Rejected'";
$allRes = $conn->query($allSql);
$byDate = [];
if ($allRes) {
    while ($r = $allRes->fetch_assoc()) {
        $byDate[$r['proposed_date']][] = $r;
    }
}

$conflicts = [];
foreach ($byDate as $dayList) {
    $cnt = count($dayList);
    for ($i = 0; $i < $cnt; $i++) {
        for ($j = $i + 1; $j < $cnt; $j++) {
            $e1 = $dayList[$i];
            $e2 = $dayList[$j];
            $sameVenue = strcasecmp(trim($e1['venue']), trim($e2['venue'])) === 0;
            $overlap = ($e1['start_time'] < $e2['end_time']) && ($e2['start_time'] < $e1['end_time']);
            if ($sameVenue && $overlap) {
                $conflicts[(int)$e1['id']] = true;
                $conflicts[(int)$e2['id']] = true;
            }
        }
    }
}

// Fetch proposals matching filter
if ($statusFilter === 'All') {
    $stmt = $conn->prepare("SELECT * FROM event_proposals ORDER BY created_at DESC, id DESC");
} else {
    $stmt = $conn->prepare("SELECT * FROM event_proposals WHERE status = ? ORDER BY created_at DESC, id DESC");
    $stmt->bind_param("s", $statusFilter);
}
$stmt->execute();
$result = $stmt->get_result();
$rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OCA Dashboard</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f2f4f8; margin: 0; padding: 20px; }
        .container { max-width: 900px; margin: 0 auto; }
        h2 { text-align: center; color: #243b64; }
        .filters { display: flex; justify-content: center; gap: 10px; margin: 16px 0; flex-wrap: wrap; }
        .filters a { padding: 8px 15px; border-radius: 5px; text-decoration: none; background: #fff; color: #243b64; border: 1px solid #cbd5e1; font-weight: bold; font-size: 14px; }
        .filters a.active { background: #243b64; color: #fff; border-color: #243b64; }
        .proposal { background: white; padding: 20px; margin: 18px auto; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        textarea { width: 100%; box-sizing: border-box; padding: 10px; border: 1px solid #cbd5e1; border-radius: 5px; font-family: inherit; }
        button { padding: 10px 18px; border: none; color: white; cursor: pointer; border-radius: 5px; margin: 5px 8px 0 0; font-size: 14px; }
        .approve { background: #16a34a; }
        .reject { background: #dc2626; }
        .status { font-weight: bold; }
        .clash-warning { background: #fee2e2; color: #991b1b; padding: 8px 12px; border-radius: 5px; font-weight: bold; margin-bottom: 10px; display: inline-block; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 16px; text-align: center; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    </style>
</head>
<body>

<?php render_nav('oca'); ?>

<div class="container">
    <h2>OCA Event Proposal Dashboard</h2>

    <div class="filters">
        <?php foreach ($allowedFilters as $f): ?>
            <a href="?status=<?php echo urlencode($f); ?>" class="<?php echo $statusFilter === $f ? 'active' : ''; ?>">
                <?php echo htmlspecialchars($f); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo htmlspecialchars($flash['message']); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($rows)): ?>
        <?php foreach ($rows as $row): ?>
            <div class="proposal">
                <h3><?php echo htmlspecialchars($row['event_title']); ?></h3>

                <?php if (isset($conflicts[(int)$row['id']])): ?>
                    <div class="clash-warning">VENUE / TIME CLASH DETECTED ON THIS DATE</div>
                <?php endif; ?>

                <p><b>Member:</b> <?php echo htmlspecialchars($row['member_name']); ?></p>
                <p><b>Club:</b> <?php echo htmlspecialchars($row['club_name']); ?></p>
                <p><b>Description:</b> <?php echo nl2br(htmlspecialchars($row['description'])); ?></p>
                <p><b>Date:</b> <?php echo htmlspecialchars($row['proposed_date']); ?></p>
                <p><b>Time:</b> <?php echo date('h:i A', strtotime($row['start_time'])) . ' - ' . date('h:i A', strtotime($row['end_time'])); ?></p>
                <p><b>Venue:</b> <?php echo htmlspecialchars($row['venue']); ?></p>
                <p><b>Expected Attendees:</b> <?php echo (int)$row['expected_attendees']; ?></p>
                <p class="status">Current Status: <?php echo htmlspecialchars($row['status']); ?></p>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token()); ?>">
                    <input type="hidden" name="proposal_id" value="<?php echo (int)$row['id']; ?>">
                    <input type="hidden" name="current_filter" value="<?php echo htmlspecialchars($statusFilter); ?>">

                    <label><b>OCA Note:</b></label><br><br>
                    <textarea name="oca_note" rows="3"><?php echo htmlspecialchars($row['oca_note'] ?? ''); ?></textarea>
                    <br>

                    <button class="approve" type="submit" name="action" value="Approved">Approve</button>
                    <button class="reject" type="submit" name="action" value="Rejected">Reject</button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <p style="text-align:center;">No event proposals found for this filter.</p>
    <?php endif; ?>
</div>

</body>
</html>
