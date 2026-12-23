(function () {
  const gridEl = document.getElementById('calendarGrid');
  if (!gridEl) return;

  const headingEl = document.getElementById('monthYearHeading');
  const chipsEl = document.getElementById('summaryChips');
  const noticeEl = document.getElementById('calendarNotice');
  const loadingEl = document.getElementById('calendarLoading');
  const clashPanelEl = document.getElementById('clashSummaryPanel');
  const emptyEl = document.getElementById('emptyStateBox');

  const prevBtn = document.getElementById('prevMonthBtn');
  const todayBtn = document.getElementById('todayBtn');
  const nextBtn = document.getElementById('nextMonthBtn');

  const modalBackdrop = document.getElementById('eventModalBackdrop');
  const modalTitle = document.getElementById('modalTitle');
  const modalBody = document.getElementById('modalBody');
  const modalFullLink = document.getElementById('modalFullPageLink');
  const modalCloseBtn = document.getElementById('modalCloseBtn');
  const modalCloseBtn2 = document.getElementById('modalCloseBtn2');

  let currentMonth = parseInt(gridEl.dataset.initMonth || '1', 10);
  let currentYear = parseInt(gridEl.dataset.initYear || '2026', 10);
  let lastTriggerEl = null;

  const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

  function showNotice(msg) {
    noticeEl.textContent = msg;
    noticeEl.style.display = 'block';
  }

  function clearNotice() {
    noticeEl.textContent = '';
    noticeEl.style.display = 'none';
  }

  function updateBrowserUrl(month, year) {
    const url = new URL(window.location.href);
    url.searchParams.set('month', String(month));
    url.searchParams.set('year', String(year));
    window.history.replaceState({}, '', url.toString());
  }

  function makeEl(tag, className, text) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined && text !== null) el.textContent = String(text);
    return el;
  }

  function renderChips(events) {
    chipsEl.innerHTML = '';
    const approved = events.filter((e) => e.status === 'Approved').length;
    const pending = events.filter((e) => e.status === 'Pending').length;
    const clashes = events.filter((e) => e.clash_status === 'clash').length;
    const incomplete = events.filter((e) => e.clash_status === 'incomplete').length;

    chipsEl.appendChild(makeEl('span', 'chip', `Total Upcoming: ${events.length}`));
    chipsEl.appendChild(makeEl('span', 'chip', `Approved: ${approved}`));
    chipsEl.appendChild(makeEl('span', 'chip', `Pending: ${pending}`));
    if (clashes > 0) chipsEl.appendChild(makeEl('span', 'chip', `Same-Venue Clashes: ${clashes}`));
    if (incomplete > 0) chipsEl.appendChild(makeEl('span', 'chip', `Incomplete Checks: ${incomplete}`));
  }

  function renderClashSummary(events) {
    const clashing = events.filter((e) => e.clash_status === 'clash');
    if (!clashing.length) {
      clashPanelEl.style.display = 'none';
      clashPanelEl.innerHTML = '';
      return;
    }

    clashPanelEl.innerHTML = '';
    clashPanelEl.appendChild(
      makeEl('strong', '', `Advisory Same-Venue Clash Warning (${clashing.length} event(s) affected):`)
    );
    const ul = document.createElement('ul');
    clashing.forEach((ev) => {
      const li = document.createElement('li');
      const peers = (ev.venue_clashes || []).map((p) => `${p.title} (${p.club_name}, ${p.status}, ${p.time_display})`).join('; ');
      li.textContent = `${ev.event_date} — ${ev.title} [${ev.status}] at ${ev.venue_display} (${ev.time_display}) overlaps with: ${peers}.`;
      ul.appendChild(li);
    });
    clashPanelEl.appendChild(ul);
    clashPanelEl.style.display = 'block';
  }

  function renderCalendarGrid(data) {
    gridEl.innerHTML = '';
    headingEl.textContent = data.month_name;

    WEEKDAYS.forEach((wd) => {
      const wdEl = makeEl('div', 'weekday', wd);
      wdEl.setAttribute('role', 'columnheader');
      gridEl.appendChild(wdEl);
    });

    for (let i = 0; i < data.starting_weekday; i++) {
      gridEl.appendChild(makeEl('div', 'day day-empty'));
    }

    const eventsByDay = {};
    (data.events || []).forEach((ev) => {
      const dayNum = parseInt(String(ev.event_date).split('-')[2], 10);
      if (!eventsByDay[dayNum]) eventsByDay[dayNum] = [];
      eventsByDay[dayNum].push(ev);
    });

    for (let d = 1; d <= data.days_in_month; d++) {
      const dayEvents = eventsByDay[d] || [];
      const isoDate = `${data.year}-${String(data.month).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
      const isToday = isoDate === data.today;

      const dayCell = makeEl('div', 'day' + (isToday ? ' day-today' : '') + (dayEvents.length === 0 ? ' day-no-events' : ''));
      dayCell.appendChild(makeEl('div', 'day-number', isToday ? `${d} (Today)` : String(d)));

      dayEvents.forEach((ev) => {
        const cls = [
          'event-btn',
          ev.status === 'Approved' ? 'event-Approved' : 'event-Pending',
          ev.clash_status === 'clash' ? 'event-clash' : '',
          ev.clash_status === 'incomplete' ? 'event-incomplete' : '',
        ].filter(Boolean).join(' ');

        const btn = makeEl('button', cls);
        btn.type = 'button';
        btn.setAttribute('aria-label', `${ev.title}, ${ev.status}, ${ev.event_date}, ${ev.time_display}, ${ev.venue_display}`);
        btn.appendChild(makeEl('span', 'event-title', ev.title));
        btn.appendChild(makeEl('span', 'event-meta', `${ev.club_name} · [${ev.status}]`));
        btn.appendChild(makeEl('span', 'event-meta', ev.time_display));
        btn.appendChild(makeEl('span', 'event-meta', ev.venue_display));

        if (ev.clash_status === 'clash') {
          btn.appendChild(makeEl('span', 'event-flag flag-clash', '[Same-Venue Clash]'));
        } else if (ev.clash_status === 'incomplete') {
          btn.appendChild(makeEl('span', 'event-flag flag-incomplete', '[Check Incomplete]'));
        }
        if ((ev.other_venue_overlaps || []).length > 0) {
          btn.appendChild(makeEl('span', 'event-flag flag-overlap', `[${ev.other_venue_overlaps.length} other-venue overlap(s)]`));
        }

        btn.addEventListener('click', () => openEventModal(ev.event_id, btn));
        dayCell.appendChild(btn);
      });

      gridEl.appendChild(dayCell);
    }

    renderChips(data.events || []);
    renderClashSummary(data.events || []);

    if ((data.events || []).length === 0) {
      emptyEl.textContent = `No upcoming approved events or pending proposals found for ${data.month_name}.`;
      emptyEl.style.display = 'block';
    } else {
      emptyEl.style.display = 'none';
    }
  }

  async function loadMonth(month, year) {
    clearNotice();
    loadingEl.style.display = 'block';
    emptyEl.style.display = 'none';

    try {
      const res = await fetch(`api_calendar.php?month=${encodeURIComponent(month)}&year=${encodeURIComponent(year)}`, {
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }
      if (!res.ok || !data || !data.ok) {
        showNotice((data && data.error) ? data.error : 'Unable to load calendar events.');
        return;
      }

      currentMonth = data.month;
      currentYear = data.year;
      updateBrowserUrl(currentMonth, currentYear);
      renderCalendarGrid(data);
    } catch (_err) {
      showNotice('Network error while loading calendar data. Please try again.');
    } finally {
      loadingEl.style.display = 'none';
    }
  }

  function closeModal() {
    modalBackdrop.style.display = 'none';
    if (lastTriggerEl && typeof lastTriggerEl.focus === 'function') {
      lastTriggerEl.focus();
    }
  }

  async function openEventModal(eventId, triggerEl) {
    lastTriggerEl = triggerEl || null;
    modalTitle.textContent = 'Loading event...';
    modalBody.innerHTML = '';
    modalBody.appendChild(makeEl('p', 'muted', 'Fetching authorised event details...'));
    modalFullLink.href = `event_detail.php?event_id=${encodeURIComponent(eventId)}`;
    modalBackdrop.style.display = 'flex';
    modalCloseBtn.focus();

    try {
      const res = await fetch(`api_event_detail.php?event_id=${encodeURIComponent(eventId)}`, {
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }
      modalBody.innerHTML = '';
      if (!res.ok || !data || !data.ok || !data.event) {
        modalTitle.textContent = 'Access Unavailable';
        modalBody.appendChild(makeEl('div', 'alert alert-error', (data && data.error) ? data.error : 'Could not load event details.'));
        return;
      }

      const ev = data.event;
      modalTitle.textContent = ev.title;

      if (ev.clash_status === 'clash') {
        modalBody.appendChild(
          makeEl('div', 'alert alert-error', `Advisory Same-Venue Clash: overlaps with ${ev.venue_clashes.length} other event(s).`)
        );
      } else if (ev.clash_status === 'incomplete') {
        modalBody.appendChild(makeEl('div', 'alert alert-warning', ev.completeness_issue));
      }

      const meta = makeEl('div', 'meta-grid');
      [
        ['Status', `[${ev.status}]`],
        ['Organising Club', ev.club_name],
        ['Date', ev.event_date],
        ['Time', ev.time_display],
        ['Venue', ev.venue_display],
        ['Event ID', `#${ev.event_id}`],
      ].forEach(([label, value]) => {
        const box = makeEl('div', 'meta-box');
        box.appendChild(makeEl('strong', '', label));
        box.appendChild(makeEl('div', '', value));
        meta.appendChild(box);
      });
      modalBody.appendChild(meta);

      modalBody.appendChild(makeEl('h3', '', 'Description'));
      modalBody.appendChild(makeEl('div', 'text-block', ev.description || 'No description provided.'));

      if ((ev.venue_clashes || []).length > 0) {
        modalBody.appendChild(makeEl('h3', '', 'Conflicting Same-Venue Events'));
        const ul = document.createElement('ul');
        ev.venue_clashes.forEach((c) => {
          ul.appendChild(makeEl('li', '', `${c.title} — ${c.club_name} [${c.status}] · ${c.time_display} at ${c.venue}`));
        });
        modalBody.appendChild(ul);
      }

      if ((ev.other_venue_overlaps || []).length > 0) {
        modalBody.appendChild(makeEl('h3', '', 'Other-Venue Overlapping Events (Separate Notice)'));
        const ul = document.createElement('ul');
        ev.other_venue_overlaps.forEach((o) => {
          ul.appendChild(makeEl('li', '', `${o.title} — ${o.club_name} [${o.status}] · ${o.time_display} at ${o.venue}`));
        });
        modalBody.appendChild(ul);
      }
    } catch (_err) {
      modalBody.innerHTML = '';
      modalBody.appendChild(makeEl('div', 'alert alert-error', 'Network error while fetching event details.'));
    }
  }

  prevBtn.addEventListener('click', () => {
    let m = currentMonth - 1;
    let y = currentYear;
    if (m < 1) { m = 12; y -= 1; }
    loadMonth(m, y);
  });

  nextBtn.addEventListener('click', () => {
    let m = currentMonth + 1;
    let y = currentYear;
    if (m > 12) { m = 1; y += 1; }
    loadMonth(m, y);
  });

  todayBtn.addEventListener('click', () => {
    const now = new Date();
    loadMonth(now.getMonth() + 1, now.getFullYear());
  });

  modalCloseBtn.addEventListener('click', closeModal);
  modalCloseBtn2.addEventListener('click', closeModal);
  modalBackdrop.addEventListener('click', (e) => {
    if (e.target === modalBackdrop) closeModal();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modalBackdrop.style.display === 'flex') {
      closeModal();
    }
  });

  loadMonth(currentMonth, currentYear);
})();
