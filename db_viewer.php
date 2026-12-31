<?php
declare(strict_types=1);

// Strictly localhost-only read-only live database viewer for local CSE370 demos
$remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
if (!in_array($remote, ['127.0.0.1', '::1', ''], true)) {
    http_response_code(403);
    exit('403 Forbidden — Localhost access only.');
}

require_once __DIR__ . '/db_connect.php';

function dbv_e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function dbv_get_tables(mysqli $conn): array
{
    $tables = [];
    $res = $conn->query('SHOW TABLES');
    if ($res) {
        while ($row = $res->fetch_row()) {
            $tables[] = (string) $row[0];
        }
        $res->close();
    }
    sort($tables, SORT_NATURAL | SORT_FLAG_CASE);
    return $tables;
}

function dbv_get_counts(mysqli $conn, array $tables): array
{
    $counts = [];
    foreach ($tables as $t) {
        $safe = '`' . str_replace('`', '``', $t) . '`';
        $r = $conn->query("SELECT COUNT(*) FROM {$safe}");
        $counts[$t] = $r ? (int) ($r->fetch_row()[0] ?? 0) : 0;
        if ($r) {
            $r->close();
        }
    }
    return $counts;
}

function dbv_get_columns(mysqli $conn, string $table): array
{
    $cols = [];
    $safe = '`' . str_replace('`', '``', $table) . '`';
    $res = $conn->query("SHOW COLUMNS FROM {$safe}");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[] = $row;
        }
        $res->close();
    }
    return $cols;
}

function dbv_fetch_table_rows(mysqli $conn, string $table, int $limit = 100): array
{
    $colsMeta = dbv_get_columns($conn, $table);
    $cols = array_column($colsMeta, 'Field');
    $pk = null;
    foreach ($colsMeta as $c) {
        if (($c['Key'] ?? '') === 'PRI') {
            $pk = (string) $c['Field'];
            break;
        }
    }
    $orderCol = $pk;
    if ($orderCol === null && in_array('created_at', $cols, true)) {
        $orderCol = 'created_at';
    }
    $safe = '`' . str_replace('`', '``', $table) . '`';
    $sql = "SELECT * FROM {$safe}";
    if ($orderCol !== null) {
        $safeOrder = '`' . str_replace('`', '``', $orderCol) . '`';
        $sql .= " ORDER BY {$safeOrder} DESC";
    }
    $sql .= ' LIMIT ' . max(1, min(200, $limit));

    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            if (array_key_exists('password_hash', $r)) {
                $r['password_hash'] = '•••••••• [bcrypt]';
            }
            $rows[] = $r;
        }
        $res->close();
    }
    return [
        'table' => $table,
        'sql' => $sql . ';',
        'columns' => $cols,
        'column_meta' => $colsMeta,
        'rows' => $rows,
    ];
}

