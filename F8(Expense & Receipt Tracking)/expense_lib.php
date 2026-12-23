<?php
declare(strict_types=1);

/**
 * Core financial logic for Feature 8: Expense & Receipt Tracking.
 *
 * Key rules:
 * - Integrates with F2's Budget_Request & Expense tables.
 * - F2 stores planned/estimated budget items with entry_type = 'PLANNED'.
 * - Feature 8 stores real expenses with entry_type = 'ACTUAL' and soft-deletes via is_voided = 1.
 * - Always uses Budget_Request.allocated_amount (OCA-approved / partially approved amount),
 *   NEVER requested_amount.
 * - Total spending is always calculated live via SQL COALESCE(SUM(amount), 0).
 */

function exp_is_budget_eligible(array $budget): bool
{
    $status = strtolower(trim((string) ($budget['status'] ?? $budget['budget_status'] ?? '')));
    if (!in_array($status, ['approved', 'partially approved'], true)) {
        return false;
    }
    if ($budget['allocated_amount'] === null) {
        return false;
    }
    return (float) $budget['allocated_amount'] > 0;
}

/**
 * Validates positive decimal currency amount up to 2 decimal places.
 */
function exp_validate_amount(string $raw): array
{
    $trimmed = trim(str_replace(',', '', $raw));
    if ($trimmed === '' || !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $trimmed)) {
        return ['ok' => false, 'error' => 'Enter a valid positive amount (e.g., 1500 or 1500.50).'];
    }
    $val = round((float) $trimmed, 2);
    if ($val <= 0) {
        return ['ok' => false, 'error' => 'Expense amount must be greater than zero.'];
    }
    return ['ok' => true, 'formatted' => number_format($val, 2, '.', ''), 'float' => $val];
}

function exp_validate_date(string $raw): array
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return ['ok' => false, 'error' => 'Expense date is required.'];
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $trimmed);
    $errs = DateTimeImmutable::getLastErrors();
    $hasErr = is_array($errs) && ($errs['warning_count'] > 0 || $errs['error_count'] > 0);
    if (!($dt instanceof DateTimeImmutable) || $hasErr || $dt->format('Y-m-d') !== $trimmed) {
        return ['ok' => false, 'error' => 'Please enter a valid expense date (YYYY-MM-DD).'];
    }
    return ['ok' => true, 'date' => $dt->format('Y-m-d')];
}

/**
 * Pure helper computing remaining, overspent, usage %, and financial status.
 * Safe against zero/missing allocated amount (never divides by zero).
 */
function exp_compute_financials(float $approvedAmount, float $totalSpent, int $expenseCount): array
{
    $approved = round(max(0.0, $approvedAmount), 2);
    $spent = round(max(0.0, $totalSpent), 2);
    $remaining = round($approved - $spent, 2);
    $overspent = ($spent > $approved) ? round($spent - $approved, 2) : 0.0;
    $usagePercent = ($approved > 0) ? round(($spent / $approved) * 100, 1) : null;

    if ($expenseCount === 0) {
        $status = 'No expenses recorded';
    } elseif ($spent > $approved) {
        $status = 'Overspent';
    } elseif (abs($spent - $approved) < 0.005) {
        $status = 'Fully utilized';
    } else {
        $status = 'Within budget';
    }

    return [
        'approved_amount'  => $approved,
        'total_spent'      => $spent,
        'remaining'        => $remaining,
        'overspent'        => $overspent,
        'usage_percent'    => $usagePercent,
        'expense_count'    => $expenseCount,
        'financial_status' => $status,
    ];
}

/**
 * Retrieves one Budget Request and calculates its live financial summary using SQL SUM().
 */
function exp_get_budget_summary(mysqli $conn, int $budgetId): ?array
{
    $bSql = "SELECT br.*, e.club_id, e.title AS event_title, e.event_date, e.status AS event_status,
                    c.club_name
             FROM Budget_Request br
             INNER JOIN Event e ON e.event_id = br.event_id
             INNER JOIN Club c ON c.club_id = e.club_id
             WHERE br.budget_id = ?
             LIMIT 1";
    $bStmt = $conn->prepare($bSql);
    if (!$bStmt) {
        return null;
    }
    $bStmt->bind_param('i', $budgetId);
    $bStmt->execute();
    $budget = $bStmt->get_result()->fetch_assoc();
    $bStmt->close();

    if (!$budget) {
        return null;
    }

    $sumSql = "SELECT COALESCE(SUM(amount), 0) AS total_spent,
                      COUNT(*) AS expense_count
               FROM Expense
               WHERE budget_id = ?
                 AND entry_type = 'ACTUAL'
                 AND is_voided = 0";
    $sStmt = $conn->prepare($sumSql);
    $sStmt->bind_param('i', $budgetId);
    $sStmt->execute();
    $sumRow = $sStmt->get_result()->fetch_assoc();
    $sStmt->close();

    $approved = $budget['allocated_amount'] !== null ? (float) $budget['allocated_amount'] : 0.0;
    $spent = (float) ($sumRow['total_spent'] ?? 0);
    $count = (int) ($sumRow['expense_count'] ?? 0);

    $metrics = exp_compute_financials($approved, $spent, $count);
    return array_merge($budget, $metrics);
}

function exp_log_audit(
    mysqli $conn,
    int $expenseId,
    int $userId,
    string $actionType,
    ?string $oldTitle,
    ?string $newTitle,
    ?string $oldAmount,
    ?string $newAmount,
    ?string $oldDate,
    ?string $newDate,
    string $note = ''
): void {
    $stmt = $conn->prepare(
        'INSERT INTO Expense_Audit_Log
         (expense_id, changed_by, action_type, old_title, new_title, old_amount, new_amount, old_date, new_date, note)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('iissssssss', $expenseId, $userId, $actionType, $oldTitle, $newTitle, $oldAmount, $newAmount, $oldDate, $newDate, $note);
    $stmt->execute();
    $stmt->close();
}

function exp_ensure_receipt_dir(): bool
{
    if (!is_dir(EXP_RECEIPT_DIR)) {
        if (!mkdir(EXP_RECEIPT_DIR, 0750, true) && !is_dir(EXP_RECEIPT_DIR)) {
            return false;
        }
    }
    return is_writable(EXP_RECEIPT_DIR);
}

/**
 * Records a new ACTUAL expense inside a transaction with optional receipt upload.
 * Policy: allows recording actual expenses that cause overspending, flagging clearly!
 */
function exp_create_expense(
    mysqli $conn,
    array $user,
    int $budgetId,
    string $title,
    string $category,
    string $description,
    string $amountRaw,
    string $dateRaw,
    string $vendor,
    string $notes,
    array $receiptCheck
): array {
    if ($budgetId <= 0) {
        return ['ok' => false, 'error' => 'Please select an eligible approved Budget Request.'];
    }
    if ($title === '' || mb_strlen($title) > 180) {
        return ['ok' => false, 'error' => 'Expense item/title is required (max 180 characters).'];
    }
    if ($category === '' || mb_strlen($category) > 100) {
        return ['ok' => false, 'error' => 'Expense category is required (max 100 characters).'];
    }
    if ($description === '' || mb_strlen($description) > 500) {
        return ['ok' => false, 'error' => 'Expense description is required (max 500 characters).'];
    }
    if (mb_strlen($vendor) > 150) {
        return ['ok' => false, 'error' => 'Vendor/supplier name cannot exceed 150 characters.'];
    }
    if (mb_strlen($notes) > 2000) {
        return ['ok' => false, 'error' => 'Notes cannot exceed 2000 characters.'];
    }

    $amtCheck = exp_validate_amount($amountRaw);
    if (!$amtCheck['ok']) {
        return $amtCheck;
    }
    $dateCheck = exp_validate_date($dateRaw);
    if (!$dateCheck['ok']) {
        return $dateCheck;
    }
    if (!$receiptCheck['ok']) {
        return $receiptCheck;
    }

    $hasFile = empty($receiptCheck['empty']);
    $storedName = null;
    $movedPath = null;

    if ($hasFile) {
        if (!exp_ensure_receipt_dir()) {
            return ['ok' => false, 'error' => 'Server receipt storage directory is not writable.'];
        }
        $storedName = 'rcpt_' . bin2hex(random_bytes(16)) . '.' . $receiptCheck['safe_ext'];
        $movedPath = EXP_RECEIPT_DIR . '/' . $storedName;
        if (!move_uploaded_file($receiptCheck['tmp_name'], $movedPath)) {
            return ['ok' => false, 'error' => 'Could not save the uploaded receipt file.'];
        }
        @chmod($movedPath, 0640);
    }

    $conn->begin_transaction();
    try {
        // Verify Budget Request exists, belongs to club, and has an eligible approved allocation
        $bStmt = $conn->prepare(
            'SELECT br.budget_id, br.status, br.allocated_amount, e.club_id
             FROM Budget_Request br
             INNER JOIN Event e ON e.event_id = br.event_id
             WHERE br.budget_id = ?
             FOR UPDATE'
        );
        $bStmt->bind_param('i', $budgetId);
        $bStmt->execute();
        $budget = $bStmt->get_result()->fetch_assoc();
        $bStmt->close();

        if (!$budget) {
            throw new DomainException('Selected Budget Request was not found.');
        }
        if ((int) $budget['club_id'] !== $user['club_id']) {
            throw new DomainException('Access denied: you can only record expenses for your own club\'s Budget Requests.');
        }
        if (!exp_is_budget_eligible($budget)) {
            throw new DomainException('Expenses can only be recorded against Approved or Partially Approved Budget Requests with a positive approved allocation.');
        }

        $nextNoRes = $conn->prepare('SELECT COALESCE(MAX(expense_no), 0) + 1 AS next_no FROM Expense WHERE budget_id = ? AND entry_type = \'ACTUAL\'');
        $nextNoRes->bind_param('i', $budgetId);
        $nextNoRes->execute();
        $nextNo = (int) ($nextNoRes->get_result()->fetch_assoc()['next_no'] ?? 1);
        $nextNoRes->close();

        $origName = $hasFile ? $receiptCheck['original_name'] : null;
        $mimeType = $hasFile ? $receiptCheck['mime_type'] : null;
        $fileSize = $hasFile ? (int) $receiptCheck['size'] : null;
        $uploadedBy = $hasFile ? $user['user_id'] : null;
        $uploadedAt = $hasFile ? date('Y-m-d H:i:s') : null;
        $qty = 1;
        $unitCost = $amtCheck['formatted'];
        $amount = $amtCheck['formatted'];
        $expDate = $dateCheck['date'];
        $vendorVal = $vendor !== '' ? $vendor : null;
        $notesVal = $notes !== '' ? $notes : null;

        $ins = $conn->prepare(
            "INSERT INTO Expense
             (budget_id, expense_no, entry_type, expense_title, category, description, quantity, unit_cost, amount,
              vendor_name, notes, receipt_file, receipt_original_name, receipt_stored_name, receipt_mime_type,
              receipt_size, receipt_uploaded_at, receipt_uploaded_by, expense_date, is_voided, created_by, updated_by)
             VALUES (?, ?, 'ACTUAL', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)"
        );
        $ins->bind_param(
            'iisssissssssssisisii',
            $budgetId,
            $nextNo,
            $title,
            $category,
            $description,
            $qty,
            $unitCost,
            $amount,
            $vendorVal,
            $notesVal,
            $storedName,
            $origName,
            $storedName,
            $mimeType,
            $fileSize,
            $uploadedAt,
            $uploadedBy,
            $expDate,
            $user['user_id'],
            $user['user_id']
        );
        $ins->execute();
        $expenseId = (int) $conn->insert_id;
        $ins->close();

        exp_log_audit($conn, $expenseId, $user['user_id'], 'CREATED', null, $title, null, $amount, null, $expDate, 'Expense recorded.');

        // Calculate new SQL SUM() to report overspending warning immediately
        $sumStmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_spent FROM Expense WHERE budget_id = ? AND entry_type = 'ACTUAL' AND is_voided = 0");
        $sumStmt->bind_param('i', $budgetId);
        $sumStmt->execute();
        $newTotal = (float) ($sumStmt->get_result()->fetch_assoc()['total_spent'] ?? 0);
        $sumStmt->close();

        $approved = (float) $budget['allocated_amount'];
        $overspent = ($newTotal > $approved) ? round($newTotal - $approved, 2) : 0.0;

        $conn->commit();
        return ['ok' => true, 'expense_id' => $expenseId, 'overspent' => $overspent];
    } catch (DomainException $e) {
        $conn->rollback();
        if ($movedPath !== null && is_file($movedPath)) {
            @unlink($movedPath);
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        $conn->rollback();
        if ($movedPath !== null && is_file($movedPath)) {
            @unlink($movedPath);
        }
        error_log('F8 create expense error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save expense due to a database error.'];
    }
}

/**
 * Updates an existing ACTUAL expense (club owner only) with audit trail and safe receipt replacement/removal.
 */
function exp_update_expense(
    mysqli $conn,
    array $user,
    int $expenseId,
    string $title,
    string $category,
    string $description,
    string $amountRaw,
    string $dateRaw,
    string $vendor,
    string $notes,
    array $receiptCheck,
    bool $removeReceipt,
    string $editNote
): array {
    if ($expenseId <= 0) {
        return ['ok' => false, 'error' => 'Invalid expense ID.'];
    }
    if ($title === '' || mb_strlen($title) > 180) {
        return ['ok' => false, 'error' => 'Expense item/title is required (max 180 characters).'];
    }
    if ($category === '' || mb_strlen($category) > 100) {
        return ['ok' => false, 'error' => 'Expense category is required (max 100 characters).'];
    }
    if ($description === '' || mb_strlen($description) > 500) {
        return ['ok' => false, 'error' => 'Expense description is required (max 500 characters).'];
    }
    if (mb_strlen($vendor) > 150) {
        return ['ok' => false, 'error' => 'Vendor/supplier name cannot exceed 150 characters.'];
    }
    if (mb_strlen($notes) > 2000) {
        return ['ok' => false, 'error' => 'Notes cannot exceed 2000 characters.'];
    }

    $amtCheck = exp_validate_amount($amountRaw);
    if (!$amtCheck['ok']) {
        return $amtCheck;
    }
    $dateCheck = exp_validate_date($dateRaw);
    if (!$dateCheck['ok']) {
        return $dateCheck;
    }
    if (!$receiptCheck['ok']) {
        return $receiptCheck;
    }

    $hasNewFile = empty($receiptCheck['empty']);
    $newStoredName = null;
    $movedPath = null;

    if ($hasNewFile) {
        if (!exp_ensure_receipt_dir()) {
            return ['ok' => false, 'error' => 'Server receipt storage directory is not writable.'];
        }
        $newStoredName = 'rcpt_' . bin2hex(random_bytes(16)) . '.' . $receiptCheck['safe_ext'];
        $movedPath = EXP_RECEIPT_DIR . '/' . $newStoredName;
        if (!move_uploaded_file($receiptCheck['tmp_name'], $movedPath)) {
            return ['ok' => false, 'error' => 'Could not save the uploaded receipt file.'];
        }
        @chmod($movedPath, 0640);
    }

    $oldFileToDelete = null;
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            "SELECT ex.*, br.status AS budget_status, br.allocated_amount, e.club_id
             FROM Expense ex
             INNER JOIN Budget_Request br ON br.budget_id = ex.budget_id
             INNER JOIN Event e ON e.event_id = br.event_id
             WHERE ex.expense_id = ? AND ex.entry_type = 'ACTUAL'
             FOR UPDATE"
        );
        $stmt->bind_param('i', $expenseId);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$existing) {
            throw new DomainException('Expense record not found.');
        }
        if ((int) $existing['club_id'] !== $user['club_id']) {
            throw new DomainException('Access denied: you can only edit expenses belonging to your own club.');
        }
        if ((int) $existing['is_voided'] === 1) {
            throw new DomainException('Voided expense records are locked for audit history and cannot be edited.');
        }
        if (!exp_is_budget_eligible(['status' => $existing['budget_status'], 'allocated_amount' => $existing['allocated_amount']])) {
            throw new DomainException('This Budget Request is no longer eligible for expense edits.');
        }

        $budgetId = (int) $existing['budget_id'];
        $oldStored = $existing['receipt_stored_name'] ?? null;

        // Decide final receipt metadata
        $finalStored = $oldStored;
        $finalOrig = $existing['receipt_original_name'] ?? null;
        $finalMime = $existing['receipt_mime_type'] ?? null;
        $finalSize = $existing['receipt_size'] !== null ? (int) $existing['receipt_size'] : null;
        $finalUpAt = $existing['receipt_uploaded_at'] ?? null;
        $finalUpBy = $existing['receipt_uploaded_by'] !== null ? (int) $existing['receipt_uploaded_by'] : null;
        $receiptAction = null;

        if ($hasNewFile) {
            if (!empty($oldStored)) {
                $oldFileToDelete = EXP_RECEIPT_DIR . '/' . basename((string) $oldStored);
            }
            $finalStored = $newStoredName;
            $finalOrig = $receiptCheck['original_name'];
            $finalMime = $receiptCheck['mime_type'];
            $finalSize = (int) $receiptCheck['size'];
            $finalUpAt = date('Y-m-d H:i:s');
            $finalUpBy = $user['user_id'];
            $receiptAction = 'RECEIPT_REPLACED';
        } elseif ($removeReceipt && !empty($oldStored)) {
            $oldFileToDelete = EXP_RECEIPT_DIR . '/' . basename((string) $oldStored);
            $finalStored = null;
            $finalOrig = null;
            $finalMime = null;
            $finalSize = null;
            $finalUpAt = null;
            $finalUpBy = null;
            $receiptAction = 'RECEIPT_REMOVED';
        }

        $vendorVal = $vendor !== '' ? $vendor : null;
        $notesVal = $notes !== '' ? $notes : null;
        $amt = $amtCheck['formatted'];
        $expDate = $dateCheck['date'];

        $upd = $conn->prepare(
            "UPDATE Expense
             SET expense_title = ?, category = ?, description = ?, unit_cost = ?, amount = ?,
                 vendor_name = ?, notes = ?, receipt_file = ?, receipt_original_name = ?,
                 receipt_stored_name = ?, receipt_mime_type = ?, receipt_size = ?,
                 receipt_uploaded_at = ?, receipt_uploaded_by = ?, expense_date = ?, updated_by = ?
             WHERE expense_id = ? AND entry_type = 'ACTUAL'"
        );
        $upd->bind_param(
            'sssssssssssisisii',
            $title,
            $category,
            $description,
            $amt,
            $amt,
            $vendorVal,
            $notesVal,
            $finalStored,
            $finalOrig,
            $finalStored,
            $finalMime,
            $finalSize,
            $finalUpAt,
            $finalUpBy,
            $expDate,
            $user['user_id'],
            $expenseId
        );
        $upd->execute();
        $upd->close();

        exp_log_audit(
            $conn,
            $expenseId,
            $user['user_id'],
            'UPDATED',
            $existing['expense_title'] ?? null,
            $title,
            (string) $existing['amount'],
            $amt,
            $existing['expense_date'] ?? null,
            $expDate,
            $editNote !== '' ? mb_substr($editNote, 0, 500) : 'Expense updated.'
        );
        if ($receiptAction !== null) {
            exp_log_audit(
                $conn,
                $expenseId,
                $user['user_id'],
                $receiptAction,
                $existing['expense_title'] ?? null,
                $title,
                (string) $existing['amount'],
                $amt,
                $existing['expense_date'] ?? null,
                $expDate,
                $receiptAction === 'RECEIPT_REPLACED' ? 'Receipt file replaced.' : 'Receipt file removed.'
            );
        }

        $sumStmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_spent FROM Expense WHERE budget_id = ? AND entry_type = 'ACTUAL' AND is_voided = 0");
        $sumStmt->bind_param('i', $budgetId);
        $sumStmt->execute();
        $newTotal = (float) ($sumStmt->get_result()->fetch_assoc()['total_spent'] ?? 0);
        $sumStmt->close();

        $approved = (float) $existing['allocated_amount'];
        $overspent = ($newTotal > $approved) ? round($newTotal - $approved, 2) : 0.0;

        $conn->commit();

        // Remove superseded file ONLY after DB commit succeeds
        if ($oldFileToDelete !== null && is_file($oldFileToDelete)) {
            @unlink($oldFileToDelete);
        }

        return ['ok' => true, 'budget_id' => $budgetId, 'overspent' => $overspent];
    } catch (DomainException $e) {
        $conn->rollback();
        if ($movedPath !== null && is_file($movedPath)) {
            @unlink($movedPath);
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        $conn->rollback();
        if ($movedPath !== null && is_file($movedPath)) {
            @unlink($movedPath);
        }
        error_log('F8 update expense error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update expense due to a database error.'];
    }
}

/**
 * Soft-deletes (voids) an actual expense while preserving full financial audit history.
 */
function exp_void_expense(mysqli $conn, array $user, int $expenseId, string $reason): array
{
    if ($expenseId <= 0) {
        return ['ok' => false, 'error' => 'Invalid expense ID.'];
    }
    $cleanReason = trim($reason);
    if ($cleanReason === '' || mb_strlen($cleanReason) > 500) {
        return ['ok' => false, 'error' => 'Please enter a brief reason for voiding this expense (max 500 characters).'];
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            "SELECT ex.expense_id, ex.budget_id, ex.expense_title, ex.amount, ex.expense_date, ex.is_voided, e.club_id
             FROM Expense ex
             INNER JOIN Budget_Request br ON br.budget_id = ex.budget_id
             INNER JOIN Event e ON e.event_id = br.event_id
             WHERE ex.expense_id = ? AND ex.entry_type = 'ACTUAL'
             FOR UPDATE"
        );
        $stmt->bind_param('i', $expenseId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            throw new DomainException('Expense record not found.');
        }
        if ((int) $row['club_id'] !== $user['club_id']) {
            throw new DomainException('Access denied: you can only void expenses belonging to your own club.');
        }
        if ((int) $row['is_voided'] === 1) {
            throw new DomainException('This expense has already been voided.');
        }

        $upd = $conn->prepare(
            "UPDATE Expense
             SET is_voided = 1, voided_reason = ?, voided_at = NOW(), voided_by = ?, updated_by = ?
             WHERE expense_id = ? AND entry_type = 'ACTUAL'"
        );
        $upd->bind_param('siii', $cleanReason, $user['user_id'], $user['user_id'], $expenseId);
        $upd->execute();
        $upd->close();

        exp_log_audit(
            $conn,
            $expenseId,
            $user['user_id'],
            'VOIDED',
            $row['expense_title'] ?? null,
            $row['expense_title'] ?? null,
            (string) $row['amount'],
            '0.00',
            $row['expense_date'] ?? null,
            $row['expense_date'] ?? null,
            $cleanReason
        );

        $conn->commit();
        return ['ok' => true, 'budget_id' => (int) $row['budget_id']];
    } catch (DomainException $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('F8 void expense error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not void expense due to a database error.'];
    }
}
