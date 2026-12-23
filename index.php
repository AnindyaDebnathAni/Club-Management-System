<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/portal_auth.php';

$user = portal_require_login();
$isOca = portal_is_oca($user);

$stats = [];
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
    $stats['actual_spent']    = (float) $q($conn, "SELECT COALESCE(SUM(ex.amount), 0) FROM Expense ex INNER JOIN Budget_Request br ON br.budget_id = ex.budget_id INNER JOIN Event e ON e.event_id = br.event_id WHERE e.club_id = ? AND ex.entry_type = 'ACTUAL' AND ex.is_voided = 0", $cid);
    $stats['active_panel']    = (int) $q($conn, 'SELECT COUNT(*) FROM Panel_History WHERE club_id = ? AND is_active = 1 AND CURDATE() BETWEEN term_start AND term_end', $cid);
}

portal_render_header('Dashboard', 'home');
?>
<div class="card">
  <h1>Welcome, <?php echo portal_e($user['full_name']); ?></h1>
  <p class="muted" style="margin-bottom:6px;">
    <?php echo $isOca
        ? 'OCA Administration Portal — manage all 9 club management modules from one unified MySQL-backed workspace.'
        : portal_e($user['club_name']) . ' Portal — manage events, budgets, sponsors, attendance, resource bookings, expenses, reports, and leadership panels.'; ?>
  </p>
  <p class="muted" id="lastSyncedAt" style="font-size:0.84rem; margin-bottom:14px;">Loaded from MySQL at <?php echo portal_e(date('h:i:s A')); ?> (auto-refreshes every 15s)</p>

  <div class="stat-row" id="liveStatsGrid">
    <?php if ($isOca): ?>
      <div class="stat-box"><div class="lbl">Pending Event Proposals</div><div class="stat-num" data-stat="pending_events"><?php echo $stats['pending_events']; ?></div></div>
      <div class="stat-box"><div class="lbl">Budgets Awaiting Review</div><div class="stat-num" data-stat="pending_budgets"><?php echo $stats['pending_budgets']; ?></div></div>
      <div class="stat-box"><div class="lbl">Pending Resource Bookings</div><div class="stat-num" data-stat="pending_bookings"><?php echo $stats['pending_bookings']; ?></div></div>
      <div class="stat-box"><div class="lbl">Submitted Reports</div><div class="stat-num" data-stat="pending_reports"><?php echo $stats['pending_reports']; ?></div></div>
      <div class="stat-box"><div class="lbl">Overspent Budgets</div><div class="stat-num" data-stat="overspent_budgets" style="<?php echo $stats['overspent_budgets'] > 0 ? 'color:#dc2626;' : ''; ?>"><?php echo $stats['overspent_budgets']; ?></div></div>
      <div class="stat-box"><div class="lbl">Registered Sponsors</div><div class="stat-num" data-stat="sponsors"><?php echo $stats['sponsors']; ?></div></div>
      <div class="stat-box"><div class="lbl">Current Panel Roles</div><div class="stat-num" data-stat="active_panels"><?php echo $stats['active_panels']; ?></div></div>
    <?php else: ?>
      <div class="stat-box"><div class="lbl">Approved Events</div><div class="stat-num" data-stat="approved_events"><?php echo $stats['approved_events']; ?></div></div>
      <div class="stat-box"><div class="lbl">Budget Requests</div><div class="stat-num" data-stat="budgets"><?php echo $stats['budgets']; ?></div></div>
      <div class="stat-box"><div class="lbl">Active Resource Bookings</div><div class="stat-num" data-stat="bookings"><?php echo $stats['bookings']; ?></div></div>
      <div class="stat-box"><div class="lbl">Club Sponsors</div><div class="stat-num" data-stat="sponsors"><?php echo $stats['sponsors']; ?></div></div>
      <div class="stat-box"><div class="lbl">Attendance Marks</div><div class="stat-num" data-stat="attendance_rows"><?php echo $stats['attendance_rows']; ?></div></div>
      <div class="stat-box"><div class="lbl">Post-Event Reports</div><div class="stat-num" data-stat="reports"><?php echo $stats['reports']; ?></div></div>
      <div class="stat-box"><div class="lbl">Total Actual Expenses</div><div class="stat-num" data-stat="actual_spent">Tk. <?php echo number_format($stats['actual_spent'], 2); ?></div></div>
      <div class="stat-box"><div class="lbl">Current Exec Roles</div><div class="stat-num" data-stat="active_panel"><?php echo $stats['active_panel']; ?></div></div>
    <?php endif; ?>
  </div>
</div>

