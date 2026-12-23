<?php
declare(strict_types=1);

require_once __DIR__ . '/budget_guard.php';

if (file_exists(__DIR__ . '/db_connect.php')) {
    require_once __DIR__ . '/db_connect.php';
} elseif (file_exists(__DIR__ . '/../config/db.php')) {
    require_once __DIR__ . '/../config/db.php';
} elseif (file_exists(__DIR__ . '/../db.php')) {
    require_once __DIR__ . '/../db.php';
}

$db = $conn ?? $mysqli ?? null;
if (!($db instanceof mysqli)) {
    budget_json_response(500, ['ok' => false, 'error' => 'Database connection not available.']);
}

$user = budget_require_login();
budget_require_oca($user);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'queue';

    if ($action === 'detail') {
        $budgetId = isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0;
        if ($budgetId <= 0) {
            budget_json_response(400, ['ok' => false, 'error' => 'Invalid budget_id.']);
        }

        $sql = "SELECT br.*, e.title AS event_title, e.event_date, e.status AS event_status, e.club_id,
                       c.club_name
                FROM Budget_Request br
                INNER JOIN Event e ON e.event_id = br.event_id
                LEFT JOIN Club c ON c.club_id = e.club_id
                WHERE br.budget_id = ?
                LIMIT 1";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            budget_json_response(500, ['ok' => false, 'error' => 'Failed to prepare detail query.']);
        }
        $stmt->bind_param('i', $budgetId);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$request) {
            budget_json_response(404, ['ok' => false, 'error' => 'Budget request not found.']);
        }

        $expStmt = $db->prepare("SELECT expense_no, category, description, quantity, unit_cost, amount, receipt_file, expense_date FROM Expense WHERE budget_id = ? AND entry_type = 'PLANNED' ORDER BY expense_no ASC");
        $expStmt->bind_param('i', $budgetId);
        $expStmt->execute();
        $expenses = $expStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $expStmt->close();

        $histStmt = $db->prepare('SELECT history_id, actor_role, action_type, old_status, new_status, requested_amount_snapshot, allocated_amount_snapshot, comment, created_at FROM Budget_Request_History WHERE budget_id = ? ORDER BY created_at DESC, history_id DESC');
        $histStmt->bind_param('i', $budgetId);
        $histStmt->execute();
        $history = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $histStmt->close();

        budget_json_response(200, [
            'ok' => true,
            'request' => $request,
            'expenses' => $expenses,
            'history' => $history,
        ]);
    }

    $statusFilter = trim((string) ($_GET['status'] ?? ''));
    $allowedStatuses = ['Submitted', 'Under Review', 'Changes Requested', 'Approved', 'Partially Approved', 'Rejected'];

    if ($statusFilter === 'ALL') {
        $sql = "SELECT br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
                       br.status, br.decision_notes, br.submitted_at, br.reviewed_at, br.updated_at,
                       e.title AS event_title, e.event_date, c.club_name
                FROM Budget_Request br
                INNER JOIN Event e ON e.event_id = br.event_id
                LEFT JOIN Club c ON c.club_id = e.club_id
                WHERE br.status <> 'Draft'
                ORDER BY br.updated_at DESC, br.budget_id DESC";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            budget_json_response(500, ['ok' => false, 'error' => 'Failed to prepare queue query.']);
        }
    } elseif ($statusFilter !== '' && in_array($statusFilter, $allowedStatuses, true)) {
        $sql = "SELECT br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
                       br.status, br.decision_notes, br.submitted_at, br.reviewed_at, br.updated_at,
                       e.title AS event_title, e.event_date, c.club_name
                FROM Budget_Request br
                INNER JOIN Event e ON e.event_id = br.event_id
                LEFT JOIN Club c ON c.club_id = e.club_id
                WHERE br.status = ?
                ORDER BY br.submitted_at ASC, br.budget_id ASC";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            budget_json_response(500, ['ok' => false, 'error' => 'Failed to prepare queue query.']);
        }
        $stmt->bind_param('s', $statusFilter);
    } else {
        $sql = "SELECT br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
                       br.status, br.decision_notes, br.submitted_at, br.reviewed_at, br.updated_at,
                       e.title AS event_title, e.event_date, c.club_name
                FROM Budget_Request br
                INNER JOIN Event e ON e.event_id = br.event_id
                LEFT JOIN Club c ON c.club_id = e.club_id
                WHERE br.status IN ('Submitted', 'Under Review')
                ORDER BY br.submitted_at ASC, br.budget_id ASC";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            budget_json_response(500, ['ok' => false, 'error' => 'Failed to prepare queue query.']);
        }
    }

    $stmt->execute();
    $requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    budget_json_response(200, ['ok' => true, 'requests' => $requests]);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw ?: '', true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $csrfCandidate = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
    if (!budget_verify_csrf(is_string($csrfCandidate) ? $csrfCandidate : null)) {
        budget_json_response(403, ['ok' => false, 'error' => 'Invalid or missing CSRF token. Please refresh the page.']);
    }

    $budgetId = isset($input['budget_id']) ? (int) $input['budget_id'] : 0;
    $decision = strtoupper(trim((string) ($input['decision'] ?? '')));
    $comment = trim((string) ($input['comment'] ?? ''));
    $approvedAmountRaw = $input['approved_amount'] ?? null;

    if ($budgetId <= 0) {
        budget_json_response(400, ['ok' => false, 'error' => 'Valid budget_id is required.']);
    }

    $validDecisions = ['UNDER_REVIEW', 'APPROVE', 'PARTIAL_APPROVE', 'REQUEST_CHANGES', 'REJECT'];
    if (!in_array($decision, $validDecisions, true)) {
        budget_json_response(400, ['ok' => false, 'error' => 'Invalid OCA decision.']);
    }

    if (mb_strlen($comment) > 2000) {
        budget_json_response(400, ['ok' => false, 'error' => 'Comments cannot exceed 2000 characters.']);
    }

    if (in_array($decision, ['REQUEST_CHANGES', 'REJECT'], true) && $comment === '') {
        budget_json_response(400, ['ok' => false, 'error' => 'Please enter comments or reasons when requesting changes or rejecting.']);
    }

    $db->begin_transaction();
    try {
        $chk = $db->prepare('SELECT budget_id, requested_amount, allocated_amount, status FROM Budget_Request WHERE budget_id = ? FOR UPDATE');
        $chk->bind_param('i', $budgetId);
        $chk->execute();
        $current = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$current) {
            $db->rollback();
            budget_json_response(404, ['ok' => false, 'error' => 'Budget request not found.']);
        }

        $oldStatus = (string) $current['status'];
        if ($oldStatus === 'Draft') {
            $db->rollback();
            budget_json_response(409, ['ok' => false, 'error' => 'Draft requests cannot be reviewed before submission.']);
        }

        $requestedAmount = (float) $current['requested_amount'];
        $requestedSnapshot = number_format($requestedAmount, 2, '.', '');
        $allocatedFormatted = null;
        $newStatus = $oldStatus;
        $actionType = $decision;
        $setReviewedAt = false;

        if ($decision === 'UNDER_REVIEW') {
            $newStatus = 'Under Review';
            $allocatedFormatted = $current['allocated_amount'] !== null
                ? number_format((float) $current['allocated_amount'], 2, '.', '')
                : null;
        } elseif ($decision === 'APPROVE') {
            $newStatus = 'Approved';
            $allocatedFormatted = $requestedSnapshot;
            $setReviewedAt = true;
        } elseif ($decision === 'PARTIAL_APPROVE') {
            if (!is_numeric($approvedAmountRaw)) {
                $db->rollback();
                budget_json_response(400, ['ok' => false, 'error' => 'Approved amount is required for partial approval.']);
            }
            $approvedAmount = round((float) $approvedAmountRaw, 2);
            if ($approvedAmount <= 0 || $approvedAmount >= $requestedAmount) {
                $db->rollback();
                budget_json_response(400, ['ok' => false, 'error' => 'Partial approval must be greater than 0.00 and less than the requested amount.']);
            }
            $newStatus = 'Partially Approved';
            $allocatedFormatted = number_format($approvedAmount, 2, '.', '');
            $setReviewedAt = true;
        } elseif ($decision === 'REQUEST_CHANGES') {
            $newStatus = 'Changes Requested';
            $allocatedFormatted = null;
            $setReviewedAt = true;
        } elseif ($decision === 'REJECT') {
            $newStatus = 'Rejected';
            $allocatedFormatted = '0.00';
            $setReviewedAt = true;
        }

        if ($setReviewedAt) {
            $upd = $db->prepare('UPDATE Budget_Request SET reviewed_by = ?, allocated_amount = ?, decision_notes = ?, status = ?, reviewed_at = NOW() WHERE budget_id = ?');
            $upd->bind_param('isssi', $user['user_id'], $allocatedFormatted, $comment, $newStatus, $budgetId);
        } else {
            $upd = $db->prepare('UPDATE Budget_Request SET reviewed_by = ?, decision_notes = COALESCE(NULLIF(?, \'\'), decision_notes), status = ? WHERE budget_id = ?');
            $upd->bind_param('issi', $user['user_id'], $comment, $newStatus, $budgetId);
        }
        $upd->execute();
        $upd->close();

        $actorRole = 'OCA_STAFF';
        $historyComment = $comment !== '' ? $comment : ('Status updated to ' . $newStatus . '.');
        $hist = $db->prepare('INSERT INTO Budget_Request_History (budget_id, changed_by, actor_role, action_type, old_status, new_status, requested_amount_snapshot, allocated_amount_snapshot, comment) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $hist->bind_param(
            'iisssssss',
            $budgetId,
            $user['user_id'],
            $actorRole,
            $actionType,
            $oldStatus,
            $newStatus,
            $requestedSnapshot,
            $allocatedFormatted,
            $historyComment
        );
        $hist->execute();
        $hist->close();

        $db->commit();

        budget_json_response(200, [
            'ok' => true,
            'budget_id' => $budgetId,
            'old_status' => $oldStatus,
            'status' => $newStatus,
            'requested_amount' => $requestedSnapshot,
            'allocated_amount' => $allocatedFormatted,
        ]);
    } catch (Throwable $e) {
        $db->rollback();
        budget_json_response(500, ['ok' => false, 'error' => 'Could not record OCA decision.']);
    }
}

budget_json_response(405, ['ok' => false, 'error' => 'Method not allowed.']);