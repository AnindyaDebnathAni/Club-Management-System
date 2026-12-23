<?php
declare(strict_types=1);

/**
 * Core business logic for Equipment & Resource Booking (Feature 7).
 *
 * Reservation policy:
 * - Active inventory-consuming statuses: 'Pending' (temporary hold) and 'Approved' (confirmed).
 * - Released statuses (do NOT consume inventory): 'Rejected' and 'Cancelled'.
 * - Overlap rule: existing.start_datetime < requested_end AND existing.end_datetime > requested_start.
 *   Back-to-back bookings (10:00-12:00 and 12:00-14:00) do NOT overlap.
 *
 * Concurrency rule:
 * - Every inventory-changing operation runs inside a MySQL InnoDB transaction and acquires
 *   an exclusive row lock on Resource (`SELECT ... FROM Resource WHERE resource_id = ? FOR UPDATE`)
 *   BEFORE calculating overlapping reserved quantities and inserting/updating bookings.
 */

function res_is_event_approved(array $event): bool
{
    $status = strtolower(trim((string) ($event['status'] ?? $event['event_status'] ?? '')));
    return $status === 'approved';
}

/**
 * Parses a datetime string from HTML datetime-local ("YYYY-MM-DDTHH:MM") or SQL ("YYYY-MM-DD HH:MM:SS").
 */
function res_parse_datetime(string $raw): ?DateTimeImmutable
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return null;
    }
    $normalized = str_replace('T', ' ', $trimmed);
    $formats = ['Y-m-d H:i:s', 'Y-m-d H:i'];
    foreach ($formats as $fmt) {
        $dt = DateTimeImmutable::createFromFormat($fmt, $normalized);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);
        if ($dt instanceof DateTimeImmutable && !$hasErrors) {
            return $dt;
        }
    }
    return null;
}

/**
 * Validates start & end datetime strings and ensures end > start.
 * Returns ['ok' => true, 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s'] or ['ok' => false, 'error' => '...'].
 */
function res_validate_datetime_range(string $startRaw, string $endRaw): array
{
    $start = res_parse_datetime($startRaw);
    $end = res_parse_datetime($endRaw);

    if ($start === null || $end === null) {
        return ['ok' => false, 'error' => 'Please enter valid start and end dates and times.'];
    }
    if ($end <= $start) {
        return ['ok' => false, 'error' => 'Booking end date and time must be later than the start date and time.'];
    }
    return [
        'ok'    => true,
        'start' => $start->format('Y-m-d H:i:s'),
        'end'   => $end->format('Y-m-d H:i:s'),
    ];
}

/**
 * Detects whether a booking is affected by an event status change or schedule update.
 * Expects keys: event_status, event_date, event_start_time, event_end_time, start_datetime, end_datetime.
 */
function res_check_event_schedule_issue(array $row): ?string
{
    $evStatus = (string) ($row['event_status'] ?? '');
    if (!res_is_event_approved(['event_status' => $evStatus])) {
        return 'Event is no longer approved (current event status: ' . ($evStatus !== '' ? $evStatus : 'Unknown') . ').';
    }

    $eventDate = (string) ($row['event_date'] ?? '');
    $bookingStart = (string) ($row['start_datetime'] ?? '');
    $bookingEnd = (string) ($row['end_datetime'] ?? '');

    if ($eventDate !== '' && $bookingStart !== '' && $bookingEnd !== '') {
        $evStartTime = !empty($row['event_start_time']) ? (string) $row['event_start_time'] : '00:00:00';
        $evEndTime = !empty($row['event_end_time']) ? (string) $row['event_end_time'] : '23:59:59';
        $eventStartFull = $eventDate . ' ' . $evStartTime;
        $eventEndFull = $eventDate . ' ' . $evEndTime;

        if ($bookingStart < $eventStartFull || $bookingEnd > $eventEndFull) {
            return 'Schedule mismatch: booking period falls outside the event schedule (' . $eventDate . ' ' . substr($evStartTime, 0, 5) . ' - ' . substr($evEndTime, 0, 5) . ').';
        }
    }

    return null;
}

/**
 * Calculates total reserved units for a resource during [startDt, endDt).
 * MUST be called inside a transaction holding FOR UPDATE on the Resource row for write decisions.
 */
