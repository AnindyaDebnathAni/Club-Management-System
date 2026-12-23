<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/auth.php';

$user = require_login();
$flash = get_flash();
$errors = [];

$isOca = ($user['role'] === 'oca');

$formData = [
    'member_name' => $user['full_name'],
    'club_name' => $user['club_name'],
    'event_title' => '',
    'description' => '',
    'proposed_date' => '',
    'start_time' => '',
    'end_time' => '',
    'venue' => '',
    'expected_attendees' => '',
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = "Security check failed. Please refresh the page and try again.";
    } else {
        $member_name = $isOca ? trim($_POST['member_name'] ?? '') : $user['full_name'];
        $club_name = $isOca ? trim($_POST['club_name'] ?? '') : $user['club_name'];
        $event_title = trim($_POST['event_title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $proposed_date = trim($_POST['proposed_date'] ?? '');
        $start_time = trim($_POST['start_time'] ?? '');
        $end_time = trim($_POST['end_time'] ?? '');
        $venue = trim($_POST['venue'] ?? '');
        $expected_attendees = filter_var($_POST['expected_attendees'] ?? '', FILTER_VALIDATE_INT);

        $formData = [
            'member_name' => $member_name,
            'club_name' => $club_name,
            'event_title' => $event_title,
            'description' => $description,
            'proposed_date' => $proposed_date,
            'start_time' => $start_time,
            'end_time' => $end_time,
            'venue' => $venue,
            'expected_attendees' => (string)($_POST['expected_attendees'] ?? ''),
        ];

        if ($member_name === '' || $club_name === '' || $event_title === '' || $description === '' || $venue === '') {
            $errors[] = "Please fill in all required text fields.";
        }

        $dateObj = DateTime::createFromFormat('Y-m-d', $proposed_date);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $proposed_date) {
            $errors[] = "Please provide a valid proposed date.";
        }

        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $start_time) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $end_time)) {
            $errors[] = "Please provide valid start and end times.";
        } elseif (strtotime($end_time) <= strtotime($start_time)) {
            $errors[] = "End time must be after start time.";
        }

        if ($expected_attendees === false || $expected_attendees < 1) {
            $errors[] = "Expected attendees must be at least 1.";
        }

        if (empty($errors)) {
            $sql = "INSERT INTO event_proposals
                    (member_name, club_name, event_title, description,
                     proposed_date, start_time, end_time, venue, expected_attendees)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                $errors[] = "Database error: could not prepare proposal insert. Make sure setup_f1.sql was imported.";
            } else {
                $stmt->bind_param(
                    "ssssssssi",
                    $member_name,
                    $club_name,
                    $event_title,
                    $description,
                    $proposed_date,
                    $start_time,
                    $end_time,
                    $venue,
                    $expected_attendees
                );
                if ($stmt->execute()) {
                    $stmt->close();
                    set_flash('success', 'Event proposal submitted successfully!');
                    header("Location: event_proposal.php");
                    exit;
                } else {
                    $errors[] = "Error saving proposal: " . $stmt->error;
                    $stmt->close();
                }
            }
        }
    }
}

