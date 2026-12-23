<?php
declare(strict_types=1);

/**
 * Core Event Calendar retrieval & advisory clash-detection library (Feature 3).
 *
 * Uses existing shared portal tables directly: Event, Club (no duplicate event table).
 * Default upcoming visibility rules:
 * - Includes ONLY status IN ('Approved', 'Pending') (case-insensitive).
 * - Excludes past, Rejected, Cancelled, and Completed events from the default upcoming view.
 * - Month filter: event_date >= monthStart AND event_date < nextMonthStart.
 * - Role privacy enforced in SQL/PHP:
 *   * OCA staff: all upcoming Approved events + all upcoming Pending proposals.
 *   * Club members: all upcoming Approved events + ONLY their OWN club's Pending proposals.
 */

function cal_validate_month_year($monthRaw, $yearRaw): array
{
    $hasMonth = $monthRaw !== null && $monthRaw !== '';
    $hasYear = $yearRaw !== null && $yearRaw !== '';

    if (!$hasMonth && !$hasYear) {
        return ['ok' => true, 'month' => (int) date('n'), 'year' => (int) date('Y')];
    }

    $month = filter_var($monthRaw, FILTER_VALIDATE_INT);
    $year = filter_var($yearRaw, FILTER_VALIDATE_INT);

    if ($month === false || $month < 1 || $month > 12) {
        return ['ok' => false, 'error' => 'Invalid month parameter. Month must be an integer between 1 and 12.'];
    }
    if ($year === false || $year < 2000 || $year > 2100) {
        return ['ok' => false, 'error' => 'Invalid year parameter. Year must be an integer between 2000 and 2100.'];
    }

    return ['ok' => true, 'month' => (int) $month, 'year' => (int) $year];
}

function cal_normalize_status(string $raw): string
{
    $lower = strtolower(trim($raw));
    if ($lower === 'approved') return 'Approved';
    if ($lower === 'pending') return 'Pending';
    if ($lower === 'rejected') return 'Rejected';
    if ($lower === 'cancelled' || $lower === 'canceled') return 'Cancelled';
    if ($lower === 'completed') return 'Completed';
    return trim($raw) !== '' ? trim($raw) : 'Unknown';
}

function cal_normalize_venue(?string $venue): string
{
    $trimmed = trim((string) $venue);
    if ($trimmed === '') {
        return '';
    }
    return strtolower((string) preg_replace('/\s+/', ' ', $trimmed));
}

function cal_format_time(?string $time): ?string
{
    if ($time === null || trim($time) === '') {
        return null;
    }
    $ts = strtotime($time);
    return $ts !== false ? date('h:i A', $ts) : $time;
}

/**
 * Checks if an event has ended earlier today (uses consistent server time).
 */
function cal_is_past_event(array $ev, string $todayDate, string $nowTime): bool
{
    $evDate = (string) ($ev['event_date'] ?? '');
    if ($evDate === '' || $evDate < $todayDate) {
        return true;
    }
    if ($evDate === $todayDate && !empty($ev['end_time'])) {
        return (string) $ev['end_time'] <= $nowTime;
    }
    return false;
}

/**
 * Validates whether a single event has complete venue and time range for clash checking.
 * Returns null if complete, or an explanatory reason string if incomplete/invalid.
 */
function cal_clash_completeness_issue(array $ev): ?string
{
    $missing = [];
    if (cal_normalize_venue($ev['venue'] ?? null) === '') {
        $missing[] = 'venue';
    }
    if (empty($ev['start_time'])) {
        $missing[] = 'start time';
    }
    if (empty($ev['end_time'])) {
        $missing[] = 'end time';
    }
    if (!empty($missing)) {
        return 'Cannot fully check clash: missing ' . implode(', ', $missing) . '.';
    }
    if ((string) $ev['end_time'] <= (string) $ev['start_time']) {
        return 'Cannot fully check clash: end time must be later than start time.';
    }
    return null;
}

/**
 * Retrieves upcoming Approved events and Pending proposals for the selected month,
 * enforcing role and club visibility in SQL.
 */
