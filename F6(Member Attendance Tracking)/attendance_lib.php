<?php
declare(strict_types=1);

/**
 * Core backend logic for Feature 6: Member Attendance Tracking.
 *
 * Reuses existing portal tables:
 * - Club (club_id)
 * - Person (person_id, role = 'CLUB_MEMBER', club_id)  <-- acts as Member table
 * - Event (event_id, club_id, event_date, end_time, status)
 * Adds one table:
 * - Attendance (PRIMARY KEY (event_id, person_id))
 */

/**
 * Attendance can ONLY be recorded for Approved events that have already taken place.
 */
function att_check_event_eligibility(array $event): array
{
    $status = strtolower(trim((string) ($event['status'] ?? '')));
    if ($status !== 'approved') {
        return [
            'eligible' => false,
            'reason'   => 'Attendance is only allowed for Approved events (current status: ' . ($event['status'] ?? 'Unknown') . ').',
        ];
    }

    $eventDate = (string) ($event['event_date'] ?? '');
    if ($eventDate === '') {
        return ['eligible' => false, 'reason' => 'Event date is missing.'];
    }

    $today = date('Y-m-d');
    if ($eventDate > $today) {
        return [
            'eligible' => false,
            'reason'   => 'This event is scheduled for the future (' . $eventDate . ') and has not taken place yet.',
        ];
    }

    if ($eventDate === $today && !empty($event['end_time'])) {
        if (date('H:i:s') < (string) $event['end_time']) {
            return [
                'eligible' => false,
                'reason'   => 'This event is taking place today and has not finished yet.',
            ];
        }
    }

    return ['eligible' => true, 'reason' => ''];
}

function att_get_club_members(mysqli $conn, int $clubId): array
{
    $stmt = $conn->prepare(
        "SELECT person_id, full_name, username, email
         FROM Person
         WHERE club_id = ? AND role = 'CLUB_MEMBER'
         ORDER BY full_name ASC, person_id ASC"
    );
    $stmt->bind_param('i', $clubId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * Returns array of person_ids currently marked present for $eventId.
 */
function att_get_event_attendee_ids(mysqli $conn, int $eventId): array
{
    $stmt = $conn->prepare('SELECT person_id FROM Attendance WHERE event_id = ?');
    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $res = $stmt->get_result();
    $ids = [];
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) $row['person_id'];
    }
    $stmt->close();
    return $ids;
}