// Fetch proposals for the logged-in club (or all if OCA)
$proposals = [];
if ($isOca) {
    $res = $conn->query("SELECT * FROM event_proposals ORDER BY created_at DESC, id DESC");
    if ($res) {
        $proposals = $res->fetch_all(MYSQLI_ASSOC);
    }
} else {
    $pStmt = $conn->prepare("SELECT * FROM event_proposals WHERE club_name = ? ORDER BY created_at DESC, id DESC");
    if ($pStmt) {
        $pStmt->bind_param("s", $user['club_name']);
        $pStmt->execute();
        $res = $pStmt->get_result();
        if ($res) {
            $proposals = $res->fetch_all(MYSQLI_ASSOC);
        }
        $pStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Proposals</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f2f4f8; margin: 0; padding: 20px; }
        .container { max-width: 1100px; margin: 0 auto; }
        .card { background: #fff; padding: 22px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 24px; }
        h2 { color: #243b64; margin-top: 0; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; }
        label { display: block; font-weight: bold; margin-bottom: 5px; color: #334155; font-size: 14px; }
        input, textarea { width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 5px; box-sizing: border-box; font-family: inherit; }
        input[readonly] { background: #f1f5f9; color: #475569; }
        textarea { resize: vertical; min-height: 90px; }
        button { margin-top: 16px; background: #243b64; color: #fff; border: none; padding: 11px 22px; border-radius: 5px; font-size: 15px; cursor: pointer; }
        button:hover { background: #1a2c4b; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 16px; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #e2e8f0; padding: 10px; text-align: left; font-size: 14px; vertical-align: top; }
        th { background: #243b64; color: #fff; }
        .badge { display: inline-block; padding: 4px 9px; border-radius: 4px; font-weight: bold; font-size: 12px; }
        .badge-Pending { background: #fff0c2; color: #854d0e; }
        .badge-Approved { background: #d7f5df; color: #166534; }
        .badge-Rejected { background: #ffdada; color: #991b1b; }
    </style>
</head>
<body>

<?php render_nav('proposal'); ?>

<div class="container">
    <div class="card">
        <h2>Submit Event Proposal</h2>

        <?php if ($flash): ?>
            <div class="alert <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <?php echo htmlspecialchars($flash['message']); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $err): ?>
                    <div><?php echo htmlspecialchars($err); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token()); ?>">

            <div class="grid">
                <div>
                    <label for="member_name">Member Name</label>
                    <input type="text" id="member_name" name="member_name"
                           value="<?php echo htmlspecialchars($formData['member_name']); ?>"
                           <?php echo $isOca ? '' : 'readonly'; ?> required>
                </div>

                <div>
                    <label for="club_name">Club Name</label>
                    <input type="text" id="club_name" name="club_name"
                           value="<?php echo htmlspecialchars($formData['club_name']); ?>"
                           <?php echo $isOca ? '' : 'readonly'; ?> required>
                </div>

                <div>
                    <label for="event_title">Event Title</label>
                    <input type="text" id="event_title" name="event_title"
                           value="<?php echo htmlspecialchars($formData['event_title']); ?>" required>
                </div>

                <div>
                    <label for="venue">Venue</label>
                    <input type="text" id="venue" name="venue"
                           value="<?php echo htmlspecialchars($formData['venue']); ?>" required>
                </div>

                <div>
                    <label for="proposed_date">Proposed Date</label>
                    <input type="date" id="proposed_date" name="proposed_date"
                           value="<?php echo htmlspecialchars($formData['proposed_date']); ?>" required>
                </div>

                <div>
                    <label for="start_time">Start Time</label>
                    <input type="time" id="start_time" name="start_time"
                           value="<?php echo htmlspecialchars($formData['start_time']); ?>" required>
                </div>

                <div>
                    <label for="end_time">End Time</label>
                    <input type="time" id="end_time" name="end_time"
                           value="<?php echo htmlspecialchars($formData['end_time']); ?>" required>
                </div>

                <div>
                    <label for="expected_attendees">Expected Attendees</label>
                    <input type="number" id="expected_attendees" name="expected_attendees" min="1"
                           value="<?php echo htmlspecialchars($formData['expected_attendees']); ?>" required>
                </div>
            </div>

            <div style="margin-top: 14px;">
                <label for="description">Description</label>
                <textarea id="description" name="description" required><?php echo htmlspecialchars($formData['description']); ?></textarea>
            </div>

            <button type="submit">Submit Proposal</button>
        </form>
    </div>

    <div class="card">
        <h2><?php echo $isOca ? 'All Event Proposals' : 'My Club\'s Event Proposals'; ?></h2>
        <?php if (empty($proposals)): ?>
            <p>No event proposals submitted yet.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Event Title</th>
                        <th>Club</th>
                        <th>Date &amp; Time</th>
                        <th>Venue</th>
                        <th>Expected</th>
                        <th>Status</th>
                        <th>OCA Note</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($proposals as $p): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($p['event_title']); ?></strong><br>
                                <small>By <?php echo htmlspecialchars($p['member_name']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($p['club_name']); ?></td>
                            <td>
                                <?php echo htmlspecialchars($p['proposed_date']); ?><br>
                                <small><?php echo date('h:i A', strtotime($p['start_time'])) . ' - ' . date('h:i A', strtotime($p['end_time'])); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($p['venue']); ?></td>
                            <td><?php echo (int)$p['expected_attendees']; ?></td>
                            <td>
                                <span class="badge badge-<?php echo htmlspecialchars($p['status']); ?>">
                                    <?php echo htmlspecialchars($p['status']); ?>
                                </span>
                            </td>
                            <td><?php echo $p['oca_note'] ? nl2br(htmlspecialchars($p['oca_note'])) : '<em>-</em>'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
