<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/auth.php';

require_login();

// Get selected month and year
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Validate month and year
if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
    $month = (int)date('m');
    $year = (int)date('Y');
}

$firstDay = new DateTime("$year-$month-01");
$nextMonth = (clone $firstDay)->modify('+1 month');

$daysInMonth = (int)$firstDay->format('t');
$startingDay = (int)$firstDay->format('w');

$startDate = $firstDay->format('Y-m-d');
$endDate = $nextMonth->format('Y-m-d');

$monthName = $firstDay->format('F Y');

// Fetch events from database
$sql = "SELECT * FROM event_proposals
        WHERE proposed_date >= ? AND proposed_date < ?
        ORDER BY proposed_date, start_time";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $startDate, $endDate);
$stmt->execute();

$result = $stmt->get_result();

$events = [];

while ($row = $result->fetch_assoc()) {
    $day = (int)date('j', strtotime($row['proposed_date']));
    $events[$day][] = $row;
}

$stmt->close();

// Detect overlapping events at the same venue
$conflicts = [];

foreach ($events as $dayEvents) {
    $count = count($dayEvents);

    for ($i = 0; $i < $count; $i++) {
        for ($j = $i + 1; $j < $count; $j++) {
            $event1 = $dayEvents[$i];
            $event2 = $dayEvents[$j];

            // Rejected events are not considered active clashes
            if ($event1['status'] == 'Rejected' ||
                $event2['status'] == 'Rejected') {
                continue;
            }

            $sameVenue = strcasecmp(
                trim($event1['venue']),
                trim($event2['venue'])
            ) == 0;

            $overlap =
                $event1['start_time'] < $event2['end_time'] &&
                $event2['start_time'] < $event1['end_time'];

            if ($sameVenue && $overlap) {
                $conflicts[$event1['id']] = true;
                $conflicts[$event2['id']] = true;
            }
        }
    }
}

// Previous and next month navigation
$previousMonth = (clone $firstDay)->modify('-1 month');
$followingMonth = (clone $firstDay)->modify('+1 month');

$previousUrl = "?month=" . $previousMonth->format('n') .
               "&year=" . $previousMonth->format('Y');

$nextUrl = "?month=" . $followingMonth->format('n') .
           "&year=" . $followingMonth->format('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Calendar</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f4f8;
            margin: 0;
            padding: 20px;
        }

        h1 {
            text-align: center;
            color: #243b64;
        }

        .navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1100px;
            margin: 20px auto;
        }

        .navigation a {
            background: #243b64;
            color: white;
            padding: 10px 18px;
            text-decoration: none;
            border-radius: 5px;
        }

        .calendar {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            max-width: 1100px;
            margin: auto;
            background: white;
            border: 1px solid #ddd;
        }

        .weekday {
            background: #243b64;
            color: white;
            text-align: center;
            padding: 12px 2px;
            font-weight: bold;
        }

        .day {
            min-height: 140px;
            border: 1px solid #ddd;
            padding: 6px;
            overflow-wrap: anywhere;
        }

        .day-number {
            font-weight: bold;
            margin-bottom: 8px;
        }

        .event {
            padding: 7px;
            margin-bottom: 6px;
            border-radius: 5px;
            font-size: 12px;
        }

        .Pending {
            background: #fff0c2;
        }

        .Approved {
            background: #d7f5df;
        }

        .Rejected {
            background: #ffdada;
        }

        .conflict {
            border: 2px solid red;
        }

        .warning {
            color: red;
            font-weight: bold;
        }

        .legend {
            max-width: 1100px;
            margin: 20px auto;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        @media (max-width: 650px) {
            body {
                padding: 5px;
            }

            .day {
                min-height: 110px;
                padding: 3px;
                font-size: 11px;
            }

            .event {
                font-size: 10px;
                padding: 4px;
            }
        }
    </style>
</head>

<body>

<?php render_nav('calendar'); ?>

<h1>Club Management - Event Calendar</h1>

<div class="navigation">
    <a href="<?php echo htmlspecialchars($previousUrl); ?>">
        &laquo; Previous
    </a>

    <h2><?php echo htmlspecialchars($monthName); ?></h2>

    <a href="<?php echo htmlspecialchars($nextUrl); ?>">
        Next &raquo;
    </a>
</div>

<div class="calendar">
    <?php
    $weekdays = ['Sunday', 'Monday', 'Tuesday',
                 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    foreach ($weekdays as $weekday) {
        echo '<div class="weekday">' . $weekday . '</div>';
    }

    // Empty spaces before the first day
    for ($i = 0; $i < $startingDay; $i++) {
        echo '<div class="day"></div>';
    }

    // Display all days
    for ($day = 1; $day <= $daysInMonth; $day++) {
        echo '<div class="day">';
        echo '<div class="day-number">' . $day . '</div>';

        if (isset($events[$day])) {
            foreach ($events[$day] as $event) {
                $status = $event['status'];
                $id = $event['id'];
                $isConflict = isset($conflicts[$id]);
                $class = $status;

                if ($isConflict) {
                    $class .= ' conflict';
                }

                echo '<div class="event ' . htmlspecialchars($class) . '">';
                echo '<strong>' . htmlspecialchars($event['event_title']) . '</strong><br>';
                echo htmlspecialchars($event['club_name']) . '<br>';
                echo 'Time: ' . date('h:i A', strtotime($event['start_time'])) .
                     ' - ' . date('h:i A', strtotime($event['end_time'])) . '<br>';
                echo 'Venue: ' . htmlspecialchars($event['venue']) . '<br>';
                echo 'Status: ' . htmlspecialchars($status);

                if ($isConflict) {
                    echo '<br><span class="warning">VENUE/TIME CLASH!</span>';
                }

                echo '</div>';
            }
        }

        echo '</div>';
    }
    ?>
</div>

<div class="legend">
    <span>🟡 Pending</span>
    <span>🟢 Approved</span>
    <span>🔴 Rejected</span>
    <span class="warning">Red border = Venue/time clash</span>
</div>

</body>
</html>
