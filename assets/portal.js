(function () {
  const container = document.getElementById('liveStatsGrid');
  const syncEl = document.getElementById('lastSyncedAt');
  if (!container) return;

  async function refreshStats() {
    if (document.hidden) return;
    try {
      const res = await fetch('api_dashboard_stats.php', { credentials: 'same-origin' });
      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }
      const data = await res.json().catch(() => null);
      if (!res.ok || !data || !data.ok || !data.stats) return;

      Object.keys(data.stats).forEach((key) => {
        const el = document.querySelector(`[data-stat="${key}"]`);
        if (!el) return;
        const val = key === 'actual_spent' ? `Tk. ${data.stats[key]}` : String(data.stats[key]);
        el.textContent = val;
        if (key === 'overspent_budgets') {
          el.style.color = Number(data.stats[key]) > 0 ? '#e11d48' : '#0f172a';
          const box = el.closest('.stat-box');
          if (box) box.classList.toggle('stat-box-alert', Number(data.stats[key]) > 0);
        }
      });
      if (syncEl && data.synced_at) {
        syncEl.textContent = `Live synced from MySQL at ${data.synced_at} (auto-refreshes every 15s)`;
      }
    } catch (_err) {
      if (syncEl) syncEl.textContent = 'Live sync paused — manual refresh always loads latest database values.';
    }
  }

  refreshStats();
  window.setInterval(refreshStats, 15000);
})();
