<?php
declare(strict_types=1);
require_once __DIR__ . '/budget_guard.php';
budget_require_page_login();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Approved Events for Budget Requests</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
  <style>
    .wrap { max-width: 1200px; margin: 26px auto; padding: 0 24px 48px; }
    .notice { padding: 12px 16px; border: 1px solid #cbd5e1; border-radius: 10px; margin-bottom: 16px; background: #fff; font-size: 0.9rem; }
    .notice.error { border-color: #fecdd3; background: #fff1f2; color: #9f1239; }
    .wrap > table { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(15,23,42,.05); margin-top: 14px; }
    .btn.primary { background: linear-gradient(180deg, #5b54f0 0%, #4f46e5 100%); border-color: #4338ca; color: #fff; }
  </style>
</head>
<body>
  <?php budget_render_nav('approved'); ?>
  <main class="wrap">
    <h1>Approved Events (Eligible for Budget Requests)</h1>
    <div id="notice" class="notice" style="display:none;"></div>

    <table>
      <thead>
        <tr>
          <th>Event Title</th>
          <th>Event Date</th>
          <th>Event Status</th>
          <th>Budget Status</th>
          <th>Requested Amount</th>
          <th>Approved Amount</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="eventsBody">
        <tr><td colspan="7">Loading...</td></tr>
      </tbody>
    </table>
  </main>

  <script>
    const noticeEl = document.getElementById('notice');
    const eventsBody = document.getElementById('eventsBody');

    function showError(msg) {
      noticeEl.textContent = msg;
      noticeEl.className = 'notice error';
      noticeEl.style.display = 'block';
    }

    function fmtMoney(val) {
      if (val === null || val === undefined || val === '') return '-';
      const n = Number(val);
      return Number.isFinite(n) ? n.toFixed(2) : String(val);
    }

    async function loadApprovedEvents() {
      const res = await fetch('budget.php?action=approved_events');
      const data = await res.json().catch(() => null);

      if (!res.ok || !data || !data.ok) {
        eventsBody.innerHTML = '<tr><td colspan="7">Unable to load approved events.</td></tr>';
        showError(data?.error || 'Could not load approved events for your club.');
        return;
      }

      const events = data.events || [];
      if (!events.length) {
        eventsBody.innerHTML = '<tr><td colspan="7">No OCA-approved events found for your club yet.</td></tr>';
        return;
      }

      eventsBody.innerHTML = '';
      events.forEach((ev) => {
        const tr = document.createElement('tr');
        for (let i = 0; i < 7; i++) tr.appendChild(document.createElement('td'));

        tr.children[0].textContent = ev.title || `Event #${ev.event_id}`;
        tr.children[1].textContent = ev.event_date || '-';
        tr.children[2].textContent = ev.status || '-';
        tr.children[3].textContent = ev.budget_status || 'Not Started';
        tr.children[4].textContent = fmtMoney(ev.requested_amount);
        tr.children[5].textContent = fmtMoney(ev.allocated_amount);

        const actionsTd = tr.children[6];
        const eventId = encodeURIComponent(ev.event_id);

        if (!ev.budget_id) {
          const startLink = document.createElement('a');
          startLink.className = 'btn primary';
          startLink.href = `budget_form.php?event_id=${eventId}`;
          startLink.textContent = 'Start Budget Request';
          actionsTd.appendChild(startLink);
        } else {
          const budgetId = encodeURIComponent(ev.budget_id);
          if (ev.budget_status === 'Draft' || ev.budget_status === 'Changes Requested') {
            const editLink = document.createElement('a');
            editLink.className = 'btn primary';
            editLink.href = `budget_form.php?event_id=${eventId}&budget_id=${budgetId}`;
            editLink.textContent = ev.budget_status === 'Changes Requested' ? 'Edit & Resubmit' : 'Continue Draft';
            actionsTd.appendChild(editLink);
          }
          const viewLink = document.createElement('a');
          viewLink.className = 'btn';
          viewLink.href = `club_request.php?budget_id=${budgetId}`;
          viewLink.textContent = 'View Status';
          actionsTd.appendChild(viewLink);
        }

        eventsBody.appendChild(tr);
      });
    }

    loadApprovedEvents();
  </script>
</body>
</html>