<?php
declare(strict_types=1);
require_once __DIR__ . '/budget_guard.php';
budget_require_page_login();
$csrfToken = budget_csrf_token();
$eventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;
$budgetId = isset($_GET['budget_id']) ? (int) $_GET['budget_id'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Budget Request Form</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
  <style>
    .budget-wrap { max-width: 1120px; margin: 26px auto; padding: 0 24px 48px; }
    .event-box, .notice { padding: 14px 18px; border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 16px; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.04); }
    .notice.error { border-color: #fecdd3; background: #fff1f2; color: #9f1239; }
    .notice.ok { border-color: #a7f3d0; background: #ecfdf5; color: #065f46; }
    #budgetForm { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 24px; box-shadow: 0 1px 3px rgba(15,23,42,.05); }
    #budgetForm table { border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; margin-top: 10px; }
    .actions { display: flex; gap: 10px; margin-top: 16px; flex-wrap: wrap; }
    .actions button { padding: 8.5px 15px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-weight: 600; font-size: 0.86rem; cursor: pointer; font-family: inherit; }
    .actions button[type="submit"], .actions button.primary { background: linear-gradient(180deg, #5b54f0 0%, #4f46e5 100%); border-color: #4338ca; color: #fff; }
    .total-row { font-weight: 700; margin-top: 14px; font-size: 1.05rem; color: #0f172a; font-variant-numeric: tabular-nums; }
  </style>
</head>
<body>
  <?php budget_render_nav(''); ?>
  <main class="budget-wrap">
    <h1>Budget Request Form</h1>
    <div id="notice" class="notice" style="display:none;"></div>

    <section id="eventSummary" class="event-box">
      <strong>Approved Event:</strong> <span id="eventTitle">Loading...</span><br>
      <small>Date: <span id="eventDate">-</span> | Status: <span id="eventStatus">-</span> | Request Status: <span id="budgetStatus">New</span></small>
    </section>

    <form id="budgetForm" novalidate>
      <input type="hidden" id="eventId" value="<?php echo $eventId; ?>">
      <input type="hidden" id="budgetId" value="<?php echo $budgetId; ?>">

      <label for="justification"><strong>Why is funding needed? (Required)</strong></label>
      <textarea id="justification" rows="4" maxlength="2000" required placeholder="Explain the purpose of the funds and any key notes or conditions."></textarea>

      <h2 style="margin-top:20px;">Itemised Expenses</h2>
      <table>
        <thead>
          <tr>
            <th>Category</th>
            <th>Item Description (Required)</th>
            <th>Qty (Required)</th>
            <th>Unit Cost (Required)</th>
            <th>Date</th>
            <th>Line Total</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody id="expenseRows"></tbody>
      </table>

      <div class="actions">
        <button type="button" id="addRowBtn">+ Add Expense Item</button>
      </div>

      <div class="total-row">
        Estimated Requested Total: <span id="grandTotal">0.00</span>
      </div>

      <div class="actions">
        <button type="submit" data-intent="DRAFT">Save Draft</button>
        <button type="submit" data-intent="SUBMIT">Submit Request</button>
      </div>
    </form>
  </main>

  <script>
    const noticeEl = document.getElementById('notice');
    const tbody = document.getElementById('expenseRows');
    const grandTotalEl = document.getElementById('grandTotal');
    const form = document.getElementById('budgetForm');
    const csrfToken = <?php echo json_encode($csrfToken); ?>;
    let submitIntent = 'DRAFT';

    function showNotice(msg, type = '') {
      noticeEl.textContent = msg;
      noticeEl.className = 'notice ' + type;
      noticeEl.style.display = 'block';
    }

    function fmt(num) {
      return (Number.isFinite(num) ? num : 0).toFixed(2);
    }

    function recalcTotals() {
      let total = 0;
      tbody.querySelectorAll('tr').forEach((tr) => {
        const qty = parseInt(tr.querySelector('.exp-qty').value, 10);
        const unit = parseFloat(tr.querySelector('.exp-unit').value);
        const line = (qty > 0 && unit >= 0) ? qty * unit : 0;
        tr.querySelector('.line-total').textContent = fmt(line);
        total += line;
      });
      grandTotalEl.textContent = fmt(total);
    }

    function addExpenseRow(data = {}) {
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td><input type="text" class="exp-cat" maxlength="100" value="${data.category ? escapeAttr(data.category) : 'General'}"></td>
        <td><input type="text" class="exp-desc" maxlength="255" required value="${data.description ? escapeAttr(data.description) : ''}" placeholder="e.g. Sound system rental"></td>
        <td><input type="number" class="exp-qty" min="1" step="1" required value="${data.quantity ?? 1}"></td>
        <td><input type="number" class="exp-unit" min="0" step="0.01" required value="${data.unit_cost ?? '0.00'}"></td>
        <td><input type="date" class="exp-date" value="${data.expense_date ?? ''}"></td>
        <td class="line-total">0.00</td>
        <td><button type="button" class="remove-row">Remove</button></td>
      `;
      tr.querySelectorAll('input').forEach((inp) => inp.addEventListener('input', recalcTotals));
      tr.querySelector('.remove-row').addEventListener('click', () => {
        if (tbody.children.length > 1) {
          tr.remove();
          recalcTotals();
        } else {
          showNotice('At least one expense row is required.', 'error');
        }
      });
      tbody.appendChild(tr);
      recalcTotals();
    }

    function escapeAttr(str) {
      return String(str).replace(/[&<>"']/g, (m) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
      }[m]));
    }

    async function loadContext() {
      const eventId = parseInt(document.getElementById('eventId').value, 10);
      const budgetId = parseInt(document.getElementById('budgetId').value, 10);
      if (!eventId) {
        showNotice('Open this form from an approved event (missing event_id).', 'error');
        form.style.display = 'none';
        return;
      }

      const evRes = await fetch('budget.php?action=approved_events');
      const evData = await evRes.json().catch(() => null);
      if (!evRes.ok || !evData || !evData.ok) {
        showNotice(evData?.error || 'Could not verify approved event.', 'error');
        form.style.display = 'none';
        return;
      }

      const ev = (evData.events || []).find((item) => Number(item.event_id) === eventId);
      if (!ev) {
        showNotice('This event is not approved for your club or does not exist.', 'error');
        form.style.display = 'none';
        return;
      }

      document.getElementById('eventTitle').textContent = ev.title;
      document.getElementById('eventDate').textContent = ev.event_date || '-';
      document.getElementById('eventStatus').textContent = ev.status;

      const existingId = budgetId || Number(ev.budget_id || 0);
      if (existingId > 0) {
        const detRes = await fetch('budget.php?action=detail&budget_id=' + encodeURIComponent(existingId));
        const detData = await detRes.json().catch(() => null);
        if (detRes.ok && detData && detData.ok && detData.request) {
          document.getElementById('budgetId').value = detData.request.budget_id;
          document.getElementById('budgetStatus').textContent = detData.request.status;
          document.getElementById('justification').value = detData.request.justification || '';
          tbody.innerHTML = '';
          (detData.expenses || []).forEach((exp) => addExpenseRow(exp));
          if (!tbody.children.length) addExpenseRow();
          if (detData.request.status !== 'Draft' && detData.request.status !== 'Changes Requested') {
            showNotice(`This request is currently "${detData.request.status}" and is locked for editing. View it in My Club Requests.`, 'error');
            form.querySelectorAll('button[type="submit"], #addRowBtn').forEach((btn) => { btn.disabled = true; });
          }
          return;
        }
      }
      addExpenseRow();
    }

    document.getElementById('addRowBtn').addEventListener('click', () => addExpenseRow());
    form.querySelectorAll('button[type="submit"]').forEach((btn) => {
      btn.addEventListener('click', () => { submitIntent = btn.dataset.intent || 'DRAFT'; });
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const expenses = Array.from(tbody.querySelectorAll('tr')).map((tr) => ({
        category: tr.querySelector('.exp-cat').value.trim(),
        description: tr.querySelector('.exp-desc').value.trim(),
        quantity: parseInt(tr.querySelector('.exp-qty').value, 10),
        unit_cost: tr.querySelector('.exp-unit').value,
        expense_date: tr.querySelector('.exp-date').value,
      }));

      const payload = {
        intent: submitIntent,
        event_id: parseInt(document.getElementById('eventId').value, 10),
        budget_id: parseInt(document.getElementById('budgetId').value, 10) || 0,
        justification: document.getElementById('justification').value.trim(),
        expenses,
      };

      const res = await fetch('budget.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify(payload),
      });
      const data = await res.json().catch(() => null);
      if (!res.ok || !data || !data.ok) {
        showNotice(data?.error || 'Could not save budget request.', 'error');
        return;
      }
      document.getElementById('budgetId').value = data.budget_id;
      document.getElementById('budgetStatus').textContent = data.status;
      showNotice(`Saved (${data.status}). Server-calculated requested total: ${data.requested_amount}`, 'ok');
    });

    loadContext();
  </script>
</body>
</html>