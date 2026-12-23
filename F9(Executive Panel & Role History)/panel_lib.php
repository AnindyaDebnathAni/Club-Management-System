<?php
declare(strict_types=1);

/**
 * Core backend logic for Feature 9: Executive Panel & Role History.
 *
 * Scope roles: President, General Secretary, Treasurer.
 * Term model: term_label (e.g. "Spring 2026") + term_start / term_end DATE columns.
 * - Current: is_active = 1 AND CURDATE() BETWEEN term_start AND term_end.
 * - Upcoming: is_active = 1 AND term_start > CURDATE().
 * - Past / Historical: term_end < CURDATE().
 * - Ended Early: is_active = 0 (preserved in history, never deleted).
 */

function pan_roles(): array
{
    return ['President', 'General Secretary', 'Treasurer'];
}

function pan_classify_status(array $row): string
{
    if ((int) ($row['is_active'] ?? 1) !== 1) {
        return 'Ended Early';
    }
    $today = date('Y-m-d');
    $start = (string) ($row['term_start'] ?? '');
    $end = (string) ($row['term_end'] ?? '');
    if ($start !== '' && $end !== '') {
        if ($today >= $start && $today <= $end) return 'Current';
        if ($start > $today) return 'Upcoming';
        return 'Past';
    }
    return 'Historical';
}

function pan_validate_date(string $raw): ?string
{
    $t = trim($raw);
    if ($t === '') return null;
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $t);
    $errs = DateTimeImmutable::getLastErrors();
    $hasErr = is_array($errs) && ($errs['warning_count'] > 0 || $errs['error_count'] > 0);
    if (!($dt instanceof DateTimeImmutable) || $hasErr || $dt->format('Y-m-d') !== $t) {
        return null;
    }
    return $dt->format('Y-m-d');
}

function pan_validate_appointment(array $raw): array
{
    $clubId = filter_var($raw['club_id'] ?? '', FILTER_VALIDATE_INT);
    $personId = filter_var($raw['person_id'] ?? '', FILTER_VALIDATE_INT);
    $roleTitle = trim((string) ($raw['role_title'] ?? ''));
    $termLabel = trim((string) ($raw['term_label'] ?? ''));
    $termStart = pan_validate_date((string) ($raw['term_start'] ?? ''));
    $termEnd = pan_validate_date((string) ($raw['term_end'] ?? ''));
    $notes = trim((string) ($raw['notes'] ?? ''));

    $errors = [];
    if ($clubId === false || $clubId <= 0) $errors[] = 'Please select a valid club.';
    if ($personId === false || $personId <= 0) $errors[] = 'Please select a valid club member.';
    if (!in_array($roleTitle, pan_roles(), true)) $errors[] = 'Role must be President, General Secretary, or Treasurer.';
    if ($termLabel === '' || mb_strlen($termLabel) > 60) $errors[] = 'Term label is required (e.g., Spring 2026; max 60 characters).';
    if ($termStart === null || $termEnd === null) {
        $errors[] = 'Valid term start date and term end date (YYYY-MM-DD) are required.';
    } elseif ($termEnd < $termStart) {
        $errors[] = 'Term end date cannot be earlier than term start date.';
    }
    if (mb_strlen($notes) > 500) $errors[] = 'Notes cannot exceed 500 characters.';

    return [
        'ok'     => empty($errors),
        'errors' => $errors,
        'data'   => [
            'club_id'    => (int) $clubId,
            'person_id'  => (int) $personId,
            'role_title' => $roleTitle,
            'term_label' => $termLabel,
            'term_start' => $termStart,
            'term_end'   => $termEnd,
            'notes'      => $notes !== '' ? $notes : null,
        ],
    ];
}

