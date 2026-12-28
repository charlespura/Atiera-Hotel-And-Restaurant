# What to Improve Next

This is the current list of improvements for the Laravel 13 app on `main`, from a code review on 15 December 2026.
The older guides written for the plain-PHP app are in [archive/](archive/) and are kept as history only.

Each item says what is wrong, where it is, why it matters and a rough size (small: up to a day, medium: one to three
days). Line references can move after edits.

**Status on 29 December 2026**, each one checked in the code:

| Item | Status |
| --- | --- |
| 1. Money actions that can post twice | Fixed for the hotel and the POS. Banquets are still open |
| 2. Scheduled jobs need the scheduler running | Open: a step to do on each server |
| 3. Hotel stay and restaurant sale tests | Fixed |
| 4. Code style and type checks in CI | Fixed. Older files are still not formatted |
| 5. Most lists load every row | Partly fixed: 7 lists load page by page |
| 6. Guest emails sent during the request | Fixed for guests. Account emails and Docker are still open |
| 7. Confirm the old secrets were changed | Open: only the owner can confirm it |

## 1. Money actions that can post twice

- **Fixed (15 December):** `FrontDeskService::refundBalance()`, `ReservationService::cancel()` and `deposit()`,
  `PosService::voidOrder()` and `discount()` now lock the row inside `Db::tx`, read it again and stop if it changed.
  Tests send a refund, a deposit and a void twice (`ReservationsAndFrontDeskTest`, `PosKitchenQrTest`).
- **Still open:** banquets have the same gap. `BanquetService::deposit()`, `complete()` and `cancel()`
  (`app/Core2/Restaurant/BanquetService.php`) check the event before the transaction and never lock it.
- **Why it matters:** a double click can record a banquet deposit twice or bill the same event twice. (A refund is safe:
  the ledger posts it once per event.)
- **What to do:** lock the `rest_events` row and read it again, as the hotel and the POS do, use a form key for the
  deposit, and add a test that sends each action twice.
- **Size:** small.

## 2. Scheduled jobs need the scheduler running

- **What is wrong:** the ten jobs in `routes/console.php` (backup, email and Discord notifications, approval
  escalation, helpdesk SLA, reminders, lost and found expiry, loyalty, HR1 retention, attendance exceptions) only run
  when something starts Laravel's scheduler. A fresh install has nothing set up.
- **Why it matters:** without it there are no backups, no reminders and no escalations.
- **What to do:** add the one cron line on every server ([setup guide](setup.md#6-keep-the-two-background-jobs-running)). Settings → System
  status shows each job as "Not run yet" or "Late" until it runs.
- **Size:** small (setup only, no code).

## 3. Hotel stay and restaurant sale flows are only tested against the old code

- **Fixed:** Feature tests now run these flows through the Laravel services. `ReservationsAndFrontDeskTest` and
  `StayBillTest` cover a reservation, check-in, night audit, charges, payment and check-out. `PosKitchenQrTest`,
  `BillPapersTest` and `SaleCloserTest` cover a POS order from opening to payment and its journal entries. HR2 and LOG2
  have Feature tests too, and CI checks the SQL of all of them against the installed schema (`RecordedSqlTest`).
- The CI step "Department flow checks" still runs the old scripts as well.

## 4. CI does not run the code style and type checks

- **Fixed (15 December):** the CI job "Code style and types" runs PHPStan level 7, the frontend linter on every file,
  and the format checks (Pint and `vp fmt`) on the files a push adds.
- **Left as it is on purpose:** older files were never formatted, so `vendor/bin/pint --test` and `npm run check` over
  the whole repo still report them.

## 5. Most lists load every row

- **Fixed:** reservations, the general ledger's journals, the attendance log, stock movements, the audit trail, the
  user log and the notification list load one page at a time. The POS screen loads open orders only.
- **Still open:** most other lists load every row, for example the collections in FIN receivables
  (`ReceivablesQueries::collections()`).
- **Why it matters:** fine with demo data, slow after a year of real use.
- **What to do:** add server paging to the lists that grow every day first, starting with collections.
- **Size:** medium.

## 6. Guest emails are sent during the request

- **Fixed (28 December):** reservation, table, kiosk, loyalty, Lost & Found, job offer and welcome emails go through the
  queue (`App\Support\Mail\SendGuestEmail`), and so does the final bill at check-out (`SendBillEmail`). They need
  `php artisan queue:work` running. The loyalty points code is still sent at once on purpose, because the desk must know
  whether it went out.
- **Still open:** account emails (verify, password reset, staff sign-in codes) and the HR4 diagnostics email are sent
  during the request. Docker also sets `QUEUE_CONNECTION: sync` in `docker-compose.yml`, so there every email still is.
- **Why it matters:** with a slow mail server, those pages wait.
- **What to do:** queue the account emails that can wait, and run a queue worker in Docker.
- **Size:** small.

## 7. Confirm the old secrets were changed

- **What is wrong:** the [archived security audit](archive/security-audit.md) found live passwords and API keys in
  the old code and in git history. Its checklist still shows "Rotate every secret" as not done.
- **Why it matters:** moving a secret into `.env` does not hide it from git history. Only a new value protects it.
- **What to do:** confirm the database password, reCAPTCHA keys, camera password and Google keys were replaced, then
  tick it off here.
- **Size:** small.
