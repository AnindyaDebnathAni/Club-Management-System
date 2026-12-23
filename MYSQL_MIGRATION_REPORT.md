# MySQL 8.4 Migration — Completion Report

**Project:** University Club Management Portal (Features 1–9 + `UI/` Login Landing Page)
**Target DBMS:** **MySQL Server 8.4 LTS** (Ubuntu 25.04: `mysql-server 8.4.7-0ubuntu0.25.04.1`)
**Backend Driver:** Core PHP 8.4.5 `mysqli` (`mysqlnd` — natively supports MySQL 8.4's default `caching_sha2_password` auth)
**Status:** **COMPLETED & VERIFIED LIVE** (2026-12-23)

---

## 1. Result

The machine had MariaDB 11.4 serving an old 11-table schema while the codebase docs/messages said "MySQL Server". The switch is now complete:

| Item | Before | After |
|---|---|---|
| Database server | MariaDB 11.4.7 | **Genuine MySQL Server 8.4.7** (`mysql --version` → `8.4.7-0ubuntu0.25.04.1`) |
| MariaDB packages | installed & running | uninstalled (`rc` residual conffiles only; no binaries, service `mariadb` inactive) |
| Service | `mariadb` | `mysql` active and enabled at boot, `127.0.0.1:3306` |
| Schema | old 11-table `setup_portal.sql` | **16-table canonical `database/schema.sql`** imported |
| App DB access | `root` with empty password | least privilege **`club_portal_app`** (`localhost` + `127.0.0.1`), `SELECT, INSERT, UPDATE, DELETE` on `club_management_db.*`, credentials in gitignored `config/db.local.php` |
| Data | 2 clubs + 3 accounts | `[DEMO]` faculty-demo dataset seeded via `php database/demo_seed.php` |

**Safety copies kept (not used at runtime):**
- `backups/club_db_pre_mysql_backup.sql` — logical dump of the old MariaDB database (11 tables, 2 clubs, 3 accounts; refreshed right before the switch, includes the `/*M!999999 ... */` MariaDB sandbox comment which MySQL ignores).
- `/var/lib/mysql.mariadb.bak` — old MariaDB data directory moved aside (binary-incompatible with MySQL 8.4).

---

## 2. What Was Done

### 2.1 System migration (performed by the user via `sudo`, verified afterward)
1. Stopped MariaDB and moved `/var/lib/mysql` → `/var/lib/mysql.mariadb.bak`.
2. `sudo apt update && sudo apt install -y mysql-server` — apt removed all MariaDB packages and installed MySQL Server 8.4.7 (`mysql-server`, `mysql-client`, `mysql-server-core`, `mysql-client-core`).
3. Started `mysql` service and verified `SELECT VERSION()` = `8.4.7-0ubuntu0.25.04.1`.
4. Imported `database/schema.sql` (16 InnoDB tables, `utf8mb4` / `utf8mb4_unicode_ci`).
5. Created `club_portal_app`@`localhost` and `club_portal_app`@`127.0.0.1` (`caching_sha2_password`) with least-privilege grants.

### 2.2 Codebase changes (this pass)
- **Created `config/db.local.php`** (gitignored via `.gitignore`): `host=127.0.0.1`, `port=3306`, `user=club_portal_app`, password, `name=club_management_db`. All 10 `db_connect.php` files (root + `F1`–`F9`) read this file, falling back to `CLUB_DB_*` env vars.
- **Fixed stale schema-import messages** (17 occurrences) that pointed at legacy files → now point to **`database/schema.sql`**:
  - root `login.php`
  - `F2(Budget Requests)/login.php`
  - `F3(Event Calender)/login.php`, `test_connection.php`
  - `F4(Sponsor Tracking)/login.php`, `test_connection.php`
  - `F5(Post Event Reports)/login.php`, `eligible_events.php`
  - `F6(Member Attendance Tracking)/login.php`, `test_connection.php`
  - `F7(Equipment & Resource Booking)/login.php`, `test_connection.php`
  - `F8(Expense & Receipt Tracking)/login.php`, `test_connection.php` (also replaced the old `migrate_f8_existing_expense.sql` migration banner text)
  - `F9(Executive Panel & Role History)/login.php`, `test_connection.php`
- **Fixed a real `strict_types` bug** exposed by live testing: in `index.php` and `api_dashboard_stats.php`, the member-dashboard stats closure declared return type `float|int` but returned raw `mysqli` values (strings for `COALESCE(SUM(...))`/`DECIMAL`), throwing `TypeError` → HTTP 500. Both closures now cast `(float) $row[0]`. (OCA dashboard branch was unaffected.)
- **Docs rewritten** for the final MySQL 8.4 state: `LOCAL_SETUP_AND_DEMO_GUIDE.md` and this report (removed obsolete "MariaDB is installed/stopped" claims and pending-migration steps).

### 2.3 Left untouched by decision
- Legacy SQL files kept where they were as historical reference only (not imported for the integrated portal): root `setup_portal.sql` plus the per-feature `F1/setup_f1.sql`, `F2/db_budget_request.sql`, `F4/setup_f4.sql`, `F5/setup_f5.sql`, `F6/setup_f6.sql`, `F7/setup_f7.sql`, `F8/setup_f8.sql`, `F8/migrate_f8_existing_expense.sql`, `F9/setup_f9.sql`.
- `F1(Event Proposals)/login.php` and `test_connection.php` remain legacy standalone pages (old `users`/`event_proposals` tables from `setup_f1.sql`); the integrated portal does not link to them and uses `portal/event_proposals.php` + the canonical `Event` table instead.
- Existing app UI and business logic unchanged.

---

## 3. Live Verification Against MySQL 8.4.7

| Check | Result |
|---|---|
| `mysql --version` | `mysql Ver 8.4.7-0ubuntu0.25.04.1 for Linux on x86_64 ((Ubuntu))` |
| `systemctl is-active mysql` / `mariadb` | `active` / `inactive` |
| PHP `mysqli` → `SELECT VERSION()` | `8.4.7-0ubuntu0.25.04.1` |
| Tables in `club_management_db` | 16: `Attendance`, `Budget_Request`, `Budget_Request_History`, `Club`, `Event`, `Event_Resource`, `Event_Sponsor`, `Expense`, `Expense_Audit_Log`, `Panel_History`, `Panel_History_Log`, `Person`, `Post_Event_Report`, `Post_Event_Report_Attachment`, `Resource`, `Sponsor` |
| `php database/demo_seed.php` | OK — seeded `[DEMO]` dataset |
| Seeded rows | Club 2, Person 5, Event 6, Budget_Request 3, Expense 6, Sponsor 2, Event_Sponsor 3, Attendance 3, Resource 4, Event_Resource 2, Post_Event_Report 2, Panel_History 5 (history/audit/attachment tables 0) |
| Login POST (`robotics_member` / `oca_admin`) | HTTP 302 → `index.php` |
| Member pages | **16/16** HTTP 200, no PHP warnings/errors in output (dashboard, events, calendar, F2 approved + club request, F4 sponsors + event sponsors, F5 eligible + my reports, F6 events + active members, F7 resources + requests, F8 budget overview, F9 club panel) |
| OCA pages | **10/10** HTTP 200, no PHP warnings/errors in output (dashboard, event approvals, budget review, sponsors, reports, attendance, bookings, resources, expenses, panels) |
| `api_dashboard_stats.php` | `ok:true` for both CLUB and OCA sessions with live MySQL counts |
| `UI/login.php` / `UI/index.php` | HTTP 200 / 302 |
| Live write round-trip | POST to `portal/event_proposals.php` created `Event` row (`event_id=7`, `status=Pending`, venue `Test Hall`) in MySQL 8.4; test row then deleted |
| PHP server log after fixes | no new fatal errors/warnings |

All edited PHP files pass `php -l`.

---

## 4. Notes
- No MariaDB references remain in PHP/config/runtime code. Remaining mentions are only historical (this report, the backup dump header, and the kept old datadir path).
- MySQL root uses `auth_socket` on Ubuntu (admin access via `sudo mysql`); the web app uses the dedicated `club_portal_app` account from `config/db.local.php`.
- Run the portal with `./start_portal.sh` → `http://127.0.0.1:8000`. MySQL auto-starts on boot.
- Optional cleanup (not required): `sudo apt purge 'mariadb-*'` removes residual config entries (`rc`), and `/var/lib/mysql.mariadb.bak` + `backups/` can be deleted once you're satisfied.