function pan_log_change(
    mysqli $conn,
    int $panelId,
    int $actorId,
    string $actionType,
    ?array $old,
    ?array $new,
    string $reason
): void {
    $oldPid = $old ? (int) $old['person_id'] : null;
    $newPid = $new ? (int) $new['person_id'] : null;
    $oldRole = $old['role_title'] ?? null;
    $newRole = $new['role_title'] ?? null;
    $oldTerm = $old['term_label'] ?? null;
    $newTerm = $new['term_label'] ?? null;
    $oldStart = $old['term_start'] ?? null;
    $newStart = $new['term_start'] ?? null;
    $oldEnd = $old['term_end'] ?? null;
    $newEnd = $new['term_end'] ?? null;
    $reasonVal = $reason !== '' ? mb_substr($reason, 0, 500) : null;

    $stmt = $conn->prepare(
        'INSERT INTO Panel_History_Log
         (panel_id, changed_by, action_type, old_person_id, new_person_id,
          old_role_title, new_role_title, old_term_label, new_term_label,
          old_term_start, new_term_start, old_term_end, new_term_end, reason)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) return;
    $stmt->bind_param(
        'iisiisssssssss',
        $panelId,
        $actorId,
        $actionType,
        $oldPid,
        $newPid,
        $oldRole,
        $newRole,
        $oldTerm,
        $newTerm,
        $oldStart,
        $newStart,
        $oldEnd,
        $newEnd,
        $reasonVal
    );
    $stmt->execute();
    $stmt->close();
}

/**
 * Checks overlapping appointments inside a locked Club transaction.
 * 1) Same club + same role cannot have two active overlapping holders.
 * 2) Same club + same member cannot hold multiple roles in overlapping terms (when configured false).
 */
function pan_check_conflicts(mysqli $conn, array $data, ?int $excludePanelId = null): ?string
{
    $sqlRole = "SELECT ph.panel_id, p.full_name, ph.term_label, ph.term_start, ph.term_end
                FROM Panel_History ph
                INNER JOIN Person p ON p.person_id = ph.person_id
                WHERE ph.club_id = ?
                  AND ph.role_title = ?
                  AND ph.is_active = 1
                  AND ph.term_start <= ?
                  AND ph.term_end >= ?";
    if ($excludePanelId !== null && $excludePanelId > 0) {
        $sqlRole .= ' AND ph.panel_id <> ?';
        $st = $conn->prepare($sqlRole . ' LIMIT 1 FOR UPDATE');
        $st->bind_param('isssi', $data['club_id'], $data['role_title'], $data['term_end'], $data['term_start'], $excludePanelId);
    } else {
        $st = $conn->prepare($sqlRole . ' LIMIT 1 FOR UPDATE');
        $st->bind_param('isss', $data['club_id'], $data['role_title'], $data['term_end'], $data['term_start']);
    }
    $st->execute();
    $roleConflict = $st->get_result()->fetch_assoc();
    $st->close();

    if ($roleConflict) {
        return 'Conflicting appointment: ' . $roleConflict['full_name'] . ' already holds ' . $data['role_title'] .
               ' during overlapping term "' . $roleConflict['term_label'] . '" (' .
               $roleConflict['term_start'] . ' to ' . $roleConflict['term_end'] . '). End the previous appointment first or choose non-overlapping dates.';
    }

    if (!PANEL_ALLOW_MULTI_ROLE_PER_TERM) {
        $sqlMem = "SELECT ph.panel_id, ph.role_title, ph.term_label, ph.term_start, ph.term_end
                   FROM Panel_History ph
                   WHERE ph.club_id = ?
                     AND ph.person_id = ?
                     AND ph.is_active = 1
                     AND ph.term_start <= ?
                     AND ph.term_end >= ?";
        if ($excludePanelId !== null && $excludePanelId > 0) {
            $sqlMem .= ' AND ph.panel_id <> ?';
            $sm = $conn->prepare($sqlMem . ' LIMIT 1 FOR UPDATE');
            $sm->bind_param('iissi', $data['club_id'], $data['person_id'], $data['term_end'], $data['term_start'], $excludePanelId);
        } else {
            $sm = $conn->prepare($sqlMem . ' LIMIT 1 FOR UPDATE');
            $sm->bind_param('iiss', $data['club_id'], $data['person_id'], $data['term_end'], $data['term_start']);
        }
        $sm->execute();
        $memConflict = $sm->get_result()->fetch_assoc();
        $sm->close();

        if ($memConflict) {
            return 'Multi-role conflict: this member already holds ' . $memConflict['role_title'] .
                   ' during overlapping term "' . $memConflict['term_label'] . '" (' .
                   $memConflict['term_start'] . ' to ' . $memConflict['term_end'] . '). Under current policy, one member may hold only one executive role per overlapping term.';
        }
    }

    return null;
}

