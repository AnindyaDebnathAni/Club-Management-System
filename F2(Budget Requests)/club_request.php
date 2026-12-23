<?php
declare(strict_types=1);
require_once __DIR__ . '/budget_guard.php';
budget_require_page_login();
$initialBudgetId = isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Club Budget Requests</title>
  <style>
    .wrap { max-width: 1000px; margin: 24px auto; font-family: system-ui, sans-serif; }
    .notice { padding: 12px 16px; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 16px; background: #f8fafc; }
    .notice.error { border-color: #dc2626; background: #fef2f2; color: #991b1b; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #cbd5e1; padding: 8px; text-align: left; vertical-align: top; }
    .card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 16px; margin-top: 20px; background: #ffffff; }
    .meta-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .meta-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px; }
    .btn { display: inline-block; padding: 6px 12px; border: 1px solid #334155; border-radius: 4px; text-decoration: none; color: #0f172a; background: #f1f5f9; cursor: pointer; }
    .alert-changes { border-left: 4px solid #d97706; background: #fffbeb; padding: 10px 12px; margin: 12px 0; }
  </style>
</head>
<body>
  <?php budget_render_nav('club_request'); ?>
  <main class="wrap">
    <h1>My Club Budget Requests</h1>
    <div id="notice" class="notice" style="display:none;"></div>

    <section>
      <h2>Submitted & Draft Requests</h2>
      <table>
        <thead>
          <tr>
            <th>Event</th>
            <th>Submitted</th>
            <th>Requested Amount</th>
            <th>Approved Amount</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody id="requestsBody">
          <tr><td colspan="6">Loading...</td></tr>
        </tbody>
      </table>
    </section>

    <section id="detailCard" class="card" style="display:none;">
      <h2>Budget Request Details</h2>
      <div id="changesBanner" class="alert-changes" style="display:none;"></div>

      <div class="meta-grid">
        <div class="meta-box"><strong>Event</strong><div id="dEvent">-</div></div>
        <div class="meta-box"><strong>Status</strong><div id="dStatus">-</div></div>
        <div class="meta-box"><strong>Requested Amount</strong><div id="dRequested">-</div></div>
        <div class="meta-box"><strong>Approved Amount</strong><div id="dApproved">-</div></div>
        <div class="meta-box"><strong>Submitted At</strong><div id="dSubmitted">-</div></div>
        <div class="meta-box"><strong>Reviewed At</strong><div id="dReviewed">-</div></div>
        <div class="meta-box"><strong>Last Updated</strong><div id="dUpdated">-</div></div>
      </div>

      <p><strong>Why Funds Are Needed:</strong></p>
      <p id="dJustification">-</p>

      <p><strong>OCA Comments / Conditions:</strong></p>
      <p id="dNotes">-</p>

      <h3>Itemised Expenses</h3>
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Category</th>
            <th>Description</th>
            <th>Qty</th>
            <th>Unit Cost</th>
            <th>Line Total</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody id="dExpenses"></tbody>
      </table>

      <h3>Status & Decision History</h3>
      <table>
        <thead>
          <tr>
            <th>When</th>
            <th>Role</th>
            <th>Action</th>
            <th>Status Change</th>
            <th>Requested Snapshot</th>
            <th>Approved Snapshot</th>
            <th>Comment</th>
          </tr>
        </thead>
        <tbody id="dHistory"></tbody>
      </table>

      <div style="margin-top:14px;">
        <a id="editResubmitLink" class="btn" href="#" style="display:none;">Edit & Resubmit Request</a>
      </div>
    </section>
  </main>

  <script>
    const noticeEl = document.getElementById('notice');
    const requestsBody = document.getElementById('requestsBody');
    const detailCard = document.getElementById('detailCard');
    const initialBudgetId = <?php echo $initialBudgetId; ?>;

    function showError(msg) {
      noticeEl.textContent = msg;
      noticeEl.className = 'notice error';
      noticeEl.style.display = 'block';
    }

    function fmtMoney(val) {
      if (val === null || val === undefined || val === '') return 'Not yet decided';
      const n = Number(val);
      return Number.isFinite(n) ? n.toFixed(2) : String(val);
    }

    function fmtDate(val) {
      return val ? String(val) : '-';
    }

    function setText(id, val) {
      document.getElementById(id).textContent = val;
    }

    async function loadList() {
      const res = await fetch('budget.php?action=list');
      const data = await res.json().catch(() => null);
      if (!res.ok || !data || !data.ok) {
        requestsBody.innerHTML = '<tr><td colspan="6">Unable to load requests.</td></tr>';
        showError(data?.error || 'Could not load club budget requests.');
        return;
      }

      const rows = data.requests || [];
      if (!rows.length) {
        requestsBody.innerHTML = '<tr><td colspan="6">No budget requests found for your club yet.</td></tr>';
        return;
      }

      requestsBody.innerHTML = '';
      rows.forEach((r) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td></td>
          <td></td>
          <td></td>
          <td></td>
          <td></td>
          <td></td>
        `;
        tr.children[0].textContent = `${r.event_title} (${fmtDate(r.event_date)})`;
        tr.children[1].textContent = fmtDate(r.submitted_at);
        tr.children[2].textContent = fmtMoney(r.requested_amount);
        tr.children[3].textContent = fmtMoney(r.allocated_amount);
        tr.children[4].textContent = r.status;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn';
        btn.textContent = 'View Details';
        btn.addEventListener('click', () => loadDetail(Number(r.budget_id)));
        tr.children[5].appendChild(btn);

        requestsBody.appendChild(tr);
      });
    }

    async function loadDetail(budgetId) {
      if (!budgetId) return;
      const res = await fetch('budget.php?action=detail&budget_id=' + encodeURIComponent(budgetId));
      const data = await res.json().catch(() => null);
      if (!res.ok || !data || !data.ok || !data.request) {
        detailCard.style.display = 'none';
        showError(data?.error || 'Could not open this budget request.');
        return;
      }

      const req = data.request;
      detailCard.style.display = 'block';
      setText('dEvent', `${req.event_title} (${fmtDate(req.event_date)})`);
      setText('dStatus', req.status);
      setText('dRequested', fmtMoney(req.requested_amount));
      setText('dApproved', fmtMoney(req.allocated_amount));
      setText('dSubmitted', fmtDate(req.submitted_at));
      setText('dReviewed', fmtDate(req.reviewed_at));
      setText('dUpdated', fmtDate(req.updated_at));
      setText('dJustification', req.justification || '-');
      setText('dNotes', req.decision_notes || 'No OCA comments recorded yet.');

      const banner = document.getElementById('changesBanner');
      if (req.status === 'Changes Requested') {
        banner.style.display = 'block';
        banner.textContent = 'OCA requested changes: ' + (req.decision_notes || 'Please review the comments and resubmit.');
      } else {
        banner.style.display = 'none';
      }

      const expBody = document.getElementById('dExpenses');
      expBody.innerHTML = '';
      (data.expenses || []).forEach((e) => {
        const tr = document.createElement('tr');
        [e.expense_no, e.category, e.description, e.quantity, fmtMoney(e.unit_cost), fmtMoney(e.amount), fmtDate(e.expense_date)]
          .forEach((val) => {
            const td = document.createElement('td');
            td.textContent = String(val ?? '');
            tr.appendChild(td);
          });
        expBody.appendChild(tr);
      });

      const histBody = document.getElementById('dHistory');
      histBody.innerHTML = '';
      (data.history || []).forEach((h) => {
        const tr = document.createElement('tr');
        const changeText = h.old_status ? `${h.old_status} -> ${h.new_status}` : h.new_status;
        [
          fmtDate(h.created_at),
          h.actor_role,
          h.action_type,
          changeText,
          fmtMoney(h.requested_amount_snapshot),
          fmtMoney(h.allocated_amount_snapshot),
          h.comment || '-'
        ].forEach((val) => {
          const td = document.createElement('td');
          td.textContent = String(val ?? '');
          tr.appendChild(td);
        });
        histBody.appendChild(tr);
      });

      const editLink = document.getElementById('editResubmitLink');
      if (req.status === 'Draft' || req.status === 'Changes Requested') {
        editLink.style.display = 'inline-block';
        editLink.textContent = req.status === 'Changes Requested' ? 'Edit & Resubmit Request' : 'Continue Editing Draft';
        editLink.href = `budget_form.php?event_id=${encodeURIComponent(req.event_id)}&budget_id=${encodeURIComponent(req.budget_id)}`;
      } else {
        editLink.style.display = 'none';
      }
    }

    loadList().then(() => {
      if (initialBudgetId > 0) {
        loadDetail(initialBudgetId);
      }
    });
  </script>
</body>
</html>