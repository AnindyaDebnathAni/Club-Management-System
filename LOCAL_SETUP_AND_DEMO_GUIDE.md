# University Club Management Portal — Local Setup, Backup & Faculty Demo Guide

This guide covers running all **9 integrated features** locally on **Ubuntu 25.04** with **Core PHP 8.4 (`mysqli`), genuine MySQL Server 8.4 LTS, HTML, CSS, and Vanilla JavaScript**.

---

## 1. Current Local Environment (verified 2026-12-23)
- **OS:** Ubuntu 25.04 (`plucky`).
- **PHP 8.4.5** with extensions: `mysqli`, `mysqlnd`, `PDO`, `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `json`, `openssl`, `session` (already installed).
- **Database server:** Genuine **MySQL Server 8.4.7** (`mysql-server 8.4.7-0ubuntu0.25.04.1`), listening on `127.0.0.1:3306`, service `mysql` active and enabled at boot. MariaDB is removed (its packages are uninstalled — only residual dpkg `rc` config entries remain; no MariaDB binaries or service).
- **Database:** `club_management_db` — **16 InnoDB tables** created from **`database/schema.sql`** (the single canonical schema for F1–F9), seeded with clearly labeled `[DEMO]` data via `php database/demo_seed.php`.
- **App DB user:** `club_portal_app`@`127.0.0.1` and `club_portal_app`@`localhost` with least privilege (`SELECT, INSERT, UPDATE, DELETE` on `club_management_db.*`). Credentials are stored in **`config/db.local.php`** (gitignored — not committed).
- **Pre-migration safety copies (kept as fallback, not used at runtime):**
  - Logical SQL dump of the old MariaDB database: `backups/club_db_pre_mysql_backup.sql` (old 11-table schema, 2 clubs + 3 accounts)
  - Old MariaDB data directory: `/var/lib/mysql.mariadb.bak`

---

## 2. Run the Portal

```bash
# MySQL starts automatically at boot. Confirm / start it if needed:
sudo service mysql start

# (Optional sanity check — connect as the least-privilege app user)
mysql -h 127.0.0.1 -u club_portal_app -p club_management_db -e "SELECT VERSION();"

# Start the PHP built-in web server on port 8000:
cd "/home/anindya/Club management CSE370"
./start_portal.sh
```

Open **`http://127.0.0.1:8000`** in the browser (redirects to `login.php`).
The separate email/Google landing page is at **`http://127.0.0.1:8000/UI/login.php`** (Google sign-in needs `UI/config/google_oauth.php`; see `UI/GOOGLE_OAUTH_SETUP.md`).

Stop: press `Ctrl + C` in the terminal running `./start_portal.sh` (optional: `sudo service mysql stop`).

---

## 3. Fresh Setup on Another Machine (MySQL Server 8.4 LTS)

```bash
# 1. Import the canonical unified schema (all 16 tables, zero fake data)
sudo mysql < "/home/anindya/Club management CSE370/database/schema.sql"

# 2. Create the least-privilege local DB user
sudo mysql -e "CREATE USER IF NOT EXISTS 'club_portal_app'@'127.0.0.1' IDENTIFIED BY 'ChooseAStrongLocalPass!'; CREATE USER IF NOT EXISTS 'club_portal_app'@'localhost' IDENTIFIED BY 'ChooseAStrongLocalPass!'; GRANT SELECT, INSERT, UPDATE, DELETE ON club_management_db.* TO 'club_portal_app'@'127.0.0.1'; GRANT SELECT, INSERT, UPDATE, DELETE ON club_management_db.* TO 'club_portal_app'@'localhost'; FLUSH PRIVILEGES;"

# 3. Create the local config file (gitignored)
cd "/home/anindya/Club management CSE370"
cp config/db.local.example.php config/db.local.php
# Edit config/db.local.php: host=127.0.0.1, port=3306, user=club_portal_app, pass=<your password>

# 4. (Optional) Seed clearly labeled [DEMO] data for faculty demonstration (CLI only!)
php database/demo_seed.php

# 5. Start the web server
./start_portal.sh
```

---

## 4. Database Connection Files

