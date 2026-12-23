<?php
declare(strict_types=1);

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../portal_auth.php';

$user = portal_require_login('../login.php');
$isOca = portal_is_oca($user);
$errors = [];

$clubsRes = $conn->query('SELECT club_id, club_name FROM Club ORDER BY club_name ASC');
$clubs = $clubsRes ? $clubsRes->fetch_all(MYSQLI_ASSOC) : [];

$form = [
    'club_id'            => $isOca ? 0 : (int) $user['club_id'],
    'title'              => '',
    'description'        => '',
    'event_date'         => '',
    'start_time'         => '',
    'end_time'           => '',
    'venue'              => '',
    'expected_attendees' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!portal_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token verification failed. Please refresh and try again.';
    } else {
        $clubId = $isOca ? (int) ($_POST['club_id'] ?? 0) : (int) $user['club_id'];
        $title = trim((string) ($_POST['title'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        $date = trim((string) ($_POST['event_date'] ?? ''));
        $start = trim((string) ($_POST['start_time'] ?? ''));
        $end = trim((string) ($_POST['end_time'] ?? ''));
        $venue = trim((string) ($_POST['venue'] ?? ''));
        $att = filter_var($_POST['expected_attendees'] ?? '', FILTER_VALIDATE_INT);

        $form = [
            'club_id'            => $clubId,
            'title'              => $title,
            'description'        => $desc,
            'event_date'         => $date,
            'start_time'         => $start,
            'end_time'           => $end,
            'venue'              => $venue,
            'expected_attendees' => (string) ($_POST['expected_attendees'] ?? ''),
        ];

        if ($clubId <= 0 || $title === '' || $desc === '' || $venue === '') {
            $errors[] = 'Please fill in all required fields.';
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            $errors[] = 'Please enter a valid event date.';
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $start) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $end) || strtotime($end) <= strtotime($start)) {
            $errors[] = 'End time must be later than start time.';
        }
        if ($att === false || $att < 1) {
            $errors[] = 'Expected attendees must be at least 1.';
        }

        if (empty($errors)) {
            $stmt = $conn->prepare(
                "INSERT INTO Event (club_id, submitted_by, title, description, event_date, start_time, end_time, venue, expected_attendees, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')"
            );
            $stmt->bind_param('iissssssi', $clubId, $user['user_id'], $title, $desc, $date, $start, $end, $venue, $att);
            if ($stmt->execute()) {
                $stmt->close();
                portal_set_flash('success', 'Event proposal submitted! Once approved by OCA, it will automatically appear in Budget Requests, Resource Booking, and Post-Event Reports.');
                header('Location: event_proposals.php');
                exit;
            }
            $stmt->close();
            $errors[] = 'Could not save event proposal.';
        }
    }
}

if ($isOca) {
    $res = $conn->query('SELECT e.*, c.club_name FROM Event e INNER JOIN Club c ON c.club_id = e.club_id ORDER BY e.created_at DESC, e.event_id DESC');
    $events = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
} else {
    $st = $conn->prepare('SELECT e.*, c.club_name FROM Event e INNER JOIN Club c ON c.club_id = e.club_id WHERE e.club_id = ? ORDER BY e.created_at DESC, e.event_id DESC');
    $st->bind_param('i', $user['club_id']);
    $st->execute();
    $events = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
}

portal_render_header('Event Proposals', 'events', '../');
?>
<div class="card">
  <h1>Submit Event Proposal (Integrated with Shared <code>Event</code> Table)</h1>
  <p class="muted">Approving a proposal here automatically unlocks it across Budget Requests (F2), Resource Booking (F7), Calendar (F3), and Post-Event Reports (F5).</p>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
      <?php foreach ($errors as $e): ?><div><?php echo portal_e($e); ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo portal_e(portal_csrf_token()); ?>">
    <div class="form-grid">
      <?php if ($isOca): ?>
        <div class="form-group">
          <label for="club_id">Club</label>
          <select id="club_id" name="club_id" required>
            <option value="">-- Select Club --</option>
            <?php foreach ($clubs as $c): ?>
              <option value="<?php echo (int) $c['club_id']; ?>" <?php echo (int) $form['club_id'] === (int) $c['club_id'] ? 'selected' : ''; ?>>
                <?php echo portal_e($c['club_name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="form-group">
        <label for="title">Event Title</label>
        <input type="text" id="title" name="title" required value="<?php echo portal_e($form['title']); ?>">
      </div>
      <div class="form-group">
        <label for="venue">Venue</label>
        <input type="text" id="venue" name="venue" required value="<?php echo portal_e($form['venue']); ?>">
      </div>
      <div class="form-group">
        <label for="event_date">Event Date</label>
        <input type="date" id="event_date" name="event_date" required value="<?php echo portal_e($form['event_date']); ?>">
      </div>
      <div class="form-group">
        <label for="start_time">Start Time</label>
        <input type="time" id="start_time" name="start_time" required value="<?php echo portal_e($form['start_time']); ?>">
      </div>
      <div class="form-group">
        <label for="end_time">End Time</label>
        <input type="time" id="end_time" name="end_time" required value="<?php echo portal_e($form['end_time']); ?>">
      </div>
      <div class="form-group">
        <label for="expected_attendees">Expected Attendees</label>
        <input type="number" id="expected_attendees" name="expected_attendees" min="1" required value="<?php echo portal_e($form['expected_attendees']); ?>">
      </div>
    </div>

    <div class="form-group">
      <label for="description">Description</label>
      <textarea id="description" name="description" required><?php echo portal_e($form['description']); ?></textarea>
    </div>

    <button type="submit" class="btn btn-primary">Submit Event Proposal</button>
  </form>
</div>

<div class="card">
  <h2><?php echo $isOca ? 'All Event Proposals' : 'My Club\'s Event Proposals'; ?></h2>
  <?php if (empty($events)): ?>
    <p class="muted">No event proposals submitted yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Event</th><th>Club</th><th>Date &amp; Time</th><th>Venue</th><th>Status</th><th>OCA Note</th></tr>
        </thead>
        <tbody>
          <?php foreach ($events as $ev): ?>
            <tr>
              <td><strong><?php echo portal_e($ev['title']); ?></strong></td>
              <td><?php echo portal_e($ev['club_name']); ?></td>
              <td><?php echo portal_e($ev['event_date']); ?><br><small class="muted"><?php echo portal_e(($ev['start_time'] ?: '') . ' - ' . ($ev['end_time'] ?: '')); ?></small></td>
              <td><?php echo portal_e($ev['venue'] ?: '-'); ?></td>
              <td><span class="badge badge-<?php echo portal_e($ev['status']); ?>"><?php echo portal_e($ev['status']); ?></span></td>
              <td><?php echo portal_e($ev['oca_note'] ?: '-'); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
portal_render_footer();