function dbv_fetch_overview(mysqli $conn, array $allTables): array
{
    $specs = [
        [
            'table' => 'Event',
            'label' => 'F1 & F3 · Events',
            'sql' => 'SELECT event_id, title, club_id, event_date, venue, status FROM `Event` ORDER BY event_id DESC LIMIT 6',
        ],
        [
            'table' => 'Budget_Request',
            'label' => 'F2 · Budget Requests',
            'sql' => 'SELECT budget_id, event_id, requested_amount, allocated_amount, status FROM `Budget_Request` ORDER BY budget_id DESC LIMIT 6',
        ],
        [
            'table' => 'Event_Resource',
            'label' => 'F7 · Resource Bookings',
            'sql' => 'SELECT booking_id, event_id, resource_id, requested_quantity, start_datetime, status FROM `Event_Resource` ORDER BY booking_id DESC LIMIT 6',
        ],
        [
            'table' => 'Expense',
            'label' => 'F8 · Expenses & Actuals',
            'sql' => 'SELECT expense_id, budget_id, entry_type, expense_title, amount, is_voided FROM `Expense` ORDER BY expense_id DESC LIMIT 6',
        ],
        [
            'table' => 'Post_Event_Report',
            'label' => 'F5 · Post-Event Reports',
            'sql' => 'SELECT report_id, event_id, report_title, status, reviewed_at FROM `Post_Event_Report` ORDER BY report_id DESC LIMIT 6',
        ],
        [
            'table' => 'Attendance',
            'label' => 'F6 · Recent Attendance',
            'sql' => 'SELECT event_id, person_id, marked_by, marked_at FROM `Attendance` ORDER BY marked_at DESC LIMIT 6',
        ],
        [
            'table' => 'Sponsor',
            'label' => 'F4 · Sponsors',
            'sql' => 'SELECT sponsor_id, club_id, sponsor_name, sponsorship_coverage FROM `Sponsor` ORDER BY sponsor_id DESC LIMIT 6',
        ],
        [
            'table' => 'Panel_History',
            'label' => 'F9 · Executive Panels',
            'sql' => 'SELECT panel_id, club_id, person_id, role_title, term_label, is_active FROM `Panel_History` ORDER BY panel_id DESC LIMIT 6',
        ],
    ];

    $cards = [];
    foreach ($specs as $sp) {
        if (!in_array($sp['table'], $allTables, true)) {
            continue;
        }
        $rows = [];
        $cols = [];
        $res = $conn->query($sp['sql']);
        if ($res) {
            foreach ($res->fetch_fields() as $f) {
                $cols[] = $f->name;
            }
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $res->close();
        }
        $cards[] = [
            'table' => $sp['table'],
            'label' => $sp['label'],
            'sql' => $sp['sql'] . ';',
            'columns' => $cols,
            'rows' => $rows,
        ];
    }
    return $cards;
}

$allTables = dbv_get_tables($conn);
$selected = trim((string) ($_GET['table'] ?? '__overview__'));
if ($selected !== '__overview__' && !in_array($selected, $allTables, true)) {
    $selected = '__overview__';
}