All 10 `db_connect.php` files (root + `F1`–`F9`) behave identically:
1. If `config/db.local.php` exists, its array (`host`, `port`, `user`, `pass`, `name`) is used.
2. Otherwise they fall back to `CLUB_DB_HOST`, `CLUB_DB_PORT`, `CLUB_DB_USER`, `CLUB_DB_PASS`, `CLUB_DB_NAME` environment variables, then to `localhost:3306 / root / "" / club_management_db`.
3. They connect with `mysqli` (PHP `mysqlnd`), set `utf8mb4`, log failures to PHP's error log, and show a generic **MySQL Server** message.

> **Schema note:** `database/schema.sql` is the only schema to import for the integrated portal.
> The older `setup_portal.sql` and per-feature `setup_f*.sql` / `db_budget_request.sql` / `migrate_f8_existing_expense.sql` files are kept only as legacy reference for the original standalone features — do **not** import them for the integrated portal.
> Likewise, `F1(Event Proposals)/login.php` and `test_connection.php` are legacy standalone pages (old `users` table) that are not linked from the integrated portal; use `portal/event_proposals.php` instead.

---

## 5. Local Demo Login Accounts (Created Only by `database/demo_seed.php`)
| Role | Username | Password | Club |
|---|---|---|---|
| Club Member | `robotics_member` | `club123` | Robotics Club |
| Club Member | `robotics_member2` | `club123` | Robotics Club |
| Club Member | `robotics_member3` | `club123` | Robotics Club |
| Club Member | `cultural_member` | `club123` | Cultural Club |
| OCA Staff | `oca_admin` | `oca123` | Office of Clubs & Activities |

*These are strictly local demo credentials — never deploy them publicly.*

---

## 6. Inspecting the Database in Terminal

```bash
mysql -h 127.0.0.1 -u club_portal_app -p club_management_db -e "SELECT VERSION();"
mysql -h 127.0.0.1 -u club_portal_app -p club_management_db -e "SHOW TABLES;"
mysql -h 127.0.0.1 -u club_portal_app -p club_management_db -e "SELECT event_id, title, event_date, status FROM Event;"
mysql -h 127.0.0.1 -u club_portal_app -p club_management_db -e "SELECT budget_id, requested_amount, allocated_amount, status FROM Budget_Request;"
mysql -h 127.0.0.1 -u club_portal_app -p club_management_db -e "SELECT budget_id, COALESCE(SUM(amount),0) AS actual_spent FROM Expense WHERE entry_type='ACTUAL' AND is_voided=0 GROUP BY budget_id;"

# Or as the MySQL admin account (Unix socket auth, no password prompt):
sudo mysql club_management_db -e "SELECT VERSION();"
```

---

## 7. Backup, Restore & Safe Demo Reset

### Backup database AND uploaded files
```bash
mkdir -p "/home/anindya/Club management CSE370/backups"
mysqldump -h 127.0.0.1 -P 3306 -u club_portal_app -p --single-transaction --no-tablespaces club_management_db \
  > "/home/anindya/Club management CSE370/backups/club_db_$(date +%F).sql"
tar -czf "/home/anindya/Club management CSE370/backups/uploads_$(date +%F).tar.gz" \
  "F5(Post Event Reports)/uploads" \
  "F8(Expense & Receipt Tracking)/receipts"
```

### Restore database (DDL requires the admin account)
```bash
sudo mysql club_management_db < "/home/anindya/Club management CSE370/backups/club_db_YYYY-MM-DD.sql"
```

### Reset ONLY `[DEMO]` rows (preserves real user data)
```bash
cd "/home/anindya/Club management CSE370"
php database/reset_demo.php --confirm-demo-reset
```

---

## 8. Faculty Demonstration Script (All 9 Features, One Connected Story)

Open **two browser windows** (e.g., regular window = `robotics_member`, incognito = `oca_admin`).