function pan_create_appointment(mysqli $conn, array $ocaUser, array $data): array
{
    $conn->begin_transaction();
    try {
        // Lock Club row to serialize overlapping appointment checks per club
        $cl = $conn->prepare('SELECT club_id FROM Club WHERE club_id = ? FOR UPDATE');
        $cl->bind_param('i', $data['club_id']);
        $cl->execute();
        $club = $cl->get_result()->fetch_assoc();
        $cl->close();
        if (!$club) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Selected club does not exist.'];
        }

        // Verify member exists and belongs to the selected club
        $pe = $conn->prepare('SELECT person_id, club_id, role FROM Person WHERE person_id = ? LIMIT 1');
        $pe->bind_param('i', $data['person_id']);
        $pe->execute();
        $person = $pe->get_result()->fetch_assoc();
        $pe->close();
        if (!$person || (int) $person['club_id'] !== $data['club_id'] || strtoupper((string) $person['role']) !== 'CLUB_MEMBER') {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Selected person must be a CLUB_MEMBER belonging to the chosen club.'];
        }

        $conflict = pan_check_conflicts($conn, $data);
        if ($conflict !== null) {
            $conn->rollback();
            return ['ok' => false, 'error' => $conflict];
        }

        $ins = $conn->prepare(
            'INSERT INTO Panel_History
             (club_id, person_id, role_title, term_label, term_start, term_end, is_active, notes, recorded_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?)'
        );
        $ins->bind_param(
            'iisssssii',
            $data['club_id'],
            $data['person_id'],
            $data['role_title'],
            $data['term_label'],
            $data['term_start'],
            $data['term_end'],
            $data['notes'],
            $ocaUser['user_id'],
            $ocaUser['user_id']
        );
        $ins->execute();
        $panelId = (int) $conn->insert_id;
        $ins->close();

        pan_log_change($conn, $panelId, $ocaUser['user_id'], 'CREATED', null, $data, 'Initial appointment recorded.');

        $conn->commit();
        return ['ok' => true, 'panel_id' => $panelId];
    } catch (Throwable $e) {
        $conn->rollback();
        if ((int) $e->getCode() === 1062) {
            return ['ok' => false, 'error' => 'Duplicate appointment: this member is already recorded for that exact role, club, and term.'];
        }
        error_log('F9 create appointment error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not record appointment due to a database error.'];
    }
}

function pan_update_appointment(mysqli $conn, array $ocaUser, int $panelId, array $data, string $reason): array
{
    if ($panelId <= 0) return ['ok' => false, 'error' => 'Invalid appointment ID.'];
    $cleanReason = trim($reason);
    if ($cleanReason === '' || mb_strlen($cleanReason) > 500) {
        return ['ok' => false, 'error' => 'Please provide a brief correction reason (saved in the audit log).'];
    }

    $conn->begin_transaction();
    try {
        $cl = $conn->prepare('SELECT club_id FROM Club WHERE club_id = ? FOR UPDATE');
        $cl->bind_param('i', $data['club_id']);
        $cl->execute();
        $club = $cl->get_result()->fetch_assoc();
        $cl->close();
        if (!$club) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Selected club does not exist.'];
        }

        $oldStmt = $conn->prepare('SELECT * FROM Panel_History WHERE panel_id = ? FOR UPDATE');
        $oldStmt->bind_param('i', $panelId);
        $oldStmt->execute();
        $old = $oldStmt->get_result()->fetch_assoc();
        $oldStmt->close();
        if (!$old) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Appointment record not found.'];
        }

        $pe = $conn->prepare('SELECT person_id, club_id, role FROM Person WHERE person_id = ? LIMIT 1');
        $pe->bind_param('i', $data['person_id']);
        $pe->execute();
        $person = $pe->get_result()->fetch_assoc();
        $pe->close();
        if (!$person || (int) $person['club_id'] !== $data['club_id'] || strtoupper((string) $person['role']) !== 'CLUB_MEMBER') {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Selected person must be a CLUB_MEMBER belonging to the chosen club.'];
        }

        if ((int) $old['is_active'] === 1) {
            $conflict = pan_check_conflicts($conn, $data, $panelId);
            if ($conflict !== null) {
                $conn->rollback();
                return ['ok' => false, 'error' => $conflict];
            }
        }

        $upd = $conn->prepare(
            'UPDATE Panel_History
             SET club_id = ?, person_id = ?, role_title = ?, term_label = ?, term_start = ?, term_end = ?, notes = ?, updated_by = ?
             WHERE panel_id = ?'
        );
        $upd->bind_param(
            'iisssssii',
            $data['club_id'],
            $data['person_id'],
            $data['role_title'],
            $data['term_label'],
            $data['term_start'],
            $data['term_end'],
            $data['notes'],
            $ocaUser['user_id'],
            $panelId
        );
        $upd->execute();
        $upd->close();

        pan_log_change($conn, $panelId, $ocaUser['user_id'], 'UPDATED', $old, $data, $cleanReason);

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        if ((int) $e->getCode() === 1062) {
            return ['ok' => false, 'error' => 'Duplicate appointment: another record already matches that member, role, club, and term.'];
        }
        error_log('F9 update appointment error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update appointment due to a database error.'];
    }
}

