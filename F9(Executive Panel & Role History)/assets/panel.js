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

  // Dynamic club member loader on oca_panel_form.php
  const form = document.getElementById('panelAppointmentForm');
  const clubSel = document.getElementById('club_id');
  const memberSel = document.getElementById('person_id');
  if (!form || !clubSel || !memberSel) return;

  clubSel.addEventListener('change', async () => {
    const cid = clubSel.value;
    memberSel.innerHTML = '';
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = cid ? 'Loading members...' : '-- Select Member --';
    memberSel.appendChild(placeholder);

    if (!cid) return;

    try {
      const res = await fetch('api_club_members.php?club_id=' + encodeURIComponent(cid), {
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      memberSel.innerHTML = '';
      const defOpt = document.createElement('option');
      defOpt.value = '';
      if (!res.ok || !data || !data.ok) {
        defOpt.textContent = 'Could not load members';
        memberSel.appendChild(defOpt);
        return;
      }
      defOpt.textContent = data.members.length ? '-- Select Member --' : 'No CLUB_MEMBER accounts in this club';
      memberSel.appendChild(defOpt);
      data.members.forEach((m) => {
        const opt = document.createElement('option');
        opt.value = String(m.person_id);
        opt.textContent = `${m.full_name} (${m.username})`;
        memberSel.appendChild(opt);
      });
    } catch (_err) {
      memberSel.innerHTML = '';
      const errOpt = document.createElement('option');
      errOpt.value = '';
      errOpt.textContent = 'Network error loading members';
      memberSel.appendChild(errOpt);
    }
  });
})();