1. **Login & Live Dashboards** — Log in as `robotics_member` / `club123` (window 1) and `oca_admin` / `oca123` (window 2). Point out the live MySQL counters (auto-refreshing every 15s via `api_dashboard_stats.php`).
2. **F1 Event Proposals** — As `robotics_member`, open **Events** (`portal/event_proposals.php`) and submit a proposal. Switch to `oca_admin` → **Approve Events** (`portal/event_oca.php`) and click **Approve**. Refresh window 1 to show it changed in MySQL.
3. **F3 Event Calendar** — Open **Calendar** (`F3(Event Calender)/calendar.php`). Show `[DEMO] RoboFest 2026` (`[Approved]`) clashing with `[DEMO] Drone Showcase` (`[Pending]`) at `Main Auditorium` — advisory warning, click event to open the modal detail view.
4. **F2 Budget Requests** — As `robotics_member`, open **Budgets** (`F2(Budget Requests)/approved.php`) showing approved events, and `club_request.php` showing `[DEMO] RoboFest 2026` **Partially Approved at Tk. 20,000.00** (vs requested Tk. 25,000.00). As `oca_admin`, review `[DEMO] Spring Cultural Night` in `budget_review.php`.
5. **F7 Equipment & Resource Booking** — As `robotics_member`, browse **Resources** (`F7(...)/available_resources.php`) for `[DEMO] RoboFest 2026` date/time and show live availability (`2 of 5 Projectors available` because 3 are already approved). As `oca_admin`, review the pending `Sound System` booking in `oca_bookings.php` / `oca_booking_details.php`.
6. **F4 Sponsor Tracking** — As `robotics_member`, open **Sponsors** (`F4(...)/sponsors.php`). Show `[DEMO] TechSpark BD` linked to **both** RoboFest and Line Follower Workshop, and click **Sponsors by Event** to show RoboFest has **2 sponsors**.
7. **F8 Expense & Receipt Tracking** — As `robotics_member`, open **Expenses** (`F8(...)/budget_overview.php`). Show:
   - `[DEMO] RoboFest 2026`: Approved `Tk. 20,000.00`, Spent `Tk. 14,000.00`, Remaining `Tk. 6,000.00` (`[Within budget]`).
   - `[DEMO] Line Follower Workshop`: Approved `Tk. 10,000.00`, Spent `Tk. 11,200.00`, Remaining `-Tk. 1,200.00` (`[OVERSPENT]`).
   - Record a small new expense with a JPG/PNG/PDF receipt and show the SQL `SUM()` updating immediately; then show the overspending alert in `oca_expenses.php`.
8. **F6 Member Attendance Tracking** — As `robotics_member`, open **Attendance** (`F6(...)/events.php`) → `Most Active & Counts` (`active_members.php`). Show `Alex Rahman = 2`, `Nadia Islam = 1`, `Tariq Hasan = 0` (`LEFT JOIN` + `COUNT(a.event_id)` + `GROUP BY`).
9. **F5 Post-Event Reports** — As `robotics_member`, show `eligible_events.php` (past approved events unlocked; future/pending locked) and `my_reports.php`. As `oca_admin`, open `oca_reports.php` → review `[DEMO] Line Follower Workshop Report` and **Accept** or **Decline** with comments.
10. **F9 Executive Panel & Role History** — As `oca_admin`, open **Panels** (`F9(...)/oca_panels.php`), verify **Current Panel** (`Spring 2026 (DEMO)`) and switch dropdown to **`Fall 2025 (DEMO)`** to prove past history is preserved.

---

## 9. Demo-Day Startup Checklist
- [ ] `sudo service mysql start` (or confirm `systemctl is-active mysql` says `active`)
- [ ] Confirm genuine MySQL Server: `mysql -h 127.0.0.1 -u club_portal_app -p club_management_db -e "SELECT VERSION();"` shows **`8.4.x-0ubuntu...`** (not MariaDB)
- [ ] Confirm `club_management_db` has the 16 tables and `[DEMO]` data is seeded (`php database/demo_seed.php`)
- [ ] `cd "/home/anindya/Club management CSE370" && ./start_portal.sh`
- [ ] Open `http://127.0.0.1:8000` in regular browser window (`robotics_member`) and incognito (`oca_admin`)
- [ ] Confirm `F5(Post Event Reports)/uploads/` and `F8(Expense & Receipt Tracking)/receipts/` are writable
- [ ] Take a quick `mysqldump` backup before live edits
