(function () {
  const form = document.getElementById('attendanceForm');
  const countEl = document.getElementById('selectedCount');
  const selectAllBtn = document.getElementById('selectAllBtn');
  const clearAllBtn = document.getElementById('clearAllBtn');

  function updateCount() {
    if (!countEl) return;
    const checked = document.querySelectorAll('.member-cb:checked').length;
    countEl.textContent = String(checked);
  }

  document.querySelectorAll('.member-cb').forEach((cb) => {
    cb.addEventListener('change', updateCount);
  });

  if (selectAllBtn) {
    selectAllBtn.addEventListener('click', () => {
      document.querySelectorAll('.member-cb').forEach((cb) => { cb.checked = true; });
      updateCount();
    });
  }

  if (clearAllBtn) {
    clearAllBtn.addEventListener('click', () => {
      document.querySelectorAll('.member-cb').forEach((cb) => { cb.checked = false; });
      updateCount();
    });
  }

  if (form) {
    form.addEventListener('submit', (e) => {
      const msg = form.getAttribute('data-confirm') || 'Save attendance?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  }
})();