function res_get_reserved_quantity(mysqli $conn, int $resourceId, string $startDt, string $endDt, ?int $excludeBookingId = null): int
{
    if ($excludeBookingId !== null && $excludeBookingId > 0) {
        $sql = "SELECT COALESCE(SUM(requested_quantity), 0) AS reserved_qty
                FROM Event_Resource
                WHERE resource_id = ?
                  AND status IN ('Pending', 'Approved')
                  AND start_datetime < ?
                  AND end_datetime > ?
                  AND booking_id <> ?
                FOR UPDATE";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('issi', $resourceId, $endDt, $startDt, $excludeBookingId);
    } else {
        $sql = "SELECT COALESCE(SUM(requested_quantity), 0) AS reserved_qty
                FROM Event_Resource
                WHERE resource_id = ?
                  AND status IN ('Pending', 'Approved')
                  AND start_datetime < ?
                  AND end_datetime > ?
                FOR UPDATE";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iss', $resourceId, $endDt, $startDt);
    }

    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int) ($row['reserved_qty'] ?? 0);
}

/**
 * Read-only breakdown of availability (pending + approved reservations) for a time period.
 */
function res_get_availability_breakdown(mysqli $conn, int $resourceId, string $startDt, string $endDt, ?int $excludeBookingId = null): array
{
    $rStmt = $conn->prepare('SELECT resource_id, resource_name, total_quantity, is_active FROM Resource WHERE resource_id = ? LIMIT 1');
    $rStmt->bind_param('i', $resourceId);
    $rStmt->execute();
    $resource = $rStmt->get_result()->fetch_assoc();
    $rStmt->close();

    if (!$resource) {
        return ['ok' => false, 'error' => 'Resource not found.'];
    }

    $sql = "SELECT
                COALESCE(SUM(CASE WHEN status = 'Approved' THEN requested_quantity ELSE 0 END), 0) AS approved_qty,
                COALESCE(SUM(CASE WHEN status = 'Pending'  THEN requested_quantity ELSE 0 END), 0) AS pending_qty
            FROM Event_Resource
            WHERE resource_id = ?
              AND status IN ('Pending', 'Approved')
              AND start_datetime < ?
              AND end_datetime > ?";
    if ($excludeBookingId !== null && $excludeBookingId > 0) {
        $sql .= ' AND booking_id <> ?';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('issi', $resourceId, $endDt, $startDt, $excludeBookingId);
    } else {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iss', $resourceId, $endDt, $startDt);
    }
    $stmt->execute();
    $sum = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $total = (int) $resource['total_quantity'];
    $approved = (int) ($sum['approved_qty'] ?? 0);
    $pending = (int) ($sum['pending_qty'] ?? 0);
    $reserved = $approved + $pending;
    $available = max(0, $total - $reserved);

    return [
        'ok'            => true,
        'resource_id'   => (int) $resource['resource_id'],
        'resource_name' => (string) $resource['resource_name'],
        'is_active'     => (int) $resource['is_active'] === 1,
        'total'         => $total,
        'approved_qty'  => $approved,
        'pending_qty'   => $pending,
        'reserved'      => $reserved,
        'available'     => $available,
    ];
}

/**
 * Fetches overlapping active reservations for conflict visibility (OCA review page).
 */