function cal_fetch_month_events(mysqli $conn, array $user, int $month, int $year): array
{
    $firstDay = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $nextMonth = $firstDay->modify('+1 month');
    $monthStart = $firstDay->format('Y-m-d');
    $nextMonthStart = $nextMonth->format('Y-m-d');
    $todayDate = date('Y-m-d');
    $nowTime = date('H:i:s');

    $isOca = cal_is_oca($user);

    // Month window: [monthStart, nextMonthStart) AND event_date >= todayDate (exclude past dates)
    if ($isOca) {
        $sql = "SELECT e.event_id, e.club_id, e.title, e.event_date, e.start_time, e.end_time,
                       e.venue, e.status, c.club_name
                FROM Event e
                INNER JOIN Club c ON c.club_id = e.club_id
                WHERE e.event_date >= ?
                  AND e.event_date < ?
                  AND e.event_date >= ?
                  AND LOWER(TRIM(e.status)) IN ('approved', 'pending')
                ORDER BY e.event_date ASC, e.start_time ASC, e.event_id ASC";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log('F3 month query prep failed (OCA): ' . $conn->error);
            return ['ok' => false, 'error' => 'Could not load calendar events.'];
        }
        $stmt->bind_param('sss', $monthStart, $nextMonthStart, $todayDate);
    } else {
        $clubId = (int) ($user['club_id'] ?? 0);
        $sql = "SELECT e.event_id, e.club_id, e.title, e.event_date, e.start_time, e.end_time,
                       e.venue, e.status, c.club_name
                FROM Event e
                INNER JOIN Club c ON c.club_id = e.club_id
                WHERE e.event_date >= ?
                  AND e.event_date < ?
                  AND e.event_date >= ?
                  AND (
                        LOWER(TRIM(e.status)) = 'approved'
                        OR (LOWER(TRIM(e.status)) = 'pending' AND e.club_id = ?)
                      )
                ORDER BY e.event_date ASC, e.start_time ASC, e.event_id ASC";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log('F3 month query prep failed (Club): ' . $conn->error);
            return ['ok' => false, 'error' => 'Could not load calendar events.'];
        }
        $stmt->bind_param('sssi', $monthStart, $nextMonthStart, $todayDate, $clubId);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    $rawRows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();

    // Filter out events whose end_time already passed earlier today
    $events = [];
    foreach ($rawRows as $row) {
        if (cal_is_past_event($row, $todayDate, $nowTime)) {
            continue;
        }
        $row['event_id'] = (int) $row['event_id'];
        $row['club_id'] = (int) $row['club_id'];
        $row['status'] = cal_normalize_status((string) $row['status']);
        $events[] = $row;
    }

    return [
        'ok'               => true,
        'month'            => $month,
        'year'             => $year,
        'month_name'       => $firstDay->format('F Y'),
        'days_in_month'    => (int) $firstDay->format('t'),
        'starting_weekday' => (int) $firstDay->format('w'),
        'today'            => $todayDate,
        'events'           => cal_analyze_clashes($events),
    ];
}

/**
 * Advisory server-side clash detection across the already permission-filtered event list.
 *
 * Rules:
 * - Overlap: a.start_time < b.end_time AND b.start_time < a.end_time.
 *   Back-to-back events (10:00-12:00 and 12:00-14:00) do NOT overlap.
 * - Never compares an event with itself (a.event_id !== b.event_id).
 * - Missing/invalid venue or time -> clash_status = 'incomplete' (never silently "clear").
 * - Same-venue overlapping time -> primary clash warning (clash_status = 'clash').
 * - Different-venue overlapping time -> kept separate in 'other_venue_overlaps'.
 */