function pan_end_appointment(mysqli $conn, array $ocaUser, int $panelId, string $reason): array
{
    if ($panelId <= 0) return ['ok' => false, 'error' => 'Invalid appointment ID.'];
    $cleanReason = trim($reason);
    if ($cleanReason === '' || mb_strlen($cleanReason) > 500) {
        return ['ok' => false, 'error' => 'Please enter a reason for ending this appointment early.'];
    }

    $conn->begin_transaction();
    try {
        $st = $conn->prepare('SELECT * FROM Panel_History WHERE panel_id = ? FOR UPDATE');
        $st->bind_param('i', $panelId);
        $st->execute();
        $old = $st->get_result()->fetch_assoc();
        $st->close();

        if (!$old) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Appointment record not found.'];
        }
        if ((int) $old['is_active'] === 0) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'This appointment has already been ended.'];
        }

        $upd = $conn->prepare('UPDATE Panel_History SET is_active = 0, updated_by = ? WHERE panel_id = ?');
        $upd->bind_param('ii', $ocaUser['user_id'], $panelId);
        $upd->execute();
        $upd->close();

        pan_log_change($conn, $panelId, $ocaUser['user_id'], 'ENDED', $old, $old, $cleanReason);

        $conn->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F9 end appointment error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not end appointment due to a database error.'];
    }
}

function pan_get_club_terms(mysqli $conn, int $clubId): array
{
    $stmt = $conn->prepare(
        'SELECT term_label, MAX(term_start) AS latest_start
         FROM Panel_History
         WHERE club_id = ?
         GROUP BY term_label
         ORDER BY latest_start DESC, term_label DESC'
    );
    $stmt->bind_param('i', $clubId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return array_column($rows, 'term_label');
}

/**
 * Returns the 3 executive positions mapped to their matching appointment (or null if vacant).
 * Mode: 'CURRENT' (active & CURDATE() BETWEEN term_start AND term_end) or a specific term_label.
 */
function pan_get_panel_slots(mysqli $conn, int $clubId, string $mode = 'CURRENT'): array
{
    $slots = [
        'President'         => null,
        'General Secretary' => null,
        'Treasurer'         => null,
    ];

    if ($mode === 'CURRENT') {
        $sql = "SELECT ph.*, p.full_name, p.username, p.email, p.club_id AS member_current_club_id,
                       c.club_name
                FROM Panel_History ph
                INNER JOIN Person p ON p.person_id = ph.person_id
                INNER JOIN Club c ON c.club_id = ph.club_id
                WHERE ph.club_id = ?
                  AND ph.is_active = 1
                  AND CURDATE() BETWEEN ph.term_start AND ph.term_end
                ORDER BY ph.term_start DESC, ph.panel_id DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $clubId);
    } else {
        $sql = "SELECT ph.*, p.full_name, p.username, p.email, p.club_id AS member_current_club_id,
                       c.club_name
                FROM Panel_History ph
                INNER JOIN Person p ON p.person_id = ph.person_id
                INNER JOIN Club c ON c.club_id = ph.club_id
                WHERE ph.club_id = ?
                  AND ph.term_label = ?
                ORDER BY ph.is_active DESC, ph.term_start DESC, ph.panel_id DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('is', $clubId, $mode);
    }

    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $row) {
        $role = (string) $row['role_title'];
        if (array_key_exists($role, $slots) && $slots[$role] === null) {
            $row['period_status'] = pan_classify_status($row);
            $slots[$role] = $row;
        }
    }

    return $slots;
}
