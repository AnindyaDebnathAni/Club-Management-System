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
  <style>
    .wrap { max-width: 1000px; margin: 24px auto; font-family: system-ui, sans-serif; }
    .notice { padding: 12px 16px; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 16px; background: #f8fafc; }
    .notice.error { border-color: #dc2626; background: #fef2f2; color: #991b1b; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #cbd5e1; padding: 8px; text-align: left; vertical-align: top; }
    .btn { display: inline-block; padding: 6px 12px; border: 1px solid #334155; border-radius: 4px; text-decoration: none; color: #0f172a; background: #f1f5f9; margin-right: 6px; }
    .btn.primary { background: #0f172a; color: #ffffff; }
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