<div class="module-grid">
  <div class="module-card">
    <div>
      <h3>F1 &middot; Event Proposals</h3>
      <p>Submit event proposals to the shared <code>Event</code> table and manage OCA approvals.</p>
    </div>
    <div class="actions-row">
      <a class="btn btn-primary btn-sm" href="portal/event_proposals.php">Open Event Proposals</a>
      <?php if ($isOca): ?>
        <a class="btn btn-sm" href="portal/event_oca.php">Approve Events</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F2 &middot; Budget Requests</h3>
      <p>Request funding for approved events and allocate full or partial budgets with history.</p>
    </div>
    <div class="actions-row">
      <?php if ($isOca): ?>
        <a class="btn btn-primary btn-sm" href="F2(Budget%20Requests)/budget_review.php">Review Budgets</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="F2(Budget%20Requests)/approved.php">Approved Events</a>
        <a class="btn btn-sm" href="F2(Budget%20Requests)/club_request.php">My Requests</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F3 &middot; Event Calendar</h3>
      <p>Upcoming approved events &amp; pending proposals with advisory clash detection and detail modals.</p>
    </div>
    <div class="actions-row">
      <a class="btn btn-primary btn-sm" href="F3(Event%20Calender)/calendar.php">Open Calendar</a>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F4 &middot; Sponsor Tracking</h3>
      <p>Log external sponsors, cash/non-cash coverage, and many-to-many event links.</p>
    </div>
    <div class="actions-row">
      <?php if ($isOca): ?>
        <a class="btn btn-primary btn-sm" href="F4(Sponsor%20Tracking)/oca_sponsors.php">All Sponsors</a>
        <a class="btn btn-sm" href="F4(Sponsor%20Tracking)/event_sponsors.php">By Event</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="F4(Sponsor%20Tracking)/sponsors.php">My Sponsors</a>
        <a class="btn btn-sm" href="F4(Sponsor%20Tracking)/sponsor_form.php">+ Add Sponsor</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F5 &middot; Post-Event Reports</h3>
      <p>Submit reports with validated image/PDF uploads for completed events and track OCA decisions.</p>
    </div>
    <div class="actions-row">
      <?php if ($isOca): ?>
        <a class="btn btn-primary btn-sm" href="F5(Post%20Event%20Reports)/oca_reports.php">Review Reports</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="F5(Post%20Event%20Reports)/eligible_events.php">Eligible Events</a>
        <a class="btn btn-sm" href="F5(Post%20Event%20Reports)/my_reports.php">My Reports</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F6 &middot; Member Attendance Tracking</h3>
      <p>Record completed-event attendance, SQL <code>COUNT/GROUP BY</code> totals, and most active members.</p>
    </div>
    <div class="actions-row">
      <?php if ($isOca): ?>
        <a class="btn btn-primary btn-sm" href="F6(Member%20Attendance%20Tracking)/oca_attendance.php">Attendance Oversight</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="F6(Member%20Attendance%20Tracking)/events.php">Mark Attendance</a>
        <a class="btn btn-sm" href="F6(Member%20Attendance%20Tracking)/active_members.php">Most Active</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F7 &middot; Equipment &amp; Resource Booking</h3>
      <p>Shared inventory management, overlap detection, and InnoDB row-locked bookings.</p>
    </div>
    <div class="actions-row">
      <?php if ($isOca): ?>
        <a class="btn btn-primary btn-sm" href="F7(Equipment%20%26%20Resource%20Booking)/oca_resources.php">Manage Inventory</a>
        <a class="btn btn-sm" href="F7(Equipment%20%26%20Resource%20Booking)/oca_bookings.php">Review Bookings</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="F7(Equipment%20%26%20Resource%20Booking)/available_resources.php">Browse Resources</a>
        <a class="btn btn-sm" href="F7(Equipment%20%26%20Resource%20Booking)/my_requests.php">My Bookings</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F8 &middot; Expense &amp; Receipt Tracking</h3>
      <p>Log actual event expenses with receipts, SQL <code>SUM()</code> remaining balance, and overspending alerts.</p>
    </div>
    <div class="actions-row">
      <?php if ($isOca): ?>
        <a class="btn btn-primary btn-sm" href="F8(Expense%20%26%20Receipt%20Tracking)/oca_expenses.php">Monitor Expenses</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="F8(Expense%20%26%20Receipt%20Tracking)/budget_overview.php">Budget Overview</a>
        <a class="btn btn-sm" href="F8(Expense%20%26%20Receipt%20Tracking)/expense_form.php">+ Record Expense</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card">
    <div>
      <h3>F9 &middot; Executive Panel &amp; Role History</h3>
      <p>Track current &amp; past President, General Secretary, and Treasurer appointments per term with audit trail.</p>
    </div>
    <div class="actions-row">
      <?php if ($isOca): ?>
        <a class="btn btn-primary btn-sm" href="F9(Executive%20Panel%20%26%20Role%20History)/oca_panels.php">Verify Panels</a>
        <a class="btn btn-sm" href="F9(Executive%20Panel%20%26%20Role%20History)/oca_panel_form.php">+ Appoint</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="F9(Executive%20Panel%20%26%20Role%20History)/club_panel.php">View Club Panel</a>
      <?php endif; ?>
    </div>
  </div>
</div>

<script src="assets/portal.js"></script>
<?php
portal_render_footer();