function cal_analyze_clashes(array $events): array
{
    $enriched = [];
    foreach ($events as $ev) {
        $issue = cal_clash_completeness_issue($ev);
        $ev['completeness_issue'] = $issue;
        $ev['clash_status'] = $issue !== null ? 'incomplete' : 'clear';
        $ev['venue_clashes'] = [];
        $ev['other_venue_overlaps'] = [];
        $ev['time_display'] = (!empty($ev['start_time']) && !empty($ev['end_time']))
            ? (cal_format_time($ev['start_time']) . ' - ' . cal_format_time($ev['end_time']))
            : (!empty($ev['start_time']) ? ('Starts ' . cal_format_time($ev['start_time']) . ' (end time unavailable)') : 'Time unavailable');
        $ev['venue_display'] = trim((string) ($ev['venue'] ?? '')) !== '' ? trim((string) $ev['venue']) : 'Venue unavailable';
        $enriched[] = $ev;
    }

    $count = count($enriched);
    for ($i = 0; $i < $count; $i++) {
        if ($enriched[$i]['completeness_issue'] !== null) {
            continue;
        }
        $a = $enriched[$i];
        $venueA = cal_normalize_venue($a['venue']);

        for ($j = $i + 1; $j < $count; $j++) {
            if ($enriched[$j]['completeness_issue'] !== null) {
                continue;
            }
            $b = $enriched[$j];

            // Never compare an event with itself or events on different dates
            if ($a['event_id'] === $b['event_id'] || $a['event_date'] !== $b['event_date']) {
                continue;
            }

            // Strict interval overlap: end == start is back-to-back (NOT a clash)
            $overlaps = ($a['start_time'] < $b['end_time']) && ($b['start_time'] < $a['end_time']);
            if (!$overlaps) {
                continue;
            }

            $venueB = cal_normalize_venue($b['venue']);
            $summaryForA = [
                'event_id'     => $b['event_id'],
                'title'        => $b['title'],
                'club_name'    => $b['club_name'],
                'event_date'   => $b['event_date'],
                'time_display' => $b['time_display'],
                'venue'        => $b['venue_display'],
                'status'       => $b['status'],
            ];
            $summaryForB = [
                'event_id'     => $a['event_id'],
                'title'        => $a['title'],
                'club_name'    => $a['club_name'],
                'event_date'   => $a['event_date'],
                'time_display' => $a['time_display'],
                'venue'        => $a['venue_display'],
                'status'       => $a['status'],
            ];

            if ($venueA === $venueB) {
                $enriched[$i]['clash_status'] = 'clash';
                $enriched[$j]['clash_status'] = 'clash';
                $enriched[$i]['venue_clashes'][] = $summaryForA;
                $enriched[$j]['venue_clashes'][] = $summaryForB;
            } else {
                $enriched[$i]['other_venue_overlaps'][] = $summaryForA;
                $enriched[$j]['other_venue_overlaps'][] = $summaryForB;
            }
        }
    }

    return $enriched;
}

/**
 * Fetches one event's details with strict server-side role/club authorization
 * and compares it against other upcoming Approved/Pending events visible to this user.
 */
