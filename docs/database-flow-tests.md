# Department flow tests

One database test per department ran that department's main process with the demo accounts, through the old PHP
service classes, and checked the business rules: who may approve what, budgets, stock, the ledger. Each runs inside
one transaction that is rolled back at the end, so nothing it does stays in the database.

Since Phase 9 these scripts live only in commit `230cec6` (the last one with `legacy/`). CI unpacks that copy and
runs them on its fresh demo database after every push ([ci.yml](../.github/workflows/ci.yml)), as a check that the
current database still suits them. The Laravel pages' own flows are tested in
`tests/Database/MigratedWorkflowsTest.php` (MariaDB suite) and the department tests under `tests/Feature/`.

```sh
git worktree add ../atiera-legacy 230cec6
cd ../atiera-legacy/legacy && composer install
ATIERA_DB_TEST=1 APP_ENV=local LOCAL_DB_NAME=<copy> php tests/database/purchase-to-pay-flow-database.php
```

| Test | Department | What it walks through |
|---|---|---|
| `purchase-to-pay-flow-database.php` | LOG1 + FIN | Purchase request → department head (never the requester) → budget check and commitment → quotation and PO → PO approval above the limit (never the buyer) → receiving (partial, then the rest; stock and GRNI) → supplier bill with the 3-way match → voucher approval (never the preparer) → release |
| `hotel-stay-flow-database.php` | CORE1 | Reservation rules → deposit → room assignment → check-in only to a clean room (ID stored encrypted) → folio charge and discount → night audit once per night → check-out only at a zero balance → room to housekeeping |
| `restaurant-order-flow-database.php` | CORE2 | One open order per table → dishes → kitchen display steps → void and big discounts need a manager → cash at least the total → room service charged to a guest folio → whole order voided |
| `fleet-trip-flow-database.php` | LOG2 | Trip request rules → approval (seats, no double booking) → odometer → fuel posted to FIN → guest transfer fee on the folio → cancel only before the start |
| `recruitment-flow-database.php` | HR1 | Manpower request (never approved by the requester, FIN salaries budget) → posting → screening → interview (front desk pre-registration) and panel scores → offer approved by someone else → requirements → hiring once |
| `talent-development-flow-database.php` | HR2 | Training session (ADM room size and double booking, FIN training budget committed and released, capacity, attendance) → competency self and official ratings → Self-Service profile change approved by someone else |
| `administrative-flow-database.php` | ADM | Facility bookings (future only, size, overlaps, rejection note, cancel) → visitors in and out (host told) → records disposed only after retention |

Every test also checks that each journal entry it made balances. The shared helpers (sign in as a demo account,
`db_check`, `db_refuses`, the rollback) are in `legacy/tests/support/database-test.php` in that copy.

## What they do not cover

- **Pages.** They call the services directly, so a missing permission check or a broken form in a controller or view is
  not caught here. The feature tests under `tests/Feature/` check each page's permissions; use the browser for the rest.
- **Steps outside the staff app.** The careers portal application, the applicant accepting an offer, uploaded
  requirements and the ADM approval of a training room are written straight to the database.
- **Things outside the database.** Files, emails and Discord messages are not rolled back; the tests do not upload or
  delete files.
- **Old demo data.** They need a free room, a guest in house and an available vehicle and driver. CI loads fresh demo
  data every time; on an old local copy a test can fail because the data ran out, not because the code broke.

## Why `hr_tx()` joins an open transaction

The rollback works because `hr_tx()` and `erp_tx()` ([app/System/db.php](../app/System/db.php)) join a transaction that
is already open instead of starting a new one, and only the outermost call commits or rolls back. Starting a new one
would make MySQL commit the outer transaction silently, so a page that called `hr_tx()` inside `erp_tx()` would have
saved half of its work on an error.
