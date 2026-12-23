<?php
declare(strict_types=1);
require_once __DIR__ . '/budget_guard.php';
budget_require_page_oca();
$csrfToken = budget_csrf_token();
$initialBudgetId = isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>OCA Budget Review</title>
  <style>
    .wrap { max-width: 1100px; margin: 24px auto; font-family: system-ui, sans-serif; }
    .notice { padding: 12px 16px; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 16px; background: #f8fafc; }
    .notice.error { border-color: #dc2626; background: #fef2f2; color: #991b1b; }
    .notice.ok { border-color: #16a34a; background: #f0fdf4; color: #166534; }
    .toolbar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #cbd5e1; padding: 8px; text-align: left; vertical-align: top; }
    .card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 16px; margin-top: 20px; background: #ffffff; }
    .meta-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .meta-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px; }
    .btn { padding: 6px 12px; border: 1px solid #334155; border-radius: 4px; background: #f1f5f9; color: #0f172a; cursor: pointer; }
    .btn.primary { background: #0f172a; color: #ffffff; }
    .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin-top: 12px; }
    input, select, textarea { width: 100%; box-sizing: border-box; padding: 7px 9px; }
  </style>
</head>
<body>
  <?php budget_render_nav('review'); ?>
  <main class="wrap">
    <h1>OCA Budget Requests Review</h1>
    <div id="notice" class="notice" style="display:none;"></div>

    <section class="card">
      <div class="toolbar">
        <label for="statusFilter"><strong>Filter Queue:</strong></label>
        <select id="statusFilter">
          <option value="">Awaiting Review (Submitted / Under Review)</option>
          <option value="ALL">All Submitted Requests</option>
          <option value="Submitted">Submitted</option>
          <option value="Under Review">Under Review</option>
          <option value="Changes Requested">Changes Requested</option>
          <option value="Approved">Approved</option>
          <option value="Partially Approved">Partially Approved</option>
          <option value="Rejected">Rejected</option>
        </select>
        <button type="button" id="refreshBtn" class="btn">Refresh</button>
      </div>

      <table>
        <thead>
          <tr>
            <th>Club</th>
            <th>Event</th>
            <th>Submitted</th>
            <th>Requested Amount</th>
            <th>Approved Amount</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody id="queueBody">
          <tr><td colspan="7">Loading...</td></tr>
        </tbody>
      </table>
    </section>

    <section id="reviewPanel" class="card" style="display:none;">
      <h2>Review Request #<span id="rBudgetId">-</span></h2>

      <div class="meta-grid">
        <div class="meta-box"><strong>Club</strong><div id="rClub">-</div></div>
        <div class="meta-box"><strong>Event</strong><div id="rEvent">-</div></div>
        <div class="meta-box"><strong>Current Status</strong><div id="rStatus">-</div></div>
        <div class="meta-box"><strong>Requested Amount</strong><div id="rRequested">-</div></div>
        <div class="meta-box"><strong>Approved Amount</strong><div id="rApproved">-</div></div>
        <div class="meta-box"><strong>Submitted At</strong><div id="rSubmitted">-</div></div>
        <div class="meta-box"><strong>Reviewed At</strong><div id="rReviewed">-</div></div>
      </div>

      <p><strong>Purpose / Justification:</strong></p>
      <p id="rJustification">-</p>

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
        <tbody id="rExpenses"></tbody>
      </table>

      <form id="decisionForm" style="margin-top:18px;">
        <h3>Record OCA Decision</h3>
        <div class="form-grid">
          <div>
            <label for="decisionSelect"><strong>Decision (Required)</strong></label>
            <select id="decisionSelect" required>
              <option value="UNDER_REVIEW">Mark Under Review</option>
              <option value="APPROVE">Approve Full Requested Amount</option>
              <option value="PARTIAL_APPROVE">Partially Approve (Smaller Amount)</option>
              <option value="REQUEST_CHANGES">Request Changes / More Info</option>
              <option value="REJECT">Reject Request</option>
            </select>
          </div>
          <div id="partialAmountWrap" style="display:none;">
            <label for="approvedAmountInput"><strong>Approved Amount (Must be > 0 and < Requested)</strong></label>
            <input type="number" id="approvedAmountInput" step="0.01" min="0.01" placeholder="e.g. 250.00">
          </div>
        </div>

        <div style="margin-top:12px;">
          <label for="commentInput"><strong>OCA Comments / Conditions (Required for Changes Requested or Reject)</strong></label>
          <textarea id="commentInput" rows="3" maxlength="2000" placeholder="Enter review notes, conditions, or reason for decision."></textarea>
        </div>

        <div style="margin-top:12px;">
          <button type="submit" class="btn primary">Save Decision</button>
        </div>
      </form>

      <h3 style="margin-top:22px;">Decision & Edit History</h3>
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
        <tbody id="rHistory"></tbody>
      </table>
    </section>
  </main>

  <script>
    const noticeEl = document.getElementById('notice');
    const queueBody = document.getElementById('queueBody');
    const statusFilter = document.getElementById('statusFilter');
    const reviewPanel = document.getElementById('reviewPanel');
    const decisionSelect = document.getElementById('decisionSelect');
    const partialWrap = document.getElementById('partialAmountWrap');
    const decisionForm = document.getElementById('decisionForm');
    const initialBudgetId = <?php echo $initialBudgetId; ?>;
    const csrfToken = <?php echo json_encode($csrfToken); ?>;
    let activeBudgetId = 0;
    let activeRequestedAmount = 0;

    function showNotice(msg, type = '') {
      noticeEl.textContent = msg;
      noticeEl.className = 'notice ' + type;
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

    function togglePartialInput() {
      partialWrap.style.display = decisionSelect.value === 'PARTIAL_APPROVE' ? 'block' : 'none';
    }

    async function loadQueue() {
      const status = statusFilter.value;
      const url = 'budget_oca.php?action=queue' + (status ? '&status=' + encodeURIComponent(status) : '');
      const res = await fetch(url);
      const data = await res.json().catch(() => null);

      if (!res.ok || !data || !data.ok) {
        queueBody.innerHTML = '<tr><td colspan="7">Unable to load queue.</td></tr>';
        showNotice(data?.error || 'OCA authorisation required or query failed.', 'error');
        return;
      }

      const rows = data.requests || [];
      if (!rows.length) {
        queueBody.innerHTML = '<tr><td colspan="7">No budget requests match this filter.</td></tr>';
        return;
      }

      queueBody.innerHTML = '';
      rows.forEach((r) => {
        const tr = document.createElement('tr');
        for (let i = 0; i < 7; i++) tr.appendChild(document.createElement('td'));
        tr.children[0].textContent = r.club_name || `Club #${r.event_id}`;
        tr.children[1].textContent = `${r.event_title} (${fmtDate(r.event_date)})`;
        tr.children[2].textContent = fmtDate(r.submitted_at);
        tr.children[3].textContent = fmtMoney(r.requested_amount);
        tr.children[4].textContent = fmtMoney(r.allocated_amount);
        tr.children[5].textContent = r.status;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn';
        btn.textContent = 'Review';
        btn.addEventListener('click', () => loadDetail(Number(r.budget_id)));
        tr.children[6].appendChild(btn);

        queueBody.appendChild(tr);
      });
    }

    async function loadDetail(budgetId) {
      if (!budgetId) return;
      const res = await fetch('budget_oca.php?action=detail&budget_id=' + encodeURIComponent(budgetId));
      const data = await res.json().catch(() => null);
      if (!res.ok || !data || !data.ok || !data.request) {
        reviewPanel.style.display = 'none';
        showNotice(data?.error || 'Could not load request details.', 'error');
        return;
      }

      const req = data.request;
      activeBudgetId = Number(req.budget_id);
      activeRequestedAmount = Number(req.requested_amount || 0);
      reviewPanel.style.display = 'block';

      setText('rBudgetId', String(req.budget_id));
      setText('rClub', req.club_name || `Club #${req.club_id}`);
      setText('rEvent', `${req.event_title} (${fmtDate(req.event_date)})`);
      setText('rStatus', req.status);
      setText('rRequested', fmtMoney(req.requested_amount));
      setText('rApproved', fmtMoney(req.allocated_amount));
      setText('rSubmitted', fmtDate(req.submitted_at));
      setText('rReviewed', fmtDate(req.reviewed_at));
      setText('rJustification', req.justification || '-');
      document.getElementById('commentInput').value = req.decision_notes || '';

      const expBody = document.getElementById('rExpenses');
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

      const histBody = document.getElementById('rHistory');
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
    }

    decisionSelect.addEventListener('change', togglePartialInput);
    document.getElementById('refreshBtn').addEventListener('click', loadQueue);
    statusFilter.addEventListener('change', loadQueue);

    decisionForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!activeBudgetId) {
        showNotice('Select a budget request first.', 'error');
        return;
      }

      const decision = decisionSelect.value;
      const comment = document.getElementById('commentInput').value.trim();
      const payload = {
        budget_id: activeBudgetId,
        decision,
        comment,
      };

      if (decision === 'PARTIAL_APPROVE') {
        const amt = Number(document.getElementById('approvedAmountInput').value);
        if (!Number.isFinite(amt) || amt <= 0 || amt >= activeRequestedAmount) {
          showNotice('Partial approval must be greater than 0.00 and less than the requested amount.', 'error');
          return;
        }
        payload.approved_amount = amt.toFixed(2);
      }

      const res = await fetch('budget_oca.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify(payload),
      });
      const data = await res.json().catch(() => null);
      if (!res.ok || !data || !data.ok) {
        showNotice(data?.error || 'Could not record OCA decision.', 'error');
        return;
      }

      showNotice(
        `Decision saved: ${data.status}. Requested: ${data.requested_amount} | Approved: ${data.allocated_amount ?? 'N/A'}`,
        'ok'
      );
      await loadQueue();
      await loadDetail(activeBudgetId);
    });

    togglePartialInput();
    loadQueue().then(() => {
      if (initialBudgetId > 0) {
        loadDetail(initialBudgetId);
      }
    });
  </script>
</body>
</html>