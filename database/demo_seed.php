<?php
declare(strict_types=1);

// CLI-ONLY local demonstration data seeder.
// Refuses web requests so it can never be triggered from a browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: Run this script only from the command line (php database/demo_seed.php).\n");
}

require_once __DIR__ . '/../db_connect.php';

echo "Seeding clearly marked [DEMO] records into club_management_db...\n";

// Helper to fetch ID by column
function find_id(mysqli $conn, string $sql, string $types, ...$params): ?int {
    $st = $conn->prepare($sql);
    $st->bind_param($types, ...$params);
    $st->execute();
    $row = $st->get_result()->fetch_row();
    $st->close();
    return $row ? (int) $row[0] : null;
}

$conn->begin_transaction();
try {
    // 1. Clubs
    $clubStmt = $conn->prepare('INSERT IGNORE INTO Club (club_name, description) VALUES (?, ?)');
    foreach ([
        ['Robotics Club', 'Engineering, robotics workshops, and tech competitions.'],
        ['Cultural Club', 'Music, drama, and university cultural festivals.'],
    ] as [$cn, $cd]) {
        $clubStmt->bind_param('ss', $cn, $cd);
        $clubStmt->execute();
    }
    $clubStmt->close();

    $roboticsId = find_id($conn, 'SELECT club_id FROM Club WHERE club_name = ?', 's', 'Robotics Club');
    $culturalId = find_id($conn, 'SELECT club_id FROM Club WHERE club_name = ?', 's', 'Cultural Club');

    // 2. Demo Accounts (hashed with password_hash)
    $pStmt = $conn->prepare(
        'INSERT IGNORE INTO Person (username, password_hash, full_name, email, role, club_id) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $accounts = [
        ['robotics_member',  'club123', 'Alex Rahman',  'alex.demo@club.edu',  'CLUB_MEMBER', $roboticsId],
        ['robotics_member2', 'club123', 'Nadia Islam',  'nadia.demo@club.edu', 'CLUB_MEMBER', $roboticsId],
        ['robotics_member3', 'club123', 'Tariq Hasan',  'tariq.demo@club.edu', 'CLUB_MEMBER', $roboticsId],
        ['cultural_member',  'club123', 'Sara Karim',   'sara.demo@club.edu',  'CLUB_MEMBER', $culturalId],
        ['oca_admin',        'oca123',  'OCA Officer',  'oca.demo@univ.edu',   'OCA_STAFF',   null],
    ];
    foreach ($accounts as [$u, $pw, $fn, $em, $role, $cid]) {
        $hash = password_hash($pw, PASSWORD_DEFAULT);
        $pStmt->bind_param('sssssi', $u, $hash, $fn, $em, $role, $cid);
        $pStmt->execute();
    }
    $pStmt->close();

    $alexId  = find_id($conn, 'SELECT person_id FROM Person WHERE username = ?', 's', 'robotics_member');
    $nadiaId = find_id($conn, 'SELECT person_id FROM Person WHERE username = ?', 's', 'robotics_member2');
    $tariqId = find_id($conn, 'SELECT person_id FROM Person WHERE username = ?', 's', 'robotics_member3');
    $saraId  = find_id($conn, 'SELECT person_id FROM Person WHERE username = ?', 's', 'cultural_member');
    $ocaId   = find_id($conn, 'SELECT person_id FROM Person WHERE username = ?', 's', 'oca_admin');

    // 3. Events (connected across F1, F2, F3, F4, F5, F6, F7, F8)
    $evData = [
        [$roboticsId, $alexId, '[DEMO] Embedded Systems Seminar', 'Industry talk on microcontrollers.', date('Y-m-d', strtotime('-20 days')), '14:00:00', '16:30:00', 'Main Auditorium', 120, 'Approved', 'Approved for demo.'],
        [$roboticsId, $alexId, '[DEMO] Line Follower Workshop',   'Hands-on robotics build session.', date('Y-m-d', strtotime('-10 days')), '10:00:00', '15:00:00', 'Engineering Lab 201', 60, 'Approved', 'Approved for demo.'],
        [$roboticsId, $alexId, '[DEMO] RoboFest 2026',              'Flagship inter-university robotics competition.', date('Y-m-d', strtotime('+14 days')), '10:00:00', '17:00:00', 'Main Auditorium', 300, 'Approved', 'Flagship event approved.'],
        [$roboticsId, $alexId, '[DEMO] Drone Showcase',             'Overlaps RoboFest venue/time to demonstrate F3 clash detection.', date('Y-m-d', strtotime('+14 days')), '11:00:00', '14:00:00', 'Main Auditorium', 80, 'Pending', null],
        [$roboticsId, $alexId, '[DEMO] Midnight Hackathon',         'Rejected sample proposal.', date('Y-m-d', strtotime('+21 days')), '22:00:00', '23:59:00', 'Lab 101', 50, 'Rejected', 'Overnight venue not permitted.'],
        [$culturalId, $saraId, '[DEMO] Spring Cultural Night',      'Music and drama showcase.', date('Y-m-d', strtotime('+18 days')), '18:00:00', '21:00:00', 'Open Amphitheatre', 250, 'Approved', 'Approved.'],
    ];

    $evIds = [];
    foreach ($evData as [$cid, $sub, $title, $desc, $dt, $st, $et, $ven, $att, $stat, $note]) {
        $existing = find_id($conn, 'SELECT event_id FROM Event WHERE title = ? AND club_id = ?', 'si', $title, $cid);
        if ($existing === null) {
            $ins = $conn->prepare('INSERT INTO Event (club_id, submitted_by, title, description, event_date, start_time, end_time, venue, expected_attendees, status, oca_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->bind_param('iissssssiss', $cid, $sub, $title, $desc, $dt, $st, $et, $ven, $att, $stat, $note);
            $ins->execute();
            $existing = (int) $conn->insert_id;
            $ins->close();
        }
        $evIds[$title] = $existing;
    }

    // 4. Budget Requests + F2 Planned items + F8 Actual expenses
    $seedBudget = function (int $evId, int $subId, ?int $revId, string $reqAmt, ?string $allocAmt, string $status, string $just, ?string $notes) use ($conn): int {
        $existing = find_id($conn, 'SELECT budget_id FROM Budget_Request WHERE event_id = ?', 'i', $evId);
        if ($existing !== null) return $existing;
        $st = $conn->prepare('INSERT INTO Budget_Request (event_id, submitted_by, reviewed_by, requested_amount, allocated_amount, justification, decision_notes, status, submitted_at, reviewed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), IF(? IS NULL, NULL, NOW()))');
        $st->bind_param('iiisssssi', $evId, $subId, $revId, $reqAmt, $allocAmt, $just, $notes, $status, $revId);
        $st->execute();
        $bid = (int) $conn->insert_id;
        $st->close();
        return $bid;
    };

    $bRoboFest = $seedBudget($evIds['[DEMO] RoboFest 2026'], $alexId, $ocaId, '25000.00', '20000.00', 'Partially Approved', 'Venue setup, prizes, catering, and printing.', 'Partially approved at Tk. 20,000.00.');
    $bWorkshop = $seedBudget($evIds['[DEMO] Line Follower Workshop'], $alexId, $ocaId, '10000.00', '10000.00', 'Approved', 'Kit parts, snacks, and certificates.', 'Full amount approved.');
    $seedBudget($evIds['[DEMO] Spring Cultural Night'], $saraId, null, '18000.00', null, 'Submitted', 'Stage lighting, sound, and refreshments.', null);

    // Seed F8 ACTUAL expenses only if none exist for that budget
    $checkActual = find_id($conn, "SELECT COUNT(*) FROM Expense WHERE budget_id = ? AND entry_type = 'ACTUAL'", 'i', $bRoboFest);
    if ((int) $checkActual === 0) {
        $ex = $conn->prepare("INSERT INTO Expense (budget_id, expense_no, entry_type, expense_title, category, description, quantity, unit_cost, amount, vendor_name, expense_date, is_voided, created_by, updated_by) VALUES (?, ?, 'ACTUAL', ?, ?, ?, 1, ?, ?, ?, ?, 0, ?, ?)");
        foreach ([
            [1, '[DEMO] Printing',       'Printing',     'Event banners and posters',     '3000.00', '3000.00', 'Campus Print Hub', date('Y-m-d', strtotime('-2 days'))],
            [2, '[DEMO] Decorations',    'Decorations',  'Stage and booth decor',         '4000.00', '4000.00', 'Decor Pro',        date('Y-m-d', strtotime('-1 days'))],
            [3, '[DEMO] Food',           'Food',         'Participant lunch boxes',       '5000.00', '5000.00', 'Campus Bites',     date('Y-m-d')],
            [4, '[DEMO] Transportation', 'Transport',    'Equipment transport van',       '2000.00', '2000.00', 'City Movers',      date('Y-m-d')],
        ] as [$no, $t, $cat, $desc, $uc, $amt, $ven, $dt]) {
            $ex->bind_param('iisssssssii', $bRoboFest, $no, $t, $cat, $desc, $uc, $amt, $ven, $dt, $alexId, $alexId);
            $ex->execute();
        }
        $ex->close();
    }

    // Overspent example for Line Follower Workshop (Approved 10,000, Spent 11,200 -> Overspent by 1,200)
    $checkActualW = find_id($conn, "SELECT COUNT(*) FROM Expense WHERE budget_id = ? AND entry_type = 'ACTUAL'", 'i', $bWorkshop);
    if ((int) $checkActualW === 0) {
        $ex = $conn->prepare("INSERT INTO Expense (budget_id, expense_no, entry_type, expense_title, category, description, quantity, unit_cost, amount, vendor_name, expense_date, is_voided, created_by, updated_by) VALUES (?, ?, 'ACTUAL', ?, ?, ?, 1, ?, ?, ?, ?, 0, ?, ?)");
        foreach ([
            [1, '[DEMO] Robotics Kits', 'Materials', 'Sensor and motor kits',     '7200.00', '7200.00', 'RoboParts BD', date('Y-m-d', strtotime('-12 days'))],
            [2, '[DEMO] Refreshments',  'Food',      'Workshop snacks & drinks',  '4000.00', '4000.00', 'Campus Bites', date('Y-m-d', strtotime('-10 days'))],
        ] as [$no, $t, $cat, $desc, $uc, $amt, $ven, $dt]) {
            $ex->bind_param('iisssssssii', $bWorkshop, $no, $t, $cat, $desc, $uc, $amt, $ven, $dt, $alexId, $alexId);
            $ex->execute();
        }
        $ex->close();
    }

    // 5. Resources & Bookings (F7)
    $resStmt = $conn->prepare('INSERT IGNORE INTO Resource (resource_name, category, description, total_quantity, is_active) VALUES (?, ?, ?, ?, 1)');
    foreach ([
        ['[DEMO] Projector',    'Audio/Visual', 'Full HD classroom/auditorium projector.', 5],
        ['[DEMO] Sound System', 'Audio/Visual', 'Amplifier and dual speaker setup.',       2],
        ['[DEMO] Microphone',   'Audio/Visual', 'Wireless handheld microphone.',           10],
        ['[DEMO] Event Booth',  'Booth',        'Portable canopy event booth.',            3],
    ] as [$rn, $rc, $rd, $rq]) {
        $resStmt->bind_param('sssi', $rn, $rc, $rd, $rq);
        $resStmt->execute();
    }
    $resStmt->close();

    $projId = find_id($conn, 'SELECT resource_id FROM Resource WHERE resource_name = ?', 's', '[DEMO] Projector');
    $sndId  = find_id($conn, 'SELECT resource_id FROM Resource WHERE resource_name = ?', 's', '[DEMO] Sound System');

    if ((int) find_id($conn, 'SELECT COUNT(*) FROM Event_Resource WHERE event_id = ?', 'i', $evIds['[DEMO] RoboFest 2026']) === 0) {
        $rfDate = date('Y-m-d', strtotime('+14 days'));
        $bk = $conn->prepare('INSERT INTO Event_Resource (event_id, resource_id, requested_by, requested_quantity, start_datetime, end_datetime, notes, status, reviewed_by, reviewed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, IF(? IS NULL, NULL, NOW()))');
        $s1 = $rfDate . ' 10:00:00'; $e1 = $rfDate . ' 17:00:00';
        $n1 = '[DEMO] Main hall projection.'; $st1 = 'Approved'; $q1 = 3;
        $bk->bind_param('iiiissssii', $evIds['[DEMO] RoboFest 2026'], $projId, $alexId, $q1, $s1, $e1, $n1, $st1, $ocaId, $ocaId);
        $bk->execute();

        $n2 = '[DEMO] Main stage audio.'; $st2 = 'Pending'; $q2 = 1; $nullRev = null;
        $bk->bind_param('iiiissssii', $evIds['[DEMO] RoboFest 2026'], $sndId, $alexId, $q2, $s1, $e1, $n2, $st2, $nullRev, $nullRev);
        $bk->execute();
        $bk->close();
    }

    // 6. Sponsors & Many-to-Many Links (F4)
    $sp1 = find_id($conn, 'SELECT sponsor_id FROM Sponsor WHERE sponsor_name = ? AND club_id = ?', 'si', '[DEMO] TechSpark BD', $roboticsId);
    if ($sp1 === null) {
        $st = $conn->prepare('INSERT INTO Sponsor (club_id, sponsor_name, contact_person, contact_email, contact_phone, website_url, sponsorship_coverage, notes, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $sn = '[DEMO] TechSpark BD'; $cp = 'Rafiul Islam'; $ce = 'rafiul@techspark.example'; $ph = '+880 1700-000001'; $wu = 'https://techspark.example'; $cov = 'Hardware kits, trophies, and stage banners (non-cash + prize support).'; $nt = 'Logo on event banner.';
        $st->bind_param('isssssssii', $roboticsId, $sn, $cp, $ce, $ph, $wu, $cov, $nt, $alexId, $alexId);
        $st->execute();
        $sp1 = (int) $conn->insert_id;
        $st->close();
    }
    $sp2 = find_id($conn, 'SELECT sponsor_id FROM Sponsor WHERE sponsor_name = ? AND club_id = ?', 'si', '[DEMO] Campus Bites', $roboticsId);
    if ($sp2 === null) {
        $st = $conn->prepare('INSERT INTO Sponsor (club_id, sponsor_name, contact_person, contact_email, contact_phone, website_url, sponsorship_coverage, notes, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $sn = '[DEMO] Campus Bites'; $cp = 'Maya Chowdhury'; $ce = 'maya@campusbites.example'; $ph = '+880 1700-000002'; $wu = null; $cov = 'Discounted catering and bottled water for volunteers.'; $nt = 'Booth near main entrance.';
        $st->bind_param('isssssssii', $roboticsId, $sn, $cp, $ce, $ph, $wu, $cov, $nt, $alexId, $alexId);
        $st->execute();
        $sp2 = (int) $conn->insert_id;
        $st->close();
    }
    $es = $conn->prepare('INSERT IGNORE INTO Event_Sponsor (event_id, sponsor_id, linked_by) VALUES (?, ?, ?)');
    foreach ([
        [$evIds['[DEMO] RoboFest 2026'], $sp1],
        [$evIds['[DEMO] Line Follower Workshop'], $sp1],
        [$evIds['[DEMO] RoboFest 2026'], $sp2],
    ] as [$eid, $sid]) {
        $es->bind_param('iii', $eid, $sid, $alexId);
        $es->execute();
    }
    $es->close();

    // 7. Attendance (F6) — Alex=2, Nadia=1, Tariq=0
    $at = $conn->prepare('INSERT IGNORE INTO Attendance (event_id, person_id, marked_by) VALUES (?, ?, ?)');
    foreach ([
        [$evIds['[DEMO] Embedded Systems Seminar'], $alexId],
        [$evIds['[DEMO] Line Follower Workshop'],   $alexId],
        [$evIds['[DEMO] Line Follower Workshop'],   $nadiaId],
    ] as [$eid, $pid]) {
        $at->bind_param('iii', $eid, $pid, $alexId);
        $at->execute();
    }
    $at->close();

    // 8. Post-Event Reports (F5)
    $rp = $conn->prepare('INSERT IGNORE INTO Post_Event_Report (event_id, club_id, submitted_by, report_title, written_report, outcomes_achievements, attendance_info, challenges_encountered, additional_comments, status, oca_comments, reviewed_by, submitted_at, reviewed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), IF(? IS NULL, NULL, NOW()))');
    if (find_id($conn, 'SELECT report_id FROM Post_Event_Report WHERE event_id = ?', 'i', $evIds['[DEMO] Embedded Systems Seminar']) === null) {
        $t = '[DEMO] Embedded Systems Seminar Report';
        $wr = 'Guest engineers demonstrated microcontroller programming and live Q&A.';
        $oa = 'Over 110 students learned PCB basics and sensor interfacing.';
        $ai = '112 attendees';
        $ch = 'Projector adapter needed quick swap before session.';
        $ac = 'Slides shared with attendees.';
        $st = 'Accepted'; $oc = 'Well-documented seminar report.';
        $rp->bind_param('iiissssssssii', $evIds['[DEMO] Embedded Systems Seminar'], $roboticsId, $alexId, $t, $wr, $oa, $ai, $ch, $ac, $st, $oc, $ocaId, $ocaId);
        $rp->execute();
    }
    if (find_id($conn, 'SELECT report_id FROM Post_Event_Report WHERE event_id = ?', 'i', $evIds['[DEMO] Line Follower Workshop']) === null) {
        $t = '[DEMO] Line Follower Workshop Report';
        $wr = 'Hands-on robot assembly across 12 student teams.';
        $oa = '10 of 12 teams completed working line followers.';
        $ai = '54 participants';
        $ch = 'Two spare IR sensors failed and were replaced.';
        $ac = 'Ready for OCA review.';
        $st = 'Submitted'; $oc = null; $nullRev = null;
        $rp->bind_param('iiissssssssii', $evIds['[DEMO] Line Follower Workshop'], $roboticsId, $alexId, $t, $wr, $oa, $ai, $ch, $ac, $st, $oc, $nullRev, $nullRev);
        $rp->execute();
    }
    $rp->close();

    // 9. Executive Panel History (F9) — Past term + Current term
    $ph = $conn->prepare('INSERT IGNORE INTO Panel_History (club_id, person_id, role_title, term_label, term_start, term_end, is_active, notes, recorded_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?)');
    $curStart = date('Y-m-d', strtotime('-60 days'));
    $curEnd   = date('Y-m-d', strtotime('+120 days'));
    $oldStart = date('Y-m-d', strtotime('-240 days'));
    $oldEnd   = date('Y-m-d', strtotime('-61 days'));

    foreach ([
        [$roboticsId, $tariqId, 'President',         'Fall 2025 (DEMO)',   $oldStart, $oldEnd, '[DEMO] Previous term president.'],
        [$roboticsId, $alexId,  'President',         'Spring 2026 (DEMO)', $curStart, $curEnd, '[DEMO] Current term president.'],
        [$roboticsId, $nadiaId, 'General Secretary', 'Spring 2026 (DEMO)', $curStart, $curEnd, '[DEMO] Current general secretary.'],
        [$roboticsId, $tariqId, 'Treasurer',         'Spring 2026 (DEMO)', $curStart, $curEnd, '[DEMO] Current treasurer.'],
        [$culturalId, $saraId,  'President',         'Spring 2026 (DEMO)', $curStart, $curEnd, '[DEMO] Cultural Club president.'],
    ] as [$cid, $pid, $rt, $tl, $ts, $te, $nt]) {
        $ph->bind_param('iisssssii', $cid, $pid, $rt, $tl, $ts, $te, $nt, $ocaId, $ocaId);
        $ph->execute();
    }
    $ph->close();

    $conn->commit();
    echo "Demo seed complete!\n";
    echo "Local demo login accounts:\n";
    echo "  - Robotics Club Member: robotics_member / club123\n";
    echo "  - Robotics Member 2:    robotics_member2 / club123\n";
    echo "  - Robotics Member 3:    robotics_member3 / club123\n";
    echo "  - Cultural Club Member: cultural_member / club123\n";
    echo "  - OCA Staff:            oca_admin / oca123\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Demo seed failed: " . $e->getMessage() . "\n");
    exit(1);
}
