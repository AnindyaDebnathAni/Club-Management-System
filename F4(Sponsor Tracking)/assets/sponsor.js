(function () {
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    const isForm = el.tagName === 'FORM';
    el.addEventListener(isForm ? 'submit' : 'click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  const selectAllBtn = document.getElementById('selectAllEventsBtn');
  const clearAllBtn = document.getElementById('clearAllEventsBtn');
  if (selectAllBtn) {
    selectAllBtn.addEventListener('click', () => {
      document.querySelectorAll('.event-cb').forEach((cb) => { cb.checked = true; });
    });
  }
  if (clearAllBtn) {
    clearAllBtn.addEventListener('click', () => {
      document.querySelectorAll('.event-cb').forEach((cb) => { cb.checked = false; });
    });
  }
})();
