<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/portal_auth.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$user = portal_current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
    exit;
}

$isOca = portal_is_oca($user);
$stats = [];

try {
    if ($isOca) {
        $stats['pending_events']   = (int) ($conn->query("SELECT COUNT(*) AS c FROM Event WHERE LOWER(TRIM(status)) = 'pending'")->fetch_assoc()['c'] ?? 0);
        $stats['pending_budgets']  = (int) ($conn->query("SELECT COUNT(*) AS c FROM Budget_Request WHERE status IN ('Submitted','Under Review')")->fetch_assoc()['c'] ?? 0);
        $stats['pending_reports']  = (int) ($conn->query("SELECT COUNT(*) AS c FROM Post_Event_Report WHERE status = 'Submitted'")->fetch_assoc()['c'] ?? 0);
        $stats['pending_bookings'] = (int) ($conn->query("SELECT COUNT(*) AS c FROM Event_Resource WHERE status = 'Pending'")->fetch_assoc()['c'] ?? 0);
        $stats['sponsors']         = (int) ($conn->query('SELECT COUNT(*) AS c FROM Sponsor')->fetch_assoc()['c'] ?? 0);
        $stats['active_panels']    = (int) ($conn->query('SELECT COUNT(*) AS c FROM Panel_History WHERE is_active = 1 AND CURDATE() BETWEEN term_start AND term_end')->fetch_assoc()['c'] ?? 0);
        $ovRes = $conn->query("SELECT COUNT(*) AS c FROM (
            SELECT br.budget_id
            FROM Budget_Request br
            LEFT JOIN Expense ex ON ex.budget_id = br.budget_id AND ex.entry_type = 'ACTUAL' AND ex.is_voided = 0
            WHERE LOWER(TRIM(br.status)) IN ('approved','partially approved') AND br.allocated_amount IS NOT NULL
            GROUP BY br.budget_id, br.allocated_amount
            HAVING COALESCE(SUM(ex.amount), 0) > br.allocated_amount
        ) t");
        $stats['overspent_budgets'] = (int) ($ovRes ? ($ovRes->fetch_assoc()['c'] ?? 0) : 0);
    } else {
        $cid = (int) $user['club_id'];
        $q = static function (mysqli $db, string $sql, int $clubId): float|int {
            $st = $db->prepare($sql);
            $st->bind_param('i', $clubId);
            $st->execute();
            $row = $st->get_result()->fetch_row();
            $st->close();
            return $row ? (float) $row[0] : 0;
        };
        $stats['approved_events'] = (int) $q($conn, "SELECT COUNT(*) FROM Event WHERE club_id = ? AND LOWER(TRIM(status)) = 'approved'", $cid);
        $stats['budgets']         = (int) $q($conn, 'SELECT COUNT(*) FROM Budget_Request br INNER JOIN Event e ON e.event_id = br.event_id WHERE e.club_id = ?', $cid);
        $stats['sponsors']        = (int) $q($conn, 'SELECT COUNT(*) FROM Sponsor WHERE club_id = ?', $cid);
        $stats['reports']         = (int) $q($conn, 'SELECT COUNT(*) FROM Post_Event_Report WHERE club_id = ?', $cid);
        $stats['attendance_rows'] = (int) $q($conn, 'SELECT COUNT(*) FROM Attendance a INNER JOIN Event e ON e.event_id = a.event_id WHERE e.club_id = ?', $cid);
        $stats['bookings']        = (int) $q($conn, "SELECT COUNT(*) FROM Event_Resource er INNER JOIN Event e ON e.event_id = er.event_id WHERE e.club_id = ? AND er.status IN ('Pending','Approved')", $cid);
        $stats['actual_spent']    = number_format((float) $q($conn, "SELECT COALESCE(SUM(ex.amount), 0) FROM Expense ex INNER JOIN Budget_Request br ON br.budget_id = ex.budget_id INNER JOIN Event e ON e.event_id = br.event_id WHERE e.club_id = ? AND ex.entry_type = 'ACTUAL' AND ex.is_voided = 0", $cid), 2);
        $stats['active_panel']    = (int) $q($conn, 'SELECT COUNT(*) FROM Panel_History WHERE club_id = ? AND is_active = 1 AND CURDATE() BETWEEN term_start AND term_end', $cid);
    }

    echo json_encode([
        'ok'        => true,
        'role'      => $isOca ? 'OCA' : 'CLUB',
        'stats'     => $stats,
        'synced_at' => date('h:i:s A'),
    ]);
} catch (Throwable $e) {
    error_log('Dashboard stats error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not refresh live stats.']);
}