function cal_fetch_event_detail(mysqli $conn, array $user, int $eventId): array
{
    if ($eventId <= 0) {
        return ['ok' => false, 'code' => 400, 'error' => 'Invalid event ID.'];
    }

    $sql = "SELECT e.event_id, e.club_id, e.title, e.description, e.event_date,
                   e.start_time, e.end_time, e.venue, e.status, e.created_at,
                   c.club_name
            FROM Event e
            INNER JOIN Club c ON c.club_id = e.club_id
            WHERE e.event_id = ?
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('F3 detail query prep failed: ' . $conn->error);
        return ['ok' => false, 'code' => 500, 'error' => 'Could not load event details.'];
    }
    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $event = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$event) {
        return ['ok' => false, 'code' => 404, 'error' => 'Event not found.'];
    }

    $event['event_id'] = (int) $event['event_id'];
    $event['club_id'] = (int) $event['club_id'];
    $event['status'] = cal_normalize_status((string) $event['status']);
    $isOca = cal_is_oca($user);

    // Server-side authorization check:
    // Club members can view Approved events or their OWN club's proposals only.
    if (!$isOca) {
        $sameClub = ($user['club_id'] !== null && $event['club_id'] === $user['club_id']);
        if ($event['status'] !== 'Approved' && !$sameClub) {
            return ['ok' => false, 'code' => 403, 'error' => 'Access denied: you do not have permission to view another club\'s non-approved proposal.'];
        }
    }

    // Check conflicts against other upcoming visible events on the same date
    $todayDate = date('Y-m-d');
    $nowTime = date('H:i:s');
    $issue = cal_clash_completeness_issue($event);
    $event['completeness_issue'] = $issue;
    $event['clash_status'] = $issue !== null ? 'incomplete' : 'clear';
    $event['venue_clashes'] = [];
    $event['other_venue_overlaps'] = [];
    $event['time_display'] = (!empty($event['start_time']) && !empty($event['end_time']))
        ? (cal_format_time($event['start_time']) . ' - ' . cal_format_time($event['end_time']))
        : (!empty($event['start_time']) ? ('Starts ' . cal_format_time($event['start_time']) . ' (end time unavailable)') : 'Time unavailable');
    $event['venue_display'] = trim((string) ($event['venue'] ?? '')) !== '' ? trim((string) $event['venue']) : 'Venue unavailable';

    $isActiveUpcoming = in_array($event['status'], ['Approved', 'Pending'], true)
        && !cal_is_past_event($event, $todayDate, $nowTime);

    if ($issue === null && $isActiveUpcoming) {
        if ($isOca) {
            $cSql = "SELECT e.event_id, e.club_id, e.title, e.event_date, e.start_time, e.end_time,
                            e.venue, e.status, c.club_name
                     FROM Event e
                     INNER JOIN Club c ON c.club_id = e.club_id
                     WHERE e.event_date = ?
                       AND e.event_id <> ?
                       AND LOWER(TRIM(e.status)) IN ('approved', 'pending')
                     ORDER BY e.start_time ASC, e.event_id ASC";
            $cStmt = $conn->prepare($cSql);
            $cStmt->bind_param('si', $event['event_date'], $event['event_id']);
        } else {
            $clubId = (int) ($user['club_id'] ?? 0);
            $cSql = "SELECT e.event_id, e.club_id, e.title, e.event_date, e.start_time, e.end_time,
                            e.venue, e.status, c.club_name
                     FROM Event e
                     INNER JOIN Club c ON c.club_id = e.club_id
                     WHERE e.event_date = ?
                       AND e.event_id <> ?
                       AND (
                             LOWER(TRIM(e.status)) = 'approved'
                             OR (LOWER(TRIM(e.status)) = 'pending' AND e.club_id = ?)
                           )
                     ORDER BY e.start_time ASC, e.event_id ASC";
            $cStmt = $conn->prepare($cSql);
            $cStmt->bind_param('sii', $event['event_date'], $event['event_id'], $clubId);
        }

        if ($cStmt) {
            $cStmt->execute();
            $peers = $cStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $cStmt->close();

            $venueA = cal_normalize_venue($event['venue']);
            foreach ($peers as $p) {
                if (cal_is_past_event($p, $todayDate, $nowTime)) continue;
                if (cal_clash_completeness_issue($p) !== null) continue;
                $overlaps = ($event['start_time'] < $p['end_time']) && ($p['start_time'] < $event['end_time']);
                if (!$overlaps) continue;

                $peerSummary = [
                    'event_id'     => (int) $p['event_id'],
                    'title'        => $p['title'],
                    'club_name'    => $p['club_name'],
                    'event_date'   => $p['event_date'],
                    'time_display' => cal_format_time($p['start_time']) . ' - ' . cal_format_time($p['end_time']),
                    'venue'        => trim((string) $p['venue']),
                    'status'       => cal_normalize_status((string) $p['status']),
                ];

                if (cal_normalize_venue($p['venue']) === $venueA) {
                    $event['clash_status'] = 'clash';
                    $event['venue_clashes'][] = $peerSummary;
                } else {
                    $event['other_venue_overlaps'][] = $peerSummary;
                }
            }
        }
    }

    return ['ok' => true, 'event' => $event];
}
