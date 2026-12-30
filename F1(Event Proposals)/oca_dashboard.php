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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
    <style>
        .proposal { background: #fff; border: 1px solid #e2e8f0; padding: 22px; margin: 16px 0; border-radius: 14px; box-shadow: 0 1px 3px rgba(15,23,42,.05); }
        .proposal button { padding: 8px 16px; border: 1px solid transparent; color: #fff; cursor: pointer; border-radius: 8px; margin: 10px 8px 0 0; font-size: 0.85rem; font-weight: 600; font-family: inherit; }
        .approve { background: #059669; border-color: #047857; }
        .approve:hover { background: #047857; }
        .reject { background: #e11d48; border-color: #be123c; }
        .reject:hover { background: #be123c; }
        .status { font-weight: 700; }
        .clash-warning { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; padding: 6px 12px; border-radius: 999px; font-weight: 700; font-size: 0.78rem; margin-bottom: 10px; display: inline-block; }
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