function res_find_overlapping_bookings(mysqli $conn, int $resourceId, string $startDt, string $endDt, ?int $excludeBookingId = null): array
{
    $sql = "SELECT er.booking_id, er.requested_quantity, er.start_datetime, er.end_datetime, er.status,
                   e.title AS event_title, c.club_name
            FROM Event_Resource er
            INNER JOIN Event e ON e.event_id = er.event_id
            INNER JOIN Club c ON c.club_id = e.club_id
            WHERE er.resource_id = ?
              AND er.status IN ('Pending', 'Approved')
              AND er.start_datetime < ?
              AND er.end_datetime > ?";
    if ($excludeBookingId !== null && $excludeBookingId > 0) {
        $sql .= ' AND er.booking_id <> ?';
        $sql .= ' ORDER BY er.start_datetime ASC, er.booking_id ASC';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('issi', $resourceId, $endDt, $startDt, $excludeBookingId);
    } else {
        $sql .= ' ORDER BY er.start_datetime ASC, er.booking_id ASC';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iss', $resourceId, $endDt, $startDt);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

/**
 * Sweep-line peak concurrent reserved quantity for all ongoing or future active reservations.
 * Release events (-qty) are ordered BEFORE acquire events (+qty) at equal timestamps so
 * back-to-back bookings do not falsely add together.
 */
function res_calculate_peak_reserved(mysqli $conn, int $resourceId): array
{
    $sql = "SELECT requested_quantity, start_datetime, end_datetime
            FROM Event_Resource
            WHERE resource_id = ?
              AND status IN ('Pending', 'Approved')
              AND end_datetime > NOW()
            FOR UPDATE";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $resourceId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $events = [];
    foreach ($rows as $row) {
        $qty = (int) $row['requested_quantity'];
        $startTs = strtotime((string) $row['start_datetime']);
        $endTs = strtotime((string) $row['end_datetime']);
        if ($startTs === false || $endTs === false || $endTs <= $startTs) {
            continue;
        }
        $events[] = ['ts' => $startTs, 'order' => 1, 'delta' => $qty, 'label' => (string) $row['start_datetime']];
        $events[] = ['ts' => $endTs,   'order' => 0, 'delta' => -$qty, 'label' => (string) $row['end_datetime']];
    }

    usort($events, static function (array $a, array $b): int {
        if ($a['ts'] !== $b['ts']) {
            return $a['ts'] <=> $b['ts'];
        }
        return $a['order'] <=> $b['order'];
    });

    $running = 0;
    $peak = 0;
    $peakTime = null;

    foreach ($events as $ev) {
        $running += $ev['delta'];
        if ($running > $peak) {
            $peak = $running;
            $peakTime = $ev['label'];
        }
    }

    return ['peak' => $peak, 'peak_time' => $peakTime];
}

/**
 * Safely creates a Pending resource booking inside a locked transaction.
 */
function res_create_booking(
    mysqli $conn,
    array $user,
    int $eventId,
    int $resourceId,
    int $requestedQty,
    string $startRaw,
    string $endRaw,
    string $notes
): array {
    if ($eventId <= 0) {
        return ['ok' => false, 'error' => 'Please select a valid approved event.'];
    }
    if ($resourceId <= 0) {
        return ['ok' => false, 'error' => 'Please select a valid resource.'];
    }
    if ($requestedQty < 1) {
        return ['ok' => false, 'error' => 'Requested quantity must be a positive whole number (at least 1).'];
    }
    if (mb_strlen($notes) > 1000) {
        return ['ok' => false, 'error' => 'Request notes cannot exceed 1000 characters.'];
    }

    $range = res_validate_datetime_range($startRaw, $endRaw);
    if (!$range['ok']) {
        return $range;
    }
    $startDt = $range['start'];
    $endDt = $range['end'];

    $conn->begin_transaction();
    try {
        // 1. Verify event exists, belongs to club, and is OCA-approved
        $evStmt = $conn->prepare('SELECT event_id, club_id, title, event_date, start_time, end_time, status FROM Event WHERE event_id = ? LIMIT 1');
        $evStmt->bind_param('i', $eventId);
        $evStmt->execute();
        $event = $evStmt->get_result()->fetch_assoc();
        $evStmt->close();

        if (!$event) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Selected event was not found.'];
        }
        if ((int) $event['club_id'] !== $user['club_id']) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: you can only request resources for your own club\'s events.'];
        }
        if (!res_is_event_approved($event)) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Only OCA-approved events are eligible to book resources (current status: ' . $event['status'] . ').'];
        }

        // 2. Lock the Resource row so concurrent requests serialize cleanly
        $rStmt = $conn->prepare('SELECT resource_id, resource_name, total_quantity, is_active FROM Resource WHERE resource_id = ? FOR UPDATE');
        $rStmt->bind_param('i', $resourceId);
        $rStmt->execute();
        $resource = $rStmt->get_result()->fetch_assoc();
        $rStmt->close();

        if (!$resource) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Selected resource does not exist.'];
        }
        if ((int) $resource['is_active'] !== 1) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'This resource is currently inactive and cannot accept new bookings.'];
        }

        $totalQty = (int) $resource['total_quantity'];
        if ($requestedQty > $totalQty) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Requested quantity (' . $requestedQty . ') exceeds the total inventory (' . $totalQty . ') for ' . $resource['resource_name'] . '.'];
        }

        // 3. Recalculate overlapping reservations inside the lock
        $reservedQty = res_get_reserved_quantity($conn, $resourceId, $startDt, $endDt);
        $availableQty = max(0, $totalQty - $reservedQty);

        if ($requestedQty > $availableQty) {
            $conn->rollback();
            return [
                'ok'    => false,
                'error' => 'Insufficient availability for ' . $resource['resource_name'] . ' during that period. Total: ' . $totalQty . ', Reserved (Approved + Pending holds): ' . $reservedQty . ', Available: ' . $availableQty . ', Requested: ' . $requestedQty . '.',
            ];
        }

        // 4. Insert Pending booking (temporarily reserves inventory until OCA decides)
        $ins = $conn->prepare(
            "INSERT INTO Event_Resource
             (event_id, resource_id, requested_by, requested_quantity, start_datetime, end_datetime, notes, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')"
        );
        $ins->bind_param('iiiisss', $eventId, $resourceId, $user['user_id'], $requestedQty, $startDt, $endDt, $notes);
        $ins->execute();
        $bookingId = (int) $conn->insert_id;
        $ins->close();

        $conn->commit();
        return ['ok' => true, 'booking_id' => $bookingId];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F7 create booking error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not submit booking request due to a database error.'];
    }
}

