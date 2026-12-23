(function () {
  // Confirmation dialogs for state-changing buttons/forms
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    const isForm = el.tagName === 'FORM';
    el.addEventListener(isForm ? 'submit' : 'click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Auto-fill start/end times on available_resources.php when selecting an event
  const filterEventSelect = document.getElementById('filter_event_id');
  const filterStart = document.getElementById('filter_start');
  const filterEnd = document.getElementById('filter_end');
  if (filterEventSelect && filterStart && filterEnd) {
    filterEventSelect.addEventListener('change', () => {
      const opt = filterEventSelect.options[filterEventSelect.selectedIndex];
      if (opt && opt.dataset.start && opt.dataset.end) {
        filterStart.value = opt.dataset.start;
        filterEnd.value = opt.dataset.end;
      }
    });
  }

  // Request Resource form helpers (live availability + review summary)
  const reqForm = document.getElementById('requestResourceForm');
  if (!reqForm) return;

  const eventSel = document.getElementById('event_id');
  const resourceSel = document.getElementById('resource_id');
  const qtyInput = document.getElementById('requested_quantity');
  const startInput = document.getElementById('start_datetime');
  const endInput = document.getElementById('end_datetime');
  const notesInput = document.getElementById('notes');
  const availBox = document.getElementById('liveAvailabilityBox');
  const reviewBtn = document.getElementById('reviewBeforeSubmitBtn');
  const reviewPanel = document.getElementById('bookingReviewPanel');
  const editBackBtn = document.getElementById('editBackBtn');

  let lastAvail = null;

  function setAvailMessage(text, kind) {
    if (!availBox) return;
    availBox.className = 'alert ' + kind;
    availBox.textContent = text;
    availBox.style.display = 'block';
  }

  async function refreshAvailability() {
    lastAvail = null;
    const rid = resourceSel.value;
    const startVal = startInput.value;
    const endVal = endInput.value;

    if (!rid || !startVal || !endVal) {
      if (availBox) availBox.style.display = 'none';
      return;
    }

    if (endVal <= startVal) {
      setAvailMessage('End date/time must be later than start date/time.', 'alert-error');
      return;
    }

    const url = 'api_availability.php?resource_id=' + encodeURIComponent(rid)
      + '&start=' + encodeURIComponent(startVal)
      + '&end=' + encodeURIComponent(endVal);

    try {
      const res = await fetch(url, { credentials: 'same-origin' });
      const data = await res.json().catch(() => null);
      if (!res.ok || !data || !data.ok) {
        setAvailMessage((data && data.error) ? data.error : 'Could not check availability.', 'alert-error');
        return;
      }
      lastAvail = data;
      const reqQty = parseInt(qtyInput.value, 10) || 0;
      if (!data.is_active) {
        setAvailMessage(`${data.resource_name} is currently INACTIVE and cannot be booked.`, 'alert-error');
      } else if (reqQty > data.available) {
        setAvailMessage(
          `Insufficient units for this period: Total ${data.total} | Approved ${data.approved_qty} | Pending holds ${data.pending_qty} | Available ${data.available} | You requested ${reqQty}.`,
          'alert-error'
        );
      } else {
        setAvailMessage(
          `Available for selected period: ${data.available} of ${data.total} unit(s) (Approved: ${data.approved_qty}, Pending temporary holds: ${data.pending_qty}). Final check is enforced securely on submit.`,
          'alert-success'
        );
      }
    } catch (_err) {
      setAvailMessage('Network error while checking availability. Availability will still be verified by the server when you submit.', 'alert-warning');
    }
  }

  if (eventSel) {
    eventSel.addEventListener('change', () => {
      const opt = eventSel.options[eventSel.selectedIndex];
      if (opt && opt.dataset.start && opt.dataset.end) {
        startInput.value = opt.dataset.start;
        endInput.value = opt.dataset.end;
      }
      refreshAvailability();
    });
  }

  [resourceSel, qtyInput, startInput, endInput].forEach((el) => {
    if (el) {
      el.addEventListener('change', refreshAvailability);
      el.addEventListener('input', () => {
        if (el === qtyInput && lastAvail) refreshAvailability();
      });
    }
  });

  if (reviewBtn && reviewPanel) {
    reviewBtn.addEventListener('click', () => {
      if (!reqForm.reportValidity()) return;

      if (endInput.value <= startInput.value) {
        setAvailMessage('End date/time must be later than start date/time.', 'alert-error');
        return;
      }

      const evText = eventSel.options[eventSel.selectedIndex]?.textContent?.trim() || '-';
      const resText = resourceSel.options[resourceSel.selectedIndex]?.textContent?.trim() || '-';

      document.getElementById('revEvent').textContent = evText;
      document.getElementById('revResource').textContent = resText;
      document.getElementById('revQty').textContent = qtyInput.value;
      document.getElementById('revPeriod').textContent = `${startInput.value.replace('T', ' ')} to ${endInput.value.replace('T', ' ')}`;
      document.getElementById('revNotes').textContent = (notesInput?.value || '').trim() || 'None';

      reviewPanel.style.display = 'block';
      reviewPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
  }

  if (editBackBtn && reviewPanel) {
    editBackBtn.addEventListener('click', () => {
      reviewPanel.style.display = 'none';
    });
  }

  if (resourceSel?.value && startInput?.value && endInput?.value) {
    refreshAvailability();
  }
})();
