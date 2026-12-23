<?php
declare(strict_types=1);

require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../portal_auth.php';

portal_require_login('../login.php');

$month = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('m');
$year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
    $month = (int) date('m');
    $year = (int) date('Y');
}

$firstDay = new DateTime("$year-$month-01");
$nextMonth = (clone $firstDay)->modify('+1 month');
$daysInMonth = (int) $firstDay->format('t');
$startingDay = (int) $firstDay->format('w');

$startDate = $firstDay->format('Y-m-d');
$endDate = $nextMonth->format('Y-m-d');
$monthName = $firstDay->format('F Y');

$stmt = $conn->prepare(
    'SELECT e.*, c.club_name
     FROM Event e
     INNER JOIN Club c ON c.club_id = e.club_id
     WHERE e.event_date >= ? AND e.event_date < ?
     ORDER BY e.event_date, e.start_time'
);
$stmt->bind_param('ss', $startDate, $endDate);
$stmt->execute();
$result = $stmt->get_result();

$events = [];
while ($row = $result->fetch_assoc()) {
    $day = (int) date('j', strtotime($row['event_date']));
    $events[$day][] = $row;
}
$stmt->close();

$conflicts = [];
foreach ($events as $dayEvents) {
    $n = count($dayEvents);
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $e1 = $dayEvents[$i]; $e2 = $dayEvents[$j];
            if (strcasecmp($e1['status'], 'Rejected') === 0 || strcasecmp($e2['status'], 'Rejected') === 0) continue;
            if ($e1['venue'] && $e2['venue'] && strcasecmp(trim($e1['venue']), trim($e2['venue'])) === 0 &&
                $e1['start_time'] < $e2['end_time'] && $e2['start_time'] < $e1['end_time']) {
                $conflicts[(int) $e1['event_id']] = true;
                $conflicts[(int) $e2['event_id']] = true;
            }
        }
    }
}

$prev = (clone $firstDay)->modify('-1 month');
$next = (clone $firstDay)->modify('+1 month');

portal_render_header('Event Calendar', 'calendar', '../');
?>
<div class="card">
  <div class="cal-nav">
    <a class="btn btn-primary btn-sm" href="?month=<?php echo $prev->format('n'); ?>&year=<?php echo $prev->format('Y'); ?>">&laquo; Previous</a>
    <h1><?php echo portal_e($monthName); ?></h1>
    <a class="btn btn-primary btn-sm" href="?month=<?php echo $next->format('n'); ?>&year=<?php echo $next->format('Y'); ?>">Next &raquo;</a>
  </div>

  <div class="calendar">
    <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd): ?>
      <div class="weekday"><?php echo $wd; ?></div>
    <?php endforeach; ?>
    <?php for ($i = 0; $i < $startingDay; $i++): ?>
      <div class="day"></div>
    <?php endfor; ?>
    <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
      <div class="day">
        <div class="day-number"><?php echo $d; ?></div>
        <?php foreach ($events[$d] ?? [] as $ev): ?>
          <?php $cls = 'ev-' . $ev['status'] . (isset($conflicts[(int) $ev['event_id']]) ? ' ev-conflict' : ''); ?>
          <div class="ev-pill <?php echo portal_e($cls); ?>">
            <strong><?php echo portal_e($ev['title']); ?></strong><br>
            <?php echo portal_e($ev['club_name']); ?><br>
            <?php echo portal_e(($ev['start_time'] ?: '') . ' - ' . ($ev['end_time'] ?: '')); ?><br>
            Venue: <?php echo portal_e($ev['venue'] ?: '-'); ?><br>
            Status: <?php echo portal_e($ev['status']); ?>
            <?php if (isset($conflicts[(int) $ev['event_id']])): ?>
              <div class="clash-tag">CLASH!</div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endfor; ?>
  </div>
</div>
<?php
portal_render_footer();