/**
 * OCA approves a Pending booking inside a locked transaction after full re-validation.
 */
function res_approve_booking(mysqli $conn, array $ocaUser, int $bookingId, string $comments): array
{
    if ($bookingId <= 0) {
        return ['ok' => false, 'error' => 'Invalid booking ID.'];
    }
    if (mb_strlen($comments) > 1500) {
        return ['ok' => false, 'error' => 'Comments cannot exceed 1500 characters.'];
    }

    $conn->begin_transaction();
    try {
        // 1. Read resource_id first (non-locking) so we always acquire locks in the same
        //    consistent parent -> child order: Resource row FIRST, then Event_Resource rows.
        $lookup = $conn->prepare('SELECT resource_id FROM Event_Resource WHERE booking_id = ? LIMIT 1');
        $lookup->bind_param('i', $bookingId);
        $lookup->execute();
        $lookupRow = $lookup->get_result()->fetch_assoc();
        $lookup->close();

        if (!$lookupRow) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Booking request not found.'];
        }
        $resourceId = (int) $lookupRow['resource_id'];

        // 2. Lock Resource row FIRST (prevents deadlocks with create/update transactions)
        $rStmt = $conn->prepare('SELECT resource_id, resource_name, total_quantity, is_active FROM Resource WHERE resource_id = ? FOR UPDATE');
        $rStmt->bind_param('i', $resourceId);
        $rStmt->execute();
        $resource = $rStmt->get_result()->fetch_assoc();
        $rStmt->close();

        if (!$resource || (int) $resource['is_active'] !== 1) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Cannot approve because this resource is currently inactive or unavailable.'];
        }

        // 3. Now lock the booking row and verify its current state & linked event approval
        $bStmt = $conn->prepare(
            'SELECT er.booking_id, er.event_id, er.resource_id, er.requested_quantity,
                    er.start_datetime, er.end_datetime, er.status,
                    e.status AS event_status, e.title AS event_title
             FROM Event_Resource er
             INNER JOIN Event e ON e.event_id = er.event_id
             WHERE er.booking_id = ?
             FOR UPDATE'
        );
        $bStmt->bind_param('i', $bookingId);
        $bStmt->execute();
        $booking = $bStmt->get_result()->fetch_assoc();
        $bStmt->close();

        if (!$booking || (int) $booking['resource_id'] !== $resourceId) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Booking record changed concurrently. Please refresh and try again.'];
        }
        if ($booking['status'] !== 'Pending') {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Only Pending bookings can be approved (current status: ' . $booking['status'] . ').'];
        }
        if (!res_is_event_approved($booking)) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Cannot approve because the linked event "' . $booking['event_title'] . '" is no longer approved (status: ' . $booking['event_status'] . ').'];
        }

        // 4. Recalculate availability (with FOR UPDATE fresh read) EXCLUDING this booking
        $totalQty = (int) $resource['total_quantity'];
        $requestedQty = (int) $booking['requested_quantity'];
        $otherReserved = res_get_reserved_quantity(
            $conn,
            $resourceId,
            (string) $booking['start_datetime'],
            (string) $booking['end_datetime'],
            $bookingId
        );
        $available = max(0, $totalQty - $otherReserved);

        if ($requestedQty > $available) {
            $conn->rollback();
            return [
                'ok'    => false,
                'error' => 'Overbooking conflict: cannot approve ' . $requestedQty . ' unit(s) of ' . $resource['resource_name'] . '. Total inventory: ' . $totalQty . ', Other overlapping reservations: ' . $otherReserved . ', Available: ' . $available . '.',
            ];
        }

        $upd = $conn->prepare(
            "UPDATE Event_Resource
             SET status = 'Approved', oca_comments = ?, reviewed_by = ?, reviewed_at = NOW()
             WHERE booking_id = ? AND status = 'Pending'"
        );
        $upd->bind_param('sii', $comments, $ocaUser['user_id'], $bookingId);
        $upd->execute();
        $affected = $upd->affected_rows;
        $upd->close();

        if ($affected !== 1) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'This booking was already processed by another reviewer.'];
        }

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F7 approve booking error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not approve booking due to a database error.'];
    }
}

