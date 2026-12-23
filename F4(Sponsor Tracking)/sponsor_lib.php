<?php
declare(strict_types=1);

/**
 * Core backend logic for Feature 4: Sponsor Tracking.
 *
 * Rules:
 * - Many-to-many relationship between Sponsor and Event via Event_Sponsor.
 * - Club members manage ONLY their own club's sponsors and own club's events.
 * - OCA staff have read-only visibility across all clubs.
 * - Sponsorship coverage supports non-cash and cash descriptions (no payment processing).
 * - Multi-step saves (sponsor + event links) run inside InnoDB transactions.
 */

function sp_validate_sponsor_input(array $raw): array
{
    $name = trim((string) ($raw['sponsor_name'] ?? ''));
    $contactPerson = trim((string) ($raw['contact_person'] ?? ''));
    $contactEmail = trim((string) ($raw['contact_email'] ?? ''));
    $contactPhone = trim((string) ($raw['contact_phone'] ?? ''));
    $websiteUrl = trim((string) ($raw['website_url'] ?? ''));
    $coverage = trim((string) ($raw['sponsorship_coverage'] ?? ''));
    $notes = trim((string) ($raw['notes'] ?? ''));

    $errors = [];

    if ($name === '' || mb_strlen($name) > 150) {
        $errors[] = 'Sponsor or organisation name is required (maximum 150 characters).';
    }
    if (mb_strlen($contactPerson) > 150) {
        $errors[] = 'Contact person name cannot exceed 150 characters.';
    }
    if ($contactEmail !== '') {
        if (mb_strlen($contactEmail) > 150 || !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address (or leave it blank).';
        }
    }
    if ($contactPhone !== '') {
        if (mb_strlen($contactPhone) > 50 || !preg_match('/^[0-9+\-().\s]{5,50}$/', $contactPhone)) {
            $errors[] = 'Please enter a valid phone number using digits and standard symbols (or leave it blank).';
        }
    }
    if ($websiteUrl !== '') {
        if (mb_strlen($websiteUrl) > 255 || sp_safe_url($websiteUrl) === null) {
            $errors[] = 'Website must be a valid URL starting with http:// or https:// (or leave it blank).';
        }
    }
    if ($coverage === '' || mb_strlen($coverage) > 3000) {
        $errors[] = 'Sponsorship coverage description is required (maximum 3000 characters).';
    }
    if (mb_strlen($notes) > 3000) {
        $errors[] = 'Notes cannot exceed 3000 characters.';
    }

    return [
        'ok'     => empty($errors),
        'errors' => $errors,
        'data'   => [
            'sponsor_name'         => $name,
            'contact_person'       => $contactPerson !== '' ? $contactPerson : null,
            'contact_email'        => $contactEmail !== '' ? $contactEmail : null,
            'contact_phone'        => $contactPhone !== '' ? $contactPhone : null,
            'website_url'          => $websiteUrl !== '' ? $websiteUrl : null,
            'sponsorship_coverage' => $coverage,
            'notes'                => $notes !== '' ? $notes : null,
        ],
    ];
}

/**
 * Deduplicates and validates an array of submitted event IDs, confirming EVERY event
 * exists in the database and belongs strictly to $clubId.
 */
function sp_verify_club_events(mysqli $conn, int $clubId, array $rawEventIds): array
{
    $ids = [];
    foreach ($rawEventIds as $item) {
        $validated = filter_var($item, FILTER_VALIDATE_INT);
        if ($validated === false || $validated <= 0) {
            return ['ok' => false, 'error' => 'Invalid event selection detected.'];
        }
        $ids[(int) $validated] = (int) $validated;
    }
    $cleanIds = array_values($ids);
    if (empty($cleanIds)) {
        return ['ok' => true, 'event_ids' => []];
    }

    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
    $types = str_repeat('i', count($cleanIds));
    $sql = "SELECT event_id, club_id FROM Event WHERE event_id IN ({$placeholders})";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$cleanIds);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (count($rows) !== count($cleanIds)) {
        return ['ok' => false, 'error' => 'One or more selected events do not exist.'];
    }
    foreach ($rows as $row) {
        if ((int) $row['club_id'] !== $clubId) {
            return ['ok' => false, 'error' => 'Security check failed: you cannot link a sponsor to an event belonging to another club.'];
        }
    }

    return ['ok' => true, 'event_ids' => $cleanIds];
}

