# The database: atiera_db

Since 2026-11-29 every department's tables live in **one database, `atiera_db`**. Before that the system used two databases that came from how HR3 started:

| Old database | What it held |
| --- | --- |
| `hr3_maindbhr3` | Accounts, roles and permissions, attendance, shifts, leave, claims, timesheets, notifications, audit trail (the original HR3) |
| `hr3_employeedbhr3` | Employees, departments, positions, and every module built after 2026-11-20 (HR1, HR2, HR4, ADM, LOG1, FIN, CORE1, CORE2, LOG2, Diagnostic Scheduling) |

All 181 tables were copied into `atiera_db` with their data, the 4 triggers and the claims view. Table names did not change. The employee database's leftover copies of `users` (empty) and `permissions` (4 old rows such as `employees:view`) were not copied: the real ones are the main database's. The 7 foreign keys that pointed from one database to the other now point inside `atiera_db`.

## Settings

One set of settings in `.env` (see [.env.example](../.env.example)):

```
LOCAL_DB_HOST=localhost
LOCAL_DB_USER=root
LOCAL_DB_PASS=
LOCAL_DB_NAME=atiera_db

PROD_DB_HOST=localhost
PROD_DB_USER=...
PROD_DB_PASS=...
PROD_DB_NAME=atiera_db
```

`LOCAL_*` applies when `APP_ENV=local`, `PROD_*` otherwise. The old `LOCAL_MAIN_DB_*`, `LOCAL_EMP_DB_*`, `PROD_MAIN_DB_*` and `PROD_EMP_DB_*` keys are no longer read.

`hr_db_config()` in [app/Support/system/db.php](../app/Support/system/db.php) is the only place that reads these settings. No code names a database: every query uses plain table names (`users`, `employees`, `diag_requests`…), so the database can be called anything, for example a hosting panel's `u123_atiera`.

## How code reaches the database

Every department uses [app/Support/system/db.php](../app/Support/system/db.php): one shared connection per request, opened on first use, and prepared statements for every value.

```php
require_once APP_ROOT . '/app/Support/system/db.php';   // pages that load bootstrap/app.php or app/Support/system/hr.php already have it

$rows  = hr_all('SELECT * FROM leave_requests WHERE employee_id = ? AND status = ?', [$employeeId, 'Pending']);
$row   = hr_one('SELECT * FROM employees WHERE employee_id = ?', [$employeeId]);          // or null
$count = hr_val('SELECT COUNT(*) FROM shifts WHERE department_id = ?', [$departmentId]); // or null
$saved = hr_exec('UPDATE holidays SET name = ? WHERE id = ?', [$name, $id]);             // affected rows
$newId = hr_db()->insert_id;
hr_tx(function (mysqli $db) { /* several writes: all saved, or none */ });
```

- A failed query throws `mysqli_sql_exception`; it never returns `false`.
- Values bind by PHP type: `int` as a number, `float` as a decimal, `bool` as 0/1, everything else as text. Cast first (`(int) $id`) when a column is a number. Employee and user ids are text.
- Numbers come back as PHP numbers (`29`, not `"29"`), so JSON shows `29`. DECIMAL columns stay text (`"8.50"`).
- Never close `hr_db()`: every part of the request shares it. Large older files keep their `mysqli` code on it (`$conn = hr_db();`).
- `hr_db_config()` returns only the settings, for code that needs its own short connection on purpose: the audit trail (survives a page's rolled-back transaction), exports, the sign-in session check, System Health's live check and the heartbeats (fail silently).

The old `config/database/main.php` and `config/database/employee.php` were removed on 2026-12-02. Code that still has `include '.../config/database/main.php'` must change to `require_once APP_ROOT . '/app/Support/system/db.php'` and `hr_db()`.

## New installation

1. Create the database: `CREATE DATABASE atiera_db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;`
2. With `atiera_db` selected, import [database/schema/atiera_db.sql](../database/schema/atiera_db.sql), then every file in `database/migrations/` in filename order.
   - phpMyAdmin: click **atiera_db** in the left list first, then **Import**. The SQL files contain no `USE` line, so they go into whichever database is selected.
   - Terminal: `mysql -u root atiera_db < database/migrations/<file>.sql`
3. Demo data (optional, never on the live server): the files in `database/seeds/`, the same way. The README lists the order.

Docker does steps 1–2 by itself on the first start (`MARIADB_DATABASE: atiera_db` in [docker-compose.yml](../docker-compose.yml)).

Checked on 2026-11-29: a brand-new database built this way runs every migration and every demo seed without an error, and has every table and column of the working database. The only differences are leftovers the code no longer uses: three old tables (`holiday_observances`, `report_passwords`, `sso_used_tokens`) exist only in the working database, and the old `users.firebase_uid` column only in a new one. Columns and tables that were once added by hand come from `20261124_hr3_core_columns.sql` and `20261124_hr3_core_tables.sql`.

## Moving the live server

The live server still has the two old databases until you move it. Do it in a quiet hour:

1. **Back up** both old databases (hosting panel → phpMyAdmin → Export, or `mysqldump`).
2. **Create** the new database in the hosting panel (many hosts add a prefix, e.g. `u123_atiera`) and give the site's database user all privileges on it.
3. **Copy the tables**, the same way it was done locally:
   - Export `hr3_employeedbhr3` **without** the tables `users` and `permissions`, and export `hr3_maindbhr3` completely.
   - In both exported files, remove the database prefixes `` `hr3_employeedbhr3`. `` and `` `hr3_maindbhr3`. `` from the foreign keys and the view (not from data rows).
   - Import the employee file first, then the main file, into the new database.
   - Compare the table count and a few row counts with the old databases.
4. **Change `.env`** on the server: replace the `PROD_MAIN_DB_*` and `PROD_EMP_DB_*` lines with `PROD_DB_HOST`, `PROD_DB_USER`, `PROD_DB_PASS` and `PROD_DB_NAME` (the new database's full name).
5. **Upload the code** and open the site: sign in, open a few pages in each department, file and approve one request.
6. Keep the old databases for a while as a fallback; drop them when you are sure.

## Rolling back (this computer)

The two old databases were left untouched. To go back: restore the old `.env` database lines (`LOCAL_MAIN_DB_*` and `LOCAL_EMP_DB_*`) and check out the code from before the merge. Anything saved in `atiera_db` after the merge is not in the old databases.