/**
 * OCA rejects a Pending booking inside a transaction, releasing its temporary hold.
 */
function res_reject_booking(mysqli $conn, array $ocaUser, int $bookingId, string $comments): array
{
    if ($bookingId <= 0) {
        return ['ok' => false, 'error' => 'Invalid booking ID.'];
    }
    if (mb_strlen($comments) > 1500) {
        return ['ok' => false, 'error' => 'Comments cannot exceed 1500 characters.'];
    }

    $conn->begin_transaction();
    try {
        $bStmt = $conn->prepare('SELECT status FROM Event_Resource WHERE booking_id = ? FOR UPDATE');
        $bStmt->bind_param('i', $bookingId);
        $bStmt->execute();
        $booking = $bStmt->get_result()->fetch_assoc();
        $bStmt->close();

        if (!$booking) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Booking request not found.'];
        }
        if ($booking['status'] !== 'Pending') {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Only Pending bookings can be rejected (current status: ' . $booking['status'] . ').'];
        }

        $upd = $conn->prepare(
            "UPDATE Event_Resource
             SET status = 'Rejected', oca_comments = ?, reviewed_by = ?, reviewed_at = NOW()
             WHERE booking_id = ? AND status = 'Pending'"
        );
        $upd->bind_param('sii', $comments, $ocaUser['user_id'], $bookingId);
        $upd->execute();
        $upd->close();

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F7 reject booking error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not reject booking due to a database error.'];
    }
}

/**
 * Cancels a Pending booking (or an Approved booking that has NOT started yet).
 * Clubs can only cancel their own club's bookings. OCA can also cancel unstarted bookings with a reason.
 */
function res_cancel_booking(mysqli $conn, array $user, int $bookingId, string $ocaReason = ''): array
{
    if ($bookingId <= 0) {
        return ['ok' => false, 'error' => 'Invalid booking ID.'];
    }

    $isOca = res_is_oca($user);
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            'SELECT er.booking_id, er.status, er.start_datetime, e.club_id
             FROM Event_Resource er
             INNER JOIN Event e ON e.event_id = er.event_id
             WHERE er.booking_id = ?
             FOR UPDATE'
        );
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$booking) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Booking request not found.'];
        }
        if (!$isOca && (int) $booking['club_id'] !== $user['club_id']) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: you cannot cancel another club\'s booking.'];
        }

        $status = (string) $booking['status'];
        if ($status === 'Rejected' || $status === 'Cancelled') {
            $conn->rollback();
            return ['ok' => false, 'error' => 'This booking is already ' . $status . ' and cannot be cancelled again.'];
        }

        $nowStr = date('Y-m-d H:i:s');
        if ($status === 'Approved' && (string) $booking['start_datetime'] <= $nowStr) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Approved bookings cannot be cancelled once the booking period has started or completed.'];
        }

        if ($isOca && $ocaReason !== '') {
            $upd = $conn->prepare(
                "UPDATE Event_Resource
                 SET status = 'Cancelled', oca_comments = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE booking_id = ?"
            );
            $upd->bind_param('sii', $ocaReason, $user['user_id'], $bookingId);
        } else {
            $upd = $conn->prepare("UPDATE Event_Resource SET status = 'Cancelled' WHERE booking_id = ?");
            $upd->bind_param('i', $bookingId);
        }
        $upd->execute();
        $upd->close();

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F7 cancel booking error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not cancel booking due to a database error.'];
    }
}

/**
 * Adds a new Resource to shared inventory (OCA only).
 */