function sp_create_sponsor(mysqli $conn, array $user, array $cleanData, array $rawEventIds): array
{
    $clubId = (int) $user['club_id'];
    $evCheck = sp_verify_club_events($conn, $clubId, $rawEventIds);
    if (!$evCheck['ok']) {
        return $evCheck;
    }
    $eventIds = $evCheck['event_ids'];

    $conn->begin_transaction();
    try {
        $ins = $conn->prepare(
            'INSERT INTO Sponsor
             (club_id, sponsor_name, contact_person, contact_email, contact_phone, website_url,
              sponsorship_coverage, notes, created_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->bind_param(
            'isssssssii',
            $clubId,
            $cleanData['sponsor_name'],
            $cleanData['contact_person'],
            $cleanData['contact_email'],
            $cleanData['contact_phone'],
            $cleanData['website_url'],
            $cleanData['sponsorship_coverage'],
            $cleanData['notes'],
            $user['user_id'],
            $user['user_id']
        );
        $ins->execute();
        $sponsorId = (int) $conn->insert_id;
        $ins->close();

        if (!empty($eventIds)) {
            $lnk = $conn->prepare('INSERT IGNORE INTO Event_Sponsor (event_id, sponsor_id, linked_by) VALUES (?, ?, ?)');
            foreach ($eventIds as $evId) {
                $lnk->bind_param('iii', $evId, $sponsorId, $user['user_id']);
                $lnk->execute();
            }
            $lnk->close();
        }

        $conn->commit();
        return ['ok' => true, 'sponsor_id' => $sponsorId];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F4 create sponsor failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save sponsor record due to a database error.'];
    }
}

/**
 * Updates a club-owned sponsor record inside a transaction.
 * Only replaces Event_Sponsor links when $syncEventLinks is true, preventing accidental link loss.
 */
function sp_update_sponsor(mysqli $conn, array $user, int $sponsorId, array $cleanData, bool $syncEventLinks, array $rawEventIds = []): array
{
    $clubId = (int) $user['club_id'];
    if ($sponsorId <= 0) {
        return ['ok' => false, 'error' => 'Invalid sponsor ID.'];
    }

    $eventIds = [];
    if ($syncEventLinks) {
        $evCheck = sp_verify_club_events($conn, $clubId, $rawEventIds);
        if (!$evCheck['ok']) {
            return $evCheck;
        }
        $eventIds = $evCheck['event_ids'];
    }

    $conn->begin_transaction();
    try {
        $lock = $conn->prepare('SELECT sponsor_id, club_id FROM Sponsor WHERE sponsor_id = ? FOR UPDATE');
        $lock->bind_param('i', $sponsorId);
        $lock->execute();
        $existing = $lock->get_result()->fetch_assoc();
        $lock->close();

        if (!$existing) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Sponsor record not found.'];
        }
        if ((int) $existing['club_id'] !== $clubId) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: you can only edit sponsors belonging to your own club.'];
        }

        $upd = $conn->prepare(
            'UPDATE Sponsor
             SET sponsor_name = ?, contact_person = ?, contact_email = ?, contact_phone = ?,
                 website_url = ?, sponsorship_coverage = ?, notes = ?, updated_by = ?
             WHERE sponsor_id = ? AND club_id = ?'
        );
        $upd->bind_param(
            'sssssssiii',
            $cleanData['sponsor_name'],
            $cleanData['contact_person'],
            $cleanData['contact_email'],
            $cleanData['contact_phone'],
            $cleanData['website_url'],
            $cleanData['sponsorship_coverage'],
            $cleanData['notes'],
            $user['user_id'],
            $sponsorId,
            $clubId
        );
        $upd->execute();
        $upd->close();

        if ($syncEventLinks) {
            $del = $conn->prepare('DELETE FROM Event_Sponsor WHERE sponsor_id = ?');
            $del->bind_param('i', $sponsorId);
            $del->execute();
            $del->close();

            if (!empty($eventIds)) {
                $lnk = $conn->prepare('INSERT IGNORE INTO Event_Sponsor (event_id, sponsor_id, linked_by) VALUES (?, ?, ?)');
                foreach ($eventIds as $evId) {
                    $lnk->bind_param('iii', $evId, $sponsorId, $user['user_id']);
                    $lnk->execute();
                }
                $lnk->close();
            }
        }

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F4 update sponsor failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update sponsor record due to a database error.'];
    }
}