function att_get_event_attendees_detailed(mysqli $conn, int $eventId): array
{
    $stmt = $conn->prepare(
        'SELECT p.person_id, p.full_name, p.email, a.marked_at, mk.full_name AS marked_by_name
         FROM Attendance a
         INNER JOIN Person p ON p.person_id = a.person_id
         LEFT JOIN Person mk ON mk.person_id = a.marked_by
         WHERE a.event_id = ?
         ORDER BY p.full_name ASC, p.person_id ASC'
    );
    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * Saves/replaces attendance for one eligible own-club event inside an InnoDB transaction.
 * Verifies EVERY submitted person_id belongs to the same club and has role = 'CLUB_MEMBER'.
 */
function att_save_event_attendance(mysqli $conn, array $user, int $eventId, array $rawPersonIds): array
{
    $clubId = (int) $user['club_id'];
    if ($eventId <= 0) {
        return ['ok' => false, 'error' => 'Invalid event ID.'];
    }

    // Deduplicate & validate submitted member IDs
    $cleanIds = [];
    foreach ($rawPersonIds as $raw) {
        $id = filter_var($raw, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            return ['ok' => false, 'error' => 'Invalid member selection detected.'];
        }
        $cleanIds[(int) $id] = (int) $id;
    }
    $memberIds = array_values($cleanIds);

    $conn->begin_transaction();
    try {
        // 1. Lock & verify event belongs to club and is eligible (Approved & past)
        $evStmt = $conn->prepare('SELECT event_id, club_id, title, event_date, end_time, status FROM Event WHERE event_id = ? FOR UPDATE');
        $evStmt->bind_param('i', $eventId);
        $evStmt->execute();
        $event = $evStmt->get_result()->fetch_assoc();
        $evStmt->close();

        if (!$event) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Event not found.'];
        }
        if ((int) $event['club_id'] !== $clubId) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: you can only record attendance for your own club\'s events.'];
        }

        $elig = att_check_event_eligibility($event);
        if (!$elig['eligible']) {
            $conn->rollback();
            return ['ok' => false, 'error' => $elig['reason']];
        }

        // 2. Verify EVERY submitted person_id belongs to this club & is a CLUB_MEMBER
        if (!empty($memberIds)) {
            $placeholders = implode(',', array_fill(0, count($memberIds), '?'));
            $types = str_repeat('i', count($memberIds));
            $sql = "SELECT person_id, club_id, role FROM Person WHERE person_id IN ({$placeholders})";
            $chk = $conn->prepare($sql);
            $chk->bind_param($types, ...$memberIds);
            $chk->execute();
            $found = $chk->get_result()->fetch_all(MYSQLI_ASSOC);
            $chk->close();

            if (count($found) !== count($memberIds)) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'One or more selected member records do not exist.'];
            }
            foreach ($found as $p) {
                if ((int) $p['club_id'] !== $clubId || strtoupper((string) $p['role']) !== 'CLUB_MEMBER') {
                    $conn->rollback();
                    return ['ok' => false, 'error' => 'Security check failed: you cannot mark members from another club as present for this event.'];
                }
            }
        }

        // 3. Replace attendance atomically (composite PK prevents duplicates)
        $del = $conn->prepare('DELETE FROM Attendance WHERE event_id = ?');
        $del->bind_param('i', $eventId);
        $del->execute();
        $del->close();

        if (!empty($memberIds)) {
            $ins = $conn->prepare('INSERT IGNORE INTO Attendance (event_id, person_id, marked_by) VALUES (?, ?, ?)');
            foreach ($memberIds as $pid) {
                $ins->bind_param('iii', $eventId, $pid, $user['user_id']);
                $ins->execute();
            }
            $ins->close();
        }

        $conn->commit();
        return ['ok' => true, 'saved_count' => count($memberIds)];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F6 save attendance error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save attendance due to a database error.'];
    }
}

/**
 * Calculates each club member's attendance count live via SQL COUNT(a.event_id) + GROUP BY.
 * Uses LEFT JOIN so zero-attendance members appear with count = 0.
 * Stable tie-breaker: attendance_count DESC, full_name ASC, person_id ASC.
 */
function att_get_member_counts(mysqli $conn, int $clubId): array
{
    $sql = "SELECT p.person_id,
                   p.full_name,
                   p.email,
                   COUNT(a.event_id) AS attendance_count
            FROM Person p
            LEFT JOIN Attendance a
              ON a.person_id = p.person_id
             AND a.event_id IN (
                   SELECT e.event_id
                   FROM Event e
                   WHERE e.club_id = ? AND LOWER(TRIM(e.status)) = 'approved'
                 )
            WHERE p.club_id = ?
              AND p.role = 'CLUB_MEMBER'
            GROUP BY p.person_id, p.full_name, p.email
            ORDER BY attendance_count DESC, p.full_name ASC, p.person_id ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $clubId, $clubId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Add fair competition rank (ties share the same rank, e.g. 1, 1, 3)
    $prevCount = null;
    $rank = 0;
    foreach ($rows as $idx => &$row) {
        $cnt = (int) $row['attendance_count'];
        $row['attendance_count'] = $cnt;
        if ($prevCount === null || $cnt !== $prevCount) {
            $rank = $idx + 1;
            $prevCount = $cnt;
        }
        $row['rank'] = $rank;
    }
    unset($row);

    return $rows;
}

/**
 * Returns only members with attendance_count > 0 for the "Most Active Members" list.
 */
function att_get_most_active_members(array $allMemberCounts): array
{
    return array_values(array_filter($allMemberCounts, static fn (array $m): bool => $m['attendance_count'] > 0));
}
