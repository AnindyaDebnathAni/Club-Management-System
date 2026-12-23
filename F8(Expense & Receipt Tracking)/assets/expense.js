(function () {
  // Confirmation dialogs for state-changing actions
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    const isForm = el.tagName === 'FORM';
    el.addEventListener(isForm ? 'submit' : 'click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Live financial preview on expense_form.php
  const budgetSel = document.getElementById('budget_id');
  const amountInput = document.getElementById('amount');
  const previewBox = document.getElementById('liveBudgetPreview');
  const receiptInput = document.getElementById('receipt');
  const receiptWarn = document.getElementById('receiptClientWarn');

  const currency = previewBox?.dataset.currency || 'Tk.';
  const isEdit = previewBox?.dataset.isEdit === '1';
  const oldAmount = parseFloat(previewBox?.dataset.oldAmount || '0') || 0;

  function fmt(n) {
    const abs = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return (n < 0 ? '-' : '') + currency + ' ' + abs;
  }

  function updateBudgetPreview() {
    if (!previewBox) return;
    let approved = 0;
    let spent = 0;

    if (budgetSel && budgetSel.tagName === 'SELECT') {
      const opt = budgetSel.options[budgetSel.selectedIndex];
      if (!opt || !opt.value) {
        previewBox.style.display = 'none';
        return;
      }
      approved = parseFloat(opt.dataset.approved || '0') || 0;
      spent = parseFloat(opt.dataset.spent || '0') || 0;
    } else {
      approved = parseFloat(previewBox.dataset.approved || '0') || 0;
      spent = parseFloat(previewBox.dataset.spent || '0') || 0;
    }

    const entered = parseFloat((amountInput?.value || '').replace(/,/g, '')) || 0;
    const projectedSpent = Math.max(0, spent - (isEdit ? oldAmount : 0) + (entered > 0 ? entered : 0));
    const projectedRem = approved - projectedSpent;

    document.getElementById('prevApproved').textContent = fmt(approved);
    document.getElementById('prevSpent').textContent = fmt(spent);
    document.getElementById('prevProjected').textContent = fmt(projectedSpent);
    document.getElementById('prevRemaining').textContent = fmt(projectedRem);

    const warnEl = document.getElementById('prevOverWarn');
    if (warnEl) {
      if (projectedRem < -0.004) {
        warnEl.style.display = 'block';
        warnEl.textContent = 'WARNING: Saving this expense will leave the budget OVERSPENT by ' + fmt(Math.abs(projectedRem)) + '. Actual expenses can still be recorded, and OCA will be flagged.';
      } else {
        warnEl.style.display = 'none';
      }
    }
    previewBox.style.display = 'block';
  }

  if (budgetSel) budgetSel.addEventListener('change', updateBudgetPreview);
  if (amountInput) amountInput.addEventListener('input', updateBudgetPreview);
  if (previewBox) updateBudgetPreview();

  // Client-side receipt pre-check (backend PHP still enforces real MIME checks)
  if (receiptInput && receiptWarn) {
    receiptInput.addEventListener('change', () => {
      receiptWarn.style.display = 'none';
      receiptWarn.textContent = '';
      const f = receiptInput.files?.[0];
      if (!f) return;
      const ext = f.name.includes('.') ? f.name.split('.').pop().toLowerCase() : '';
      if (!['jpg', 'jpeg', 'png', 'pdf'].includes(ext)) {
        receiptWarn.textContent = 'Only JPG, JPEG, PNG, or PDF receipt files are allowed.';
        receiptWarn.style.display = 'block';
        receiptInput.value = '';
        return;
      }
      if (f.size > 5 * 1024 * 1024) {
        receiptWarn.textContent = 'Receipt exceeds the maximum allowed size of 5 MB.';
        receiptWarn.style.display = 'block';
        receiptInput.value = '';
      }
    });
  }
})();
