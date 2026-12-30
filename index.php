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
<section class="hero-banner">
  <div class="hero-content">
    <span class="hero-eyebrow">
      <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
      <?php echo $isOca ? 'OCA Administration Portal' : portal_e($user['club_name']) . ' Workspace'; ?>
    </span>
    <h1>Welcome back, <?php echo portal_e($user['full_name']); ?></h1>
    <p>
      <?php echo $isOca
          ? 'Monitor proposals, budgets, sponsorships, attendance, inventory bookings, expenses, reports, and leadership panels from one unified workspace.'
          : 'Plan events, request budgets, track sponsors and attendance, reserve equipment, log expenses, submit reports, and view your executive panel.'; ?>
    </p>
    <div class="hero-sync">
      <span class="live-dot" aria-hidden="true"></span>
      <span id="lastSyncedAt">Loaded from MySQL at <?php echo portal_e(date('h:i:s A')); ?> (auto-refreshes every 15s)</span>
    </div>
  </div>
  <div class="hero-actions">
    <?php if ($isOca): ?>
      <a class="btn-hero-primary" href="portal/event_oca.php">Review Event Queue &rarr;</a>
      <a class="btn-hero-ghost" href="F3(Event%20Calender)/calendar.php">Open Calendar</a>
    <?php else: ?>
      <a class="btn-hero-primary" href="portal/event_proposals.php">+ New Event Proposal</a>
      <a class="btn-hero-ghost" href="F3(Event%20Calender)/calendar.php">Open Calendar</a>
    <?php endif; ?>
  </div>
</section>

<div class="section-heading" style="margin-top: 8px;">
  <h2>Key Metrics</h2>
  <span>Live database snapshot</span>
</div>

<div class="stat-row" id="liveStatsGrid">
  <?php if ($isOca): ?>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Pending Event Proposals</div><div class="stat-num" data-stat="pending_events"><?php echo $stats['pending_events']; ?></div></div>
      <span class="stat-icon icon-amber" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Budgets Awaiting Review</div><div class="stat-num" data-stat="pending_budgets"><?php echo $stats['pending_budgets']; ?></div></div>
      <span class="stat-icon icon-indigo" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Pending Bookings</div><div class="stat-num" data-stat="pending_bookings"><?php echo $stats['pending_bookings']; ?></div></div>
      <span class="stat-icon icon-cyan" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Submitted Reports</div><div class="stat-num" data-stat="pending_reports"><?php echo $stats['pending_reports']; ?></div></div>
      <span class="stat-icon icon-sky" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>
    </div>
    <div class="stat-box <?php echo $stats['overspent_budgets'] > 0 ? 'stat-box-alert' : ''; ?>">
      <div class="stat-info"><div class="lbl">Overspent Budgets</div><div class="stat-num" data-stat="overspent_budgets" style="<?php echo $stats['overspent_budgets'] > 0 ? 'color:#e11d48;' : ''; ?>"><?php echo $stats['overspent_budgets']; ?></div></div>
      <span class="stat-icon icon-rose" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Registered Sponsors</div><div class="stat-num" data-stat="sponsors"><?php echo $stats['sponsors']; ?></div></div>
      <span class="stat-icon icon-emerald" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Current Panel Roles</div><div class="stat-num" data-stat="active_panels"><?php echo $stats['active_panels']; ?></div></div>
      <span class="stat-icon icon-violet" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></span>
    </div>
  <?php else: ?>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Approved Events</div><div class="stat-num" data-stat="approved_events"><?php echo $stats['approved_events']; ?></div></div>
      <span class="stat-icon icon-emerald" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Budget Requests</div><div class="stat-num" data-stat="budgets"><?php echo $stats['budgets']; ?></div></div>
      <span class="stat-icon icon-indigo" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Active Bookings</div><div class="stat-num" data-stat="bookings"><?php echo $stats['bookings']; ?></div></div>
      <span class="stat-icon icon-cyan" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Club Sponsors</div><div class="stat-num" data-stat="sponsors"><?php echo $stats['sponsors']; ?></div></div>
      <span class="stat-icon icon-amber" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Attendance Marks</div><div class="stat-num" data-stat="attendance_rows"><?php echo $stats['attendance_rows']; ?></div></div>
      <span class="stat-icon icon-sky" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Post-Event Reports</div><div class="stat-num" data-stat="reports"><?php echo $stats['reports']; ?></div></div>
      <span class="stat-icon icon-slate" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Total Actual Expenses</div><div class="stat-num" data-stat="actual_spent">Tk. <?php echo number_format($stats['actual_spent'], 2); ?></div></div>
      <span class="stat-icon icon-rose" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/></svg></span>
    </div>
    <div class="stat-box">
      <div class="stat-info"><div class="lbl">Current Exec Roles</div><div class="stat-num" data-stat="active_panel"><?php echo $stats['active_panel']; ?></div></div>
      <span class="stat-icon icon-violet" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></span>
    </div>
  <?php endif; ?>
</div>

<div class="section-heading">
  <h2>Portal Modules</h2>
  <span>9 integrated features backed by MySQL</span>
</div>

<div class="module-grid">
  <div class="module-card" style="--card-accent:#4f46e5;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-indigo" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg></span>
        <span class="module-tag">F1</span>
      </div>
      <h3>Event Proposals</h3>
      <p>Submit event proposals to the shared <code>Event</code> table and manage OCA approvals.</p>
    </div>
    <div class="actions-row">
      <a class="btn btn-primary btn-sm" href="portal/event_proposals.php">Open Event Proposals</a>
      <?php if ($isOca): ?>
        <a class="btn btn-sm" href="portal/event_oca.php">Approve Events</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="module-card" style="--card-accent:#059669;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-emerald" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg></span>
        <span class="module-tag">F2</span>
      </div>
      <h3>Budget Requests</h3>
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

  <div class="module-card" style="--card-accent:#0284c7;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-sky" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></span>
        <span class="module-tag">F3</span>
      </div>
      <h3>Event Calendar</h3>
      <p>Upcoming approved events &amp; pending proposals with advisory clash detection and detail modals.</p>
    </div>
    <div class="actions-row">
      <a class="btn btn-primary btn-sm" href="F3(Event%20Calender)/calendar.php">Open Calendar</a>
    </div>
  </div>

  <div class="module-card" style="--card-accent:#d97706;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-amber" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
        <span class="module-tag">F4</span>
      </div>
      <h3>Sponsor Tracking</h3>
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

  <div class="module-card" style="--card-accent:#475569;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-slate" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></span>
        <span class="module-tag">F5</span>
      </div>
      <h3>Post-Event Reports</h3>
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

  <div class="module-card" style="--card-accent:#0891b2;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-cyan" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/></svg></span>
        <span class="module-tag">F6</span>
      </div>
      <h3>Member Attendance Tracking</h3>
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

  <div class="module-card" style="--card-accent:#6366f1;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-indigo" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg></span>
        <span class="module-tag">F7</span>
      </div>
      <h3>Equipment &amp; Resource Booking</h3>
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

  <div class="module-card" style="--card-accent:#e11d48;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-rose" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M14 8H8"/><path d="M16 12H8"/><path d="M13 16H8"/></svg></span>
        <span class="module-tag">F8</span>
      </div>
      <h3>Expense &amp; Receipt Tracking</h3>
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

  <div class="module-card" style="--card-accent:#7c3aed;">
    <div>
      <div class="module-head">
        <span class="module-icon icon-violet" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></span>
        <span class="module-tag">F9</span>
      </div>
      <h3>Executive Panel &amp; Role History</h3>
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