function res_create_resource(mysqli $conn, string $name, string $category, string $description, int $totalQty, int $isActive): array
{
    if ($name === '' || mb_strlen($name) > 150) {
        return ['ok' => false, 'error' => 'Resource name is required (maximum 150 characters).'];
    }
    if ($category === '' || mb_strlen($category) > 100) {
        return ['ok' => false, 'error' => 'Resource category is required (maximum 100 characters).'];
    }
    if ($totalQty < 1) {
        return ['ok' => false, 'error' => 'Total inventory quantity must be at least 1.'];
    }
    $activeFlag = $isActive === 1 ? 1 : 0;

    $stmt = $conn->prepare(
        'INSERT INTO Resource (resource_name, category, description, total_quantity, is_active) VALUES (?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not prepare resource insert.'];
    }
    $stmt->bind_param('sssii', $name, $category, $description, $totalQty, $activeFlag);
    try {
        $ok = $stmt->execute();
        $errno = $stmt->errno;
        $newId = (int) $conn->insert_id;
        $stmt->close();

        if (!$ok) {
            if ($errno === 1062) {
                return ['ok' => false, 'error' => 'A resource with the name "' . $name . '" already exists.'];
            }
            return ['ok' => false, 'error' => 'Could not save the new resource.'];
        }
        return ['ok' => true, 'resource_id' => $newId];
    } catch (Throwable $e) {
        $stmt->close();
        if ((int) $e->getCode() === 1062) {
            return ['ok' => false, 'error' => 'A resource with the name "' . $name . '" already exists.'];
        }
        error_log('F7 create resource error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save the new resource.'];
    }
}

/**
 * Updates an existing Resource safely. When reducing total_quantity, locks the row
 * and checks peak concurrent active reservations using sweep-line overlap analysis.
 */
function res_update_resource(mysqli $conn, int $resourceId, string $name, string $category, string $description, int $newQty, int $isActive): array
{
    if ($resourceId <= 0) {
        return ['ok' => false, 'error' => 'Invalid resource ID.'];
    }
    if ($name === '' || mb_strlen($name) > 150) {
        return ['ok' => false, 'error' => 'Resource name is required (maximum 150 characters).'];
    }
    if ($category === '' || mb_strlen($category) > 100) {
        return ['ok' => false, 'error' => 'Resource category is required (maximum 100 characters).'];
    }
    if ($newQty < 1) {
        return ['ok' => false, 'error' => 'Total inventory quantity must be at least 1.'];
    }
    $activeFlag = $isActive === 1 ? 1 : 0;

    $conn->begin_transaction();
    try {
        $lock = $conn->prepare('SELECT total_quantity FROM Resource WHERE resource_id = ? FOR UPDATE');
        $lock->bind_param('i', $resourceId);
        $lock->execute();
        $current = $lock->get_result()->fetch_assoc();
        $lock->close();

        if (!$current) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Resource not found.'];
        }

        $oldQty = (int) $current['total_quantity'];
        if ($newQty < $oldQty) {
            $peakInfo = res_calculate_peak_reserved($conn, $resourceId);
            if ($newQty < $peakInfo['peak']) {
                $conn->rollback();
                return [
                    'ok'    => false,
                    'error' => 'Cannot reduce total quantity to ' . $newQty . '. Existing active reservations (Approved + Pending) peak at ' . $peakInfo['peak'] . ' unit(s) around ' . ($peakInfo['peak_time'] ?? 'an upcoming booking') . '. Resolve or cancel overlapping reservations first.',
                ];
            }
        }

        $upd = $conn->prepare(
            'UPDATE Resource
             SET resource_name = ?, category = ?, description = ?, total_quantity = ?, is_active = ?
             WHERE resource_id = ?'
        );
        $upd->bind_param('sssiii', $name, $category, $description, $newQty, $activeFlag, $resourceId);
        $upd->execute();
        $upd->close();

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        if ((int) $e->getCode() === 1062) {
            return ['ok' => false, 'error' => 'Another resource already uses the name "' . $name . '".'];
        }
        error_log('F7 update resource error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update resource due to a database error.'];
    }
}

/**
 * Toggles Resource active/inactive status without deleting historical bookings.
 */
function res_set_resource_active(mysqli $conn, int $resourceId, bool $active): array
{
    if ($resourceId <= 0) {
        return ['ok' => false, 'error' => 'Invalid resource ID.'];
    }
    $flag = $active ? 1 : 0;
    $stmt = $conn->prepare('UPDATE Resource SET is_active = ? WHERE resource_id = ?');
    $stmt->bind_param('ii', $flag, $resourceId);
    $ok = $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not update resource status.'];
    }
    if ($affected === 0) {
        // Check if resource exists (it may already have that exact status)
        $chk = $conn->prepare('SELECT resource_id FROM Resource WHERE resource_id = ? LIMIT 1');
        $chk->bind_param('i', $resourceId);
        $chk->execute();
        $exists = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$exists) {
            return ['ok' => false, 'error' => 'Resource not found.'];
        }
    }
    return ['ok' => true];
}
