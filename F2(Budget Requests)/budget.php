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
if (!budget_is_club_member($user)) {
    budget_json_response(403, ['ok' => false, 'error' => 'Only club members can access club budget endpoints.']);
}
if ($user['club_id'] === null || $user['club_id'] <= 0) {
    budget_json_response(403, ['ok' => false, 'error' => 'No club is linked to your session.']);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'approved_events') {
        $sql = "SELECT e.event_id, e.club_id, e.title, e.event_date, e.status,
                       br.budget_id, br.status AS budget_status,
                       br.requested_amount, br.allocated_amount, br.decision_notes
                FROM Event e
                LEFT JOIN Budget_Request br ON br.event_id = e.event_id
                WHERE e.club_id = ? AND LOWER(TRIM(e.status)) = 'approved'
                ORDER BY e.event_date DESC, e.event_id DESC";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            budget_json_response(500, ['ok' => false, 'error' => 'Failed to prepare approved events query.']);
        }
        $stmt->bind_param('i', $user['club_id']);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();

        budget_json_response(200, ['ok' => true, 'events' => $rows]);
    }

    if ($action === 'detail') {
        $budgetId = isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0;
        if ($budgetId <= 0) {
            budget_json_response(400, ['ok' => false, 'error' => 'Invalid budget_id.']);
        }

        $sql = "SELECT br.*, e.title AS event_title, e.event_date, e.status AS event_status, e.club_id
                FROM Budget_Request br
                INNER JOIN Event e ON e.event_id = br.event_id
                WHERE br.budget_id = ? AND e.club_id = ?
                LIMIT 1";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            budget_json_response(500, ['ok' => false, 'error' => 'Failed to prepare detail query.']);
        }
        $stmt->bind_param('ii', $budgetId, $user['club_id']);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$request) {
            budget_json_response(404, ['ok' => false, 'error' => 'Budget request not found for your club.']);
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

    $sql = "SELECT br.budget_id, br.event_id, br.requested_amount, br.allocated_amount,
                   br.status, br.decision_notes, br.submitted_at, br.reviewed_at, br.updated_at,
                   e.title AS event_title, e.event_date
            FROM Budget_Request br
            INNER JOIN Event e ON e.event_id = br.event_id
            WHERE e.club_id = ?
            ORDER BY br.updated_at DESC, br.budget_id DESC";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        budget_json_response(500, ['ok' => false, 'error' => 'Failed to prepare list query.']);
    }
    $stmt->bind_param('i', $user['club_id']);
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

    $intent = strtoupper(trim((string) ($input['intent'] ?? 'DRAFT')));
    if (!in_array($intent, ['DRAFT', 'SUBMIT'], true)) {
        budget_json_response(400, ['ok' => false, 'error' => 'Invalid intent. Use DRAFT or SUBMIT.']);
    }

    $eventId = isset($input['event_id']) ? (int) $input['event_id'] : 0;
    $budgetId = isset($input['budget_id']) ? (int) $input['budget_id'] : 0;
    $justification = trim((string) ($input['justification'] ?? ''));
    $rawExpenses = $input['expenses'] ?? [];

    if ($eventId <= 0) {
        budget_json_response(400, ['ok' => false, 'error' => 'Valid event_id is required.']);
    }
    if ($justification === '' || mb_strlen($justification) > 2000) {
        budget_json_response(400, ['ok' => false, 'error' => 'Justification is required (max 2000 characters).']);
    }
    if (!is_array($rawExpenses) || count($rawExpenses) === 0) {
        budget_json_response(400, ['ok' => false, 'error' => 'At least one expense item is required.']);
    }

    $event = budget_assert_club_owns_event($db, $user, $eventId);
    budget_assert_event_approved($event);

    $cleanExpenses = [];
    $requestedTotal = 0.0;
    foreach ($rawExpenses as $idx => $item) {
        if (!is_array($item)) {
            budget_json_response(400, ['ok' => false, 'error' => 'Invalid expense item format.']);
        }
        $category = trim((string) ($item['category'] ?? 'General'));
        $description = trim((string) ($item['description'] ?? ''));
        $quantity = filter_var($item['quantity'] ?? 0, FILTER_VALIDATE_INT);
        $unitCostRaw = $item['unit_cost'] ?? null;

        if ($description === '' || mb_strlen($description) > 255) {
            budget_json_response(400, ['ok' => false, 'error' => 'Each expense needs a description.']);
        }
        if ($quantity === false || $quantity <= 0 || $quantity > 100000) {
            budget_json_response(400, ['ok' => false, 'error' => 'Expense quantity must be a positive whole number.']);
        }
        if (!is_numeric($unitCostRaw) || (float) $unitCostRaw < 0) {
            budget_json_response(400, ['ok' => false, 'error' => 'Expense unit cost must be 0 or greater.']);
        }

        $unitCost = round((float) $unitCostRaw, 2);
        $lineAmount = round($quantity * $unitCost, 2);
        $requestedTotal = round($requestedTotal + $lineAmount, 2);

        $expenseDate = trim((string) ($item['expense_date'] ?? ''));
        if ($expenseDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expenseDate)) {
            budget_json_response(400, ['ok' => false, 'error' => 'Expense date must be YYYY-MM-DD.']);
        }

        $cleanExpenses[] = [
            'expense_no' => $idx + 1,
            'category' => mb_substr($category !== '' ? $category : 'General', 0, 100),
            'description' => $description,
            'quantity' => $quantity,
            'unit_cost' => number_format($unitCost, 2, '.', ''),
            'amount' => number_format($lineAmount, 2, '.', ''),
            'expense_date' => $expenseDate !== '' ? $expenseDate : null,
        ];
    }

    if ($intent === 'SUBMIT' && $requestedTotal <= 0) {
        budget_json_response(400, ['ok' => false, 'error' => 'Submitted budget total must be greater than 0.00.']);
    }

    $requestedFormatted = number_format($requestedTotal, 2, '.', '');

    $db->begin_transaction();
    try {
        $existing = null;
        if ($budgetId > 0) {
            $chk = $db->prepare('SELECT budget_id, event_id, status, allocated_amount FROM Budget_Request WHERE budget_id = ? FOR UPDATE');
            $chk->bind_param('i', $budgetId);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();
        } else {
            $chk = $db->prepare('SELECT budget_id, event_id, status, allocated_amount FROM Budget_Request WHERE event_id = ? FOR UPDATE');
            $chk->bind_param('i', $eventId);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();
        }

        $oldStatus = null;
        $allocatedSnapshot = null;
        $actionType = 'CREATED';
        $newStatus = $intent === 'SUBMIT' ? 'Submitted' : 'Draft';

        if ($existing) {
            $budgetId = (int) $existing['budget_id'];
            if ((int) $existing['event_id'] !== $eventId) {
                $db->rollback();
                budget_json_response(400, ['ok' => false, 'error' => 'Budget request does not match the selected event.']);
            }
            $oldStatus = (string) $existing['status'];
            $allocatedSnapshot = $existing['allocated_amount'];

            $editableStatuses = ['Draft', 'Changes Requested'];
            if (!in_array($oldStatus, $editableStatuses, true)) {
                $db->rollback();
                budget_json_response(409, ['ok' => false, 'error' => 'This budget request cannot be edited in its current status.']);
            }

            $actionType = ($oldStatus === 'Changes Requested' && $intent === 'SUBMIT')
                ? 'RESUBMITTED'
                : ($intent === 'SUBMIT' ? 'SUBMITTED' : 'DRAFT_UPDATED');

            if ($intent === 'SUBMIT') {
                $upd = $db->prepare('UPDATE Budget_Request SET submitted_by = ?, requested_amount = ?, justification = ?, status = ?, submitted_at = COALESCE(submitted_at, NOW()) WHERE budget_id = ?');
                $upd->bind_param('isssi', $user['user_id'], $requestedFormatted, $justification, $newStatus, $budgetId);
            } else {
                $upd = $db->prepare('UPDATE Budget_Request SET submitted_by = ?, requested_amount = ?, justification = ?, status = ? WHERE budget_id = ?');
                $upd->bind_param('isssi', $user['user_id'], $requestedFormatted, $justification, $newStatus, $budgetId);
            }
            $upd->execute();
            $upd->close();

            $delExp = $db->prepare("DELETE FROM Expense WHERE budget_id = ? AND entry_type = 'PLANNED'");
            $delExp->bind_param('i', $budgetId);
            $delExp->execute();
            $delExp->close();
        } else {
            $submittedAtExpr = $intent === 'SUBMIT' ? 'NOW()' : 'NULL';
            $ins = $db->prepare("INSERT INTO Budget_Request (event_id, submitted_by, requested_amount, allocated_amount, justification, status, submitted_at) VALUES (?, ?, ?, NULL, ?, ?, {$submittedAtExpr})");
            $ins->bind_param('iisss', $eventId, $user['user_id'], $requestedFormatted, $justification, $newStatus);
            $ins->execute();
            $budgetId = (int) $db->insert_id;
            $ins->close();

            $actionType = $intent === 'SUBMIT' ? 'SUBMITTED' : 'CREATED';
        }

        $insExp = $db->prepare('INSERT INTO Expense (budget_id, expense_no, category, description, quantity, unit_cost, amount, expense_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($cleanExpenses as $exp) {
            $insExp->bind_param(
                'iississs',
                $budgetId,
                $exp['expense_no'],
                $exp['category'],
                $exp['description'],
                $exp['quantity'],
                $exp['unit_cost'],
                $exp['amount'],
                $exp['expense_date']
            );
            $insExp->execute();
        }
        $insExp->close();

        $actorRole = 'CLUB_MEMBER';
        $comment = $intent === 'SUBMIT' ? 'Budget request submitted by club.' : 'Budget request saved as draft.';
        $hist = $db->prepare('INSERT INTO Budget_Request_History (budget_id, changed_by, actor_role, action_type, old_status, new_status, requested_amount_snapshot, allocated_amount_snapshot, comment) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $hist->bind_param(
            'iisssssss',
            $budgetId,
            $user['user_id'],
            $actorRole,
            $actionType,
            $oldStatus,
            $newStatus,
            $requestedFormatted,
            $allocatedSnapshot,
            $comment
        );
        $hist->execute();
        $hist->close();

        $db->commit();

        budget_json_response(200, [
            'ok' => true,
            'budget_id' => $budgetId,
            'status' => $newStatus,
            'requested_amount' => $requestedFormatted,
        ]);
    } catch (Throwable $e) {
        $db->rollback();
        budget_json_response(500, ['ok' => false, 'error' => 'Could not save budget request.']);
    }
}

budget_json_response(405, ['ok' => false, 'error' => 'Method not allowed.']);