<?php
declare(strict_types=1);

// CLI-ONLY safe reset for [DEMO] records only.
// Requires explicit --confirm-demo-reset flag. Never runs via browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden.\n");
}
if (!in_array('--confirm-demo-reset', $argv, true)) {
    echo "Safety stop: pass --confirm-demo-reset to remove [DEMO] rows only.\n";
    exit(1);
}

require_once __DIR__ . '/../db_connect.php';

$conn->begin_transaction();
try {
    // Delete child audit/link rows first to satisfy ON DELETE RESTRICT FKs
    $conn->query("DELETE FROM Panel_History_Log WHERE panel_id IN (SELECT panel_id FROM Panel_History WHERE term_label LIKE '%(DEMO)%')");
    $conn->query("DELETE FROM Panel_History WHERE term_label LIKE '%(DEMO)%'");
    $conn->query("DELETE FROM Post_Event_Report WHERE report_title LIKE '[DEMO]%'");
    $conn->query("DELETE FROM Event_Resource WHERE notes LIKE '[DEMO]%' OR event_id IN (SELECT event_id FROM Event WHERE title LIKE '[DEMO]%')");
    $conn->query("DELETE FROM Resource WHERE resource_name LIKE '[DEMO]%'");
    $conn->query("DELETE FROM Event_Sponsor WHERE sponsor_id IN (SELECT sponsor_id FROM Sponsor WHERE sponsor_name LIKE '[DEMO]%') OR event_id IN (SELECT event_id FROM Event WHERE title LIKE '[DEMO]%')");
    $conn->query("DELETE FROM Sponsor WHERE sponsor_name LIKE '[DEMO]%'");
    $conn->query("DELETE FROM Expense_Audit_Log WHERE expense_id IN (SELECT expense_id FROM Expense WHERE expense_title LIKE '[DEMO]%' OR budget_id IN (SELECT budget_id FROM Budget_Request WHERE event_id IN (SELECT event_id FROM Event WHERE title LIKE '[DEMO]%')))");
    $conn->query("DELETE FROM Expense WHERE expense_title LIKE '[DEMO]%' OR budget_id IN (SELECT budget_id FROM Budget_Request WHERE event_id IN (SELECT event_id FROM Event WHERE title LIKE '[DEMO]%'))");
    $conn->query("DELETE FROM Budget_Request WHERE event_id IN (SELECT event_id FROM Event WHERE title LIKE '[DEMO]%')");
    $conn->query("DELETE FROM Event WHERE title LIKE '[DEMO]%'");
    $conn->commit();
    echo "Removed [DEMO] records cleanly. Real user-created records and login accounts were preserved.\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Demo reset failed: " . $e->getMessage() . "\n");
    exit(1);
}