if (isset($_GET['api']) && $_GET['api'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $counts = dbv_get_counts($conn, $allTables);
    $payload = [
        'ok' => true,
        'database' => $database,
        'mysql_version' => $conn->server_info,
        'synced_at' => date('h:i:s A'),
        'total_rows' => array_sum($counts),
        'table_count' => count($allTables),
        'counts' => $counts,
        'mode' => $selected === '__overview__' ? 'overview' : 'table',
    ];
    if ($selected === '__overview__') {
        $payload['overview'] = dbv_fetch_overview($conn, $allTables);
    } else {
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 100;
        $payload['data'] = dbv_fetch_table_rows($conn, $selected, $limit);
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$counts = dbv_get_counts($conn, $allTables);
$totalRows = array_sum($counts);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Live Database Viewer · <?php echo dbv_e($database); ?></title>
  <style>
    :root {
      --bg: #f4f6fb;
      --surface: #ffffff;
      --subtle: #f8fafc;
      --border: #e2e8f0;
      --border-strong: #cbd5e1;
      --text: #0f172a;
      --muted: #64748b;
      --accent: #4f46e5;
      --accent-soft: #eef2ff;
      --accent-border: #c7d2fe;
      --emerald: #059669;
      --emerald-soft: #ecfdf5;
      --emerald-border: #a7f3d0;
      --amber-soft: #fffbeb;
      --amber-border: #fde68a;
      --amber-text: #92400e;
      --rose-soft: #fff1f2;
      --rose-border: #fecdd3;
      --rose-text: #9f1239;
      --sky-soft: #f0f9ff;
      --sky-border: #bae6fd;
      --sky-text: #075985;
      --sidebar: #0b1120;
      --sidebar-w: 268px;
      --mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      --sans: "Inter", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; font-family: var(--sans); background: var(--bg); color: var(--text); font-size: 13.5px; }
    .shell { display: flex; min-height: 100vh; }

    /* Sidebar */
    .sidebar {
      width: var(--sidebar-w); flex-shrink: 0;
      background:
        radial-gradient(ellipse at 0% 0%, rgba(99, 102, 241, 0.2), transparent 45%),
        linear-gradient(180deg, #0b1120 0%, #0f172a 100%);
      color: #e2e8f0; display: flex; flex-direction: column;
      position: fixed; inset: 0 auto 0 0; z-index: 30;
      border-right: 1px solid rgba(255,255,255,.08);
    }
    .brand {
      padding: 18px 16px 15px; border-bottom: 1px solid rgba(255,255,255,.08);
      display: flex; align-items: center; gap: 11px;
    }
    .brand-icon {
      width: 36px; height: 36px; border-radius: 10px; flex-shrink: 0;
      background: linear-gradient(135deg, #6366f1 0%, #06b6d4 100%);
      display: flex; align-items: center; justify-content: center; color: #fff;
      box-shadow: 0 6px 16px rgba(99,102,241,.35);
    }
    .brand-title { font-weight: 700; font-size: 0.94rem; color: #fff; letter-spacing: -0.01em; }
    .brand-sub { font-size: 0.72rem; color: #94a3b8; font-family: var(--mono); margin-top: 2px; }

    .nav { flex: 1; overflow-y: auto; padding: 12px 10px 18px; }
    .nav-label {
      font-size: 0.67rem; font-weight: 700; letter-spacing: .08em;
      text-transform: uppercase; color: #64748b; padding: 8px 10px 5px;
    }
    .nav-btn {
      width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 8px;
      background: transparent; border: none; color: #cbd5e1; font-family: inherit;
      font-size: 0.84rem; font-weight: 500; padding: 7.5px 10px; border-radius: 8px;
      cursor: pointer; text-align: left; margin-bottom: 2px;
      transition: background .15s ease, color .15s ease;
    }
    .nav-btn:hover { background: rgba(255,255,255,.07); color: #fff; }
    .nav-btn.active {
      background: rgba(99,102,241,.22); color: #fff; font-weight: 600;
      box-shadow: inset 0 0 0 1px rgba(165,180,252,.28);
    }
    .nav-btn .tname { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .count-pill {
      font-size: 0.7rem; font-weight: 700; font-variant-numeric: tabular-nums;
      background: rgba(255,255,255,.07); color: #94a3b8; padding: 1px 7px; border-radius: 999px;
      flex-shrink: 0;
    }
    .nav-btn.active .count-pill { background: rgba(99,102,241,.38); color: #e0e7ff; }
    .count-pill.bumped { background: #059669 !important; color: #fff !important; }

    .sidebar-foot {
      padding: 12px 14px; border-top: 1px solid rgba(255,255,255,.08);
      font-size: 0.75rem; color: #94a3b8; display: flex; flex-direction: column; gap: 8px;
    }
    .back-link {
      display: flex; align-items: center; justify-content: center; gap: 6px;
      padding: 7.5px 10px; border-radius: 8px; text-decoration: none;
      color: #e2e8f0; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.12);
      font-weight: 600; font-size: 0.8rem;
    }
    .back-link:hover { background: rgba(99,102,241,.22); border-color: rgba(165,180,252,.35); }

    /* Main */
    .main { flex: 1; margin-left: var(--sidebar-w); min-width: 0; display: flex; flex-direction: column; }
    .topbar {
      position: sticky; top: 0; z-index: 20;
      background: rgba(255,255,255,.88); backdrop-filter: blur(12px);
      border-bottom: 1px solid var(--border);
      padding: 12px 24px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;
    }
    .top-left { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .page-title { font-size: 1.08rem; font-weight: 700; letter-spacing: -.02em; margin: 0; }
    .live-badge {
      display: inline-flex; align-items: center; gap: 7px;
      padding: 4px 11px; border-radius: 999px; font-size: 0.76rem; font-weight: 700;
      background: var(--emerald-soft); color: #065f46; border: 1px solid var(--emerald-border);
    }
    .live-badge.paused { background: var(--amber-soft); color: var(--amber-text); border-color: var(--amber-border); }
    .dot {
      width: 8px; height: 8px; border-radius: 50%; background: var(--emerald);
      animation: pulse 1.9s ease-out infinite;
    }
    .live-badge.paused .dot { background: #d97706; animation: none; }
    @keyframes pulse {
      0% { box-shadow: 0 0 0 0 rgba(5,150,105,.55); }
      70% { box-shadow: 0 0 0 6px rgba(5,150,105,0); }
      100% { box-shadow: 0 0 0 0 rgba(5,150,105,0); }
    }
    .controls { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .ctrl-btn, .ctrl-select, .search-box {
      padding: 6.5px 11px; border-radius: 8px; border: 1px solid var(--border-strong);
      background: var(--surface); color: var(--text); font-family: inherit; font-size: 0.8rem; font-weight: 600;
    }
    .ctrl-btn { cursor: pointer; }
    .ctrl-btn:hover { background: var(--subtle); }
    .ctrl-btn.primary { background: var(--accent); border-color: #4338ca; color: #fff; }
    .ctrl-btn.primary:hover { background: #4338ca; }
    .search-box { font-weight: 400; width: 210px; }

    .content { padding: 20px 24px 44px; max-width: 1440px; width: 100%; }

    /* KPI Strip */
    .kpi-row {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 18px;
    }
    .kpi {
      background: var(--surface); border: 1px solid var(--border); border-radius: 12px;
      padding: 13px 16px; box-shadow: 0 1px 2px rgba(15,23,42,.04);
    }
    .kpi-lbl { font-size: 0.7rem; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); font-weight: 700; }
    .kpi-val { font-size: 1.32rem; font-weight: 800; margin-top: 3px; font-variant-numeric: tabular-nums; letter-spacing: -.02em; }
    .kpi-sub { font-size: 0.74rem; color: var(--muted); margin-top: 2px; font-family: var(--mono); }

    /* Cards & SQL bar */
    .grid-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(520px, 1fr)); gap: 16px; }
    .card {
      background: var(--surface); border: 1px solid var(--border); border-radius: 14px;
      box-shadow: 0 1px 3px rgba(15,23,42,.05); overflow: hidden;
    }
    .card-head {
      padding: 13px 16px; border-bottom: 1px solid var(--border);
      display: flex; align-items: center; justify-content: space-between; gap: 10px;
      background: var(--subtle);
    }
    .card-title { font-weight: 700; font-size: 0.92rem; display: flex; align-items: center; gap: 8px; }
    .tbl-tag {
      font-family: var(--mono); font-size: 0.72rem; font-weight: 600;
      padding: 2px 7px; border-radius: 6px;
      background: var(--accent-soft); color: var(--accent); border: 1px solid var(--accent-border);
    }
    .sql-bar {
      padding: 8px 16px; background: #0f172a; color: #a5b4fc;
      font-family: var(--mono); font-size: 0.73rem; overflow-x: auto; white-space: nowrap;
      border-bottom: 1px solid rgba(255,255,255,.06);
    }
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    th, td {
      padding: 8.5px 12px; text-align: left; border-bottom: 1px solid var(--border);
      font-size: 0.81rem; vertical-align: top; max-width: 280px;
      overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    }
    th {
      background: #f8fafc; color: var(--muted); font-size: 0.7rem; font-weight: 700;
      text-transform: uppercase; letter-spacing: .04em; position: sticky; top: 0;
    }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:hover { background: #f8fafc; }
    tbody tr.row-flash td { animation: rowFlash 1.9s ease-out; }
    @keyframes rowFlash {
      0% { background: #d1fae5; }
      40% { background: #eef2ff; }
      100% { background: transparent; }
    }
    .null-val { color: #94a3b8; font-style: italic; font-family: var(--mono); font-size: 0.76rem; }
    .num-val { font-variant-numeric: tabular-nums; font-family: var(--mono); }
    .badge {
      display: inline-flex; padding: 2px 8px; border-radius: 999px;
      font-size: 0.71rem; font-weight: 700; border: 1px solid transparent;
    }
    .b-green { background: var(--emerald-soft); color: #065f46; border-color: var(--emerald-border); }
    .b-amber { background: var(--amber-soft); color: var(--amber-text); border-color: var(--amber-border); }
    .b-rose  { background: var(--rose-soft); color: var(--rose-text); border-color: var(--rose-border); }
    .b-sky   { background: var(--sky-soft); color: var(--sky-text); border-color: var(--sky-border); }
    .b-slate { background: #f1f5f9; color: #334155; border-color: #cbd5e1; }
    .empty { padding: 22px 16px; text-align: center; color: var(--muted); font-size: 0.85rem; }
    .open-btn {
      font-size: 0.76rem; font-weight: 600; color: var(--accent);
      background: #fff; border: 1px solid var(--accent-border); border-radius: 6px;
      padding: 4px 9px; cursor: pointer; font-family: inherit;
    }
    .open-btn:hover { background: var(--accent-soft); }

    @media (max-width: 960px) {
      .sidebar { position: static; width: 100%; height: auto; }
      .shell { flex-direction: column; }
      .main { margin-left: 0; }
      .grid-cards { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
<div class="shell">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <ellipse cx="12" cy="5" rx="9" ry="3"/>
          <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/>
          <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>
        </svg>
      </div>
      <div>
        <div class="brand-title">Live DB Viewer</div>
        <div class="brand-sub"><?php echo dbv_e($database); ?></div>
      </div>
    </div>

    <nav class="nav" id="tableNav">
      <div class="nav-label">Workspace</div>
      <button type="button" class="nav-btn <?php echo $selected === '__overview__' ? 'active' : ''; ?>" data-table="__overview__">
        <span class="tname">⚡ Live Pulse (All Modules)</span>
        <span class="count-pill" id="pillTotal"><?php echo $totalRows; ?></span>
      </button>

      <div class="nav-label">MySQL Tables (<?php echo count($allTables); ?>)</div>
      <?php foreach ($allTables as $t): ?>
        <button type="button" class="nav-btn <?php echo $selected === $t ? 'active' : ''; ?>" data-table="<?php echo dbv_e($t); ?>">
          <span class="tname"><?php echo dbv_e($t); ?></span>
          <span class="count-pill" data-count-for="<?php echo dbv_e($t); ?>"><?php echo $counts[$t]; ?></span>
        </button>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot">
      <div>Read-only · Localhost only</div>
      <a class="back-link" href="index.php">&larr; Back to Club Portal</a>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <div class="top-left">
        <h1 class="page-title" id="viewHeading">Live Pulse Overview</h1>
        <span class="live-badge" id="liveBadge">
          <span class="dot"></span>
          <span id="liveText">Live · every 2s</span>
        </span>
      </div>
      <div class="controls">
        <input type="search" id="searchInput" class="search-box" placeholder="Filter visible rows...">
        <select id="intervalSel" class="ctrl-select" title="Auto-refresh interval">
          <option value="2000" selected>Every 2s</option>
          <option value="5000">Every 5s</option>
          <option value="10000">Every 10s</option>
        </select>
        <button type="button" id="toggleLiveBtn" class="ctrl-btn">Pause</button>
        <button type="button" id="refreshNowBtn" class="ctrl-btn primary">Refresh Now</button>
      </div>
    </header>

    <main class="content">
      <div class="kpi-row">
        <div class="kpi">
          <div class="kpi-lbl">Database</div>
          <div class="kpi-val" style="font-size:1.08rem; font-family:var(--mono);"><?php echo dbv_e($database); ?></div>
          <div class="kpi-sub">127.0.0.1:<?php echo (int) $port; ?></div>
        </div>
        <div class="kpi">
          <div class="kpi-lbl">MySQL Server</div>
          <div class="kpi-val" style="font-size:1.08rem;" id="mysqlVer"><?php echo dbv_e($conn->server_info); ?></div>
          <div class="kpi-sub">InnoDB · utf8mb4</div>
        </div>
        <div class="kpi">
          <div class="kpi-lbl">Tables / Total Rows</div>
          <div class="kpi-val"><span id="kpiTables"><?php echo count($allTables); ?></span> / <span id="kpiRows"><?php echo $totalRows; ?></span></div>
          <div class="kpi-sub">updated live</div>
        </div>
        <div class="kpi">
          <div class="kpi-lbl">Last Synced</div>
          <div class="kpi-val" style="font-size:1.12rem;" id="kpiSync"><?php echo dbv_e(date('h:i:s A')); ?></div>
          <div class="kpi-sub" id="kpiChanges">Waiting for changes…</div>
        </div>
      </div>

      <div id="viewRoot"><div class="card"><div class="empty">Loading live MySQL data…</div></div></div>
    </main>
  </div>
</div>

<script>
(function () {
  let currentTable = <?php echo json_encode($selected); ?>;
  let isLive = true;
  let intervalMs = 2000;
  let timer = null;
  let prevCounts = {};
  let prevRowMap = {};
  let totalChanges = 0;

  const viewRoot = document.getElementById('viewRoot');
  const viewHeading = document.getElementById('viewHeading');
  const liveBadge = document.getElementById('liveBadge');
  const liveText = document.getElementById('liveText');
  const toggleLiveBtn = document.getElementById('toggleLiveBtn');
  const refreshNowBtn = document.getElementById('refreshNowBtn');
  const intervalSel = document.getElementById('intervalSel');
  const searchInput = document.getElementById('searchInput');
  const kpiRows = document.getElementById('kpiRows');
  const kpiTables = document.getElementById('kpiTables');
  const kpiSync = document.getElementById('kpiSync');
  const kpiChanges = document.getElementById('kpiChanges');
  const pillTotal = document.getElementById('pillTotal');

  const STATUS_COLS = new Set(['status', 'entry_type', 'is_active', 'is_voided', 'role_title']);

  function esc(val) {
    return String(val)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function formatCell(col, val) {
    if (val === null || val === undefined || val === '') {
      return '<span class="null-val">NULL</span>';
    }
    const s = String(val);
    if (STATUS_COLS.has(col)) {
      const low = s.toLowerCase();
      let cls = 'b-slate';
      if (['approved', 'accepted', 'active', 'actual'].includes(low) || (col === 'is_active' && s === '1')) cls = 'b-green';
      else if (['pending', 'submitted', 'draft', 'under review', 'changes requested'].includes(low)) cls = 'b-amber';
      else if (['rejected', 'declined', 'cancelled'].includes(low) || (col === 'is_voided' && s === '1')) cls = 'b-rose';
      else if (['partially approved', 'planned', 'president', 'general secretary', 'treasurer'].includes(low)) cls = 'b-sky';
      const label = col === 'is_active' ? (s === '1' ? 'Active' : 'Inactive') : (col === 'is_voided' ? (s === '1' ? 'Voided' : 'Live') : s);
      return `<span class="badge ${cls}">${esc(label)}</span>`;
    }
    if (col.includes('amount') || col.includes('cost') || col.endsWith('_id') || col === 'requested_quantity' || col === 'total_quantity') {
      return `<span class="num-val" title="${esc(s)}">${esc(s)}</span>`;
    }
    return `<span title="${esc(s)}">${esc(s.length > 52 ? s.slice(0, 52) + '…' : s)}</span>`;
  }

  function renderTableHtml(tableKey, cols, rows, filterText) {
    const q = (filterText || '').trim().toLowerCase();
    const filtered = q
      ? rows.filter(r => cols.some(c => String(r[c] ?? '').toLowerCase().includes(q)))
      : rows;

    if (!filtered.length) {
      return `<div class="empty">${q ? 'No matching rows for filter.' : 'Table is empty (0 rows).'}</div>`;
    }

    const prevRows = prevRowMap[tableKey] || null;
    const nextSnapshot = new Set();
    let changedHere = 0;

    const thead = '<thead><tr>' + cols.map(c => `<th>${esc(c)}</th>`).join('') + '</tr></thead>';
    const tbody = '<tbody>' + filtered.map(r => {
      const sig = JSON.stringify(r);
      nextSnapshot.add(sig);
      const isNewOrChanged = prevRows !== null && !prevRows.has(sig);
      if (isNewOrChanged) changedHere++;
      return `<tr class="${isNewOrChanged ? 'row-flash' : ''}">` +
        cols.map(c => `<td>${formatCell(c, r[c])}</td>`).join('') +
        '</tr>';
    }).join('') + '</tbody>';

    if (!q) {
      prevRowMap[tableKey] = nextSnapshot;
      if (changedHere > 0) {
        totalChanges += changedHere;
        kpiChanges.textContent = `${totalChanges} live update${totalChanges === 1 ? '' : 's'} detected`;
      }
    }
    return `<div class="table-wrap"><table>${thead}${tbody}</table></div>`;
  }

  function updateSidebarCounts(counts, total) {
    kpiRows.textContent = total;
    pillTotal.textContent = total;
    Object.keys(counts).forEach(t => {
      const el = document.querySelector(`[data-count-for="${CSS.escape(t)}"]`);
      if (!el) return;
      const oldVal = prevCounts[t];
      el.textContent = counts[t];
      if (oldVal !== undefined && oldVal !== counts[t]) {
        el.classList.add('bumped');
        setTimeout(() => el.classList.remove('bumped'), 1800);
      }
    });
    prevCounts = { ...counts };
  }

  function renderData(data) {
    kpiTables.textContent = data.table_count;
    kpiSync.textContent = data.synced_at;
    updateSidebarCounts(data.counts, data.total_rows);

    const q = searchInput.value;
    if (data.mode === 'overview') {
      viewHeading.textContent = 'Live Pulse Overview (Key Portal Tables)';
      const html = (data.overview || []).map(card => `
        <section class="card">
          <div class="card-head">
            <div class="card-title">
              <span>${esc(card.label)}</span>
              <span class="tbl-tag">${esc(card.table)}</span>
            </div>
            <button type="button" class="open-btn" data-open-table="${esc(card.table)}">Open Full Table &rarr;</button>
          </div>
          <div class="sql-bar">${esc(card.sql)}</div>
          ${renderTableHtml('ov:' + card.table, card.columns, card.rows, q)}
        </section>
      `).join('');
      viewRoot.innerHTML = `<div class="grid-cards">${html}</div>`;
      viewRoot.querySelectorAll('[data-open-table]').forEach(btn => {
        btn.addEventListener('click', () => selectTable(btn.getAttribute('data-open-table')));
      });
    } else {
      const d = data.data;
      viewHeading.textContent = `Table: ${d.table} (${data.counts[d.table] ?? d.rows.length} rows)`;
      viewRoot.innerHTML = `
        <section class="card">
          <div class="card-head">
            <div class="card-title">
              <span>${esc(d.table)}</span>
              <span class="tbl-tag">Showing latest ${d.rows.length} row${d.rows.length === 1 ? '' : 's'}</span>
            </div>
            <button type="button" class="open-btn" id="backOverviewBtn">&larr; Live Pulse Overview</button>
          </div>
          <div class="sql-bar">${esc(d.sql)}</div>
          ${renderTableHtml('tbl:' + d.table, d.columns, d.rows, q)}
        </section>
      `;
      document.getElementById('backOverviewBtn').addEventListener('click', () => selectTable('__overview__'));
    }
  }

  async function fetchNow() {
    try {
      const url = `db_viewer.php?api=1&table=${encodeURIComponent(currentTable)}`;
      const res = await fetch(url, { cache: 'no-store' });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if (data && data.ok) renderData(data);
    } catch (err) {
      kpiChanges.textContent = 'Sync error — check PHP/MySQL server';
    }
  }

  function selectTable(tbl) {
    currentTable = tbl || '__overview__';
    document.querySelectorAll('#tableNav .nav-btn').forEach(b => {
      b.classList.toggle('active', b.getAttribute('data-table') === currentTable);
    });
    const url = new URL(window.location.href);
    if (currentTable === '__overview__') url.searchParams.delete('table');
    else url.searchParams.set('table', currentTable);
    window.history.replaceState({}, '', url);
    fetchNow();
  }

  function restartTimer() {
    if (timer) clearInterval(timer);
    if (isLive) {
      timer = setInterval(() => {
        if (!document.hidden) fetchNow();
      }, intervalMs);
    }
    liveBadge.classList.toggle('paused', !isLive);
    liveText.textContent = isLive ? `Live · every ${intervalMs / 1000}s` : 'Paused';
    toggleLiveBtn.textContent = isLive ? 'Pause' : 'Resume';
  }

  document.querySelectorAll('#tableNav .nav-btn').forEach(btn => {
    btn.addEventListener('click', () => selectTable(btn.getAttribute('data-table')));
  });
  toggleLiveBtn.addEventListener('click', () => { isLive = !isLive; restartTimer(); });
  refreshNowBtn.addEventListener('click', fetchNow);
  intervalSel.addEventListener('change', () => { intervalMs = Number(intervalSel.value); restartTimer(); });
  searchInput.addEventListener('input', fetchNow);

  fetchNow();
  restartTimer();
})();
</script>
</body>
</html>