function sp_add_event_link(mysqli $conn, array $user, int $sponsorId, int $eventId): array
{
    $clubId = (int) $user['club_id'];
    if ($sponsorId <= 0 || $eventId <= 0) {
        return ['ok' => false, 'error' => 'Invalid sponsor or event ID.'];
    }

    $conn->begin_transaction();
    try {
        $sStmt = $conn->prepare('SELECT club_id FROM Sponsor WHERE sponsor_id = ? FOR UPDATE');
        $sStmt->bind_param('i', $sponsorId);
        $sStmt->execute();
        $sponsor = $sStmt->get_result()->fetch_assoc();
        $sStmt->close();

        if (!$sponsor || (int) $sponsor['club_id'] !== $clubId) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: sponsor not found for your club.'];
        }

        $eStmt = $conn->prepare('SELECT club_id FROM Event WHERE event_id = ? LIMIT 1');
        $eStmt->bind_param('i', $eventId);
        $eStmt->execute();
        $event = $eStmt->get_result()->fetch_assoc();
        $eStmt->close();

        if (!$event || (int) $event['club_id'] !== $clubId) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: you can only link events belonging to your own club.'];
        }

        $chk = $conn->prepare('SELECT 1 FROM Event_Sponsor WHERE event_id = ? AND sponsor_id = ? LIMIT 1');
        $chk->bind_param('ii', $eventId, $sponsorId);
        $chk->execute();
        $already = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($already) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'This event is already linked to the sponsor.'];
        }

        $ins = $conn->prepare('INSERT INTO Event_Sponsor (event_id, sponsor_id, linked_by) VALUES (?, ?, ?)');
        $ins->bind_param('iii', $eventId, $sponsorId, $user['user_id']);
        $ins->execute();
        $ins->close();

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F4 add link failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not link event due to a database error.'];
    }
}

function sp_remove_event_link(mysqli $conn, array $user, int $sponsorId, int $eventId): array
{
    $clubId = (int) $user['club_id'];
    if ($sponsorId <= 0 || $eventId <= 0) {
        return ['ok' => false, 'error' => 'Invalid sponsor or event ID.'];
    }

    $conn->begin_transaction();
    try {
        $sStmt = $conn->prepare('SELECT club_id FROM Sponsor WHERE sponsor_id = ? FOR UPDATE');
        $sStmt->bind_param('i', $sponsorId);
        $sStmt->execute();
        $sponsor = $sStmt->get_result()->fetch_assoc();
        $sStmt->close();

        if (!$sponsor || (int) $sponsor['club_id'] !== $clubId) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: sponsor not found for your club.'];
        }

        $del = $conn->prepare('DELETE FROM Event_Sponsor WHERE event_id = ? AND sponsor_id = ?');
        $del->bind_param('ii', $eventId, $sponsorId);
        $del->execute();
        $affected = $del->affected_rows;
        $del->close();

        $conn->commit();
        if ($affected === 0) {
            return ['ok' => false, 'error' => 'Event link was not found.'];
        }
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F4 remove link failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not remove event link due to a database error.'];
    }
}

function sp_delete_sponsor(mysqli $conn, array $user, int $sponsorId): array
{
    $clubId = (int) $user['club_id'];
    if ($sponsorId <= 0) {
        return ['ok' => false, 'error' => 'Invalid sponsor ID.'];
    }

    $conn->begin_transaction();
    try {
        $chk = $conn->prepare('SELECT club_id FROM Sponsor WHERE sponsor_id = ? FOR UPDATE');
        $chk->bind_param('i', $sponsorId);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$row) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Sponsor record not found.'];
        }
        if ((int) $row['club_id'] !== $clubId) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Access denied: you can only delete sponsors belonging to your own club.'];
        }

        // ON DELETE CASCADE on Event_Sponsor removes link rows only; Event records remain untouched.
        $del = $conn->prepare('DELETE FROM Sponsor WHERE sponsor_id = ? AND club_id = ?');
        $del->bind_param('ii', $sponsorId, $clubId);
        $del->execute();
        $del->close();

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F4 delete sponsor failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not delete sponsor due to a database error.'];
    }
}
