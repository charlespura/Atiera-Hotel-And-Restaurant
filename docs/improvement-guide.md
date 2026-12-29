# What to Improve Next

This is the current list of improvements for the Laravel 13 app on `main`, from a code review on 15 December 2026.
The older guides written for the plain-PHP app are in [archive/](archive/) and are kept as history only.

Each item says what is wrong, where it is, why it matters and a rough size (small: up to a day, medium: one to three
days). Line references can move after edits.

**Status on 29 December 2026**, each one checked in the code:

| Item | Status |
| --- | --- |
| 1. Money actions that can post twice | Fixed for the hotel, the POS and Banquets |
| 2. Scheduled jobs need the scheduler running | Fixed for local work (`php artisan dev`). Still a step to do on each server |
| 3. Hotel stay and restaurant sale tests | Fixed |
| 4. Code style and type checks in CI | Fixed. Older files are still not formatted |
| 5. Most lists load every row | Fixed for the lists that keep growing |
| 6. Guest emails sent during the request | Fixed. The Docker worker has not been run yet |
| 7. Confirm the old secrets were changed | Done, confirmed by the owner on 29 December 2026 |

## 1. Money actions that can post twice

- **Fixed (15 December):** `FrontDeskService::refundBalance()`, `ReservationService::cancel()` and `deposit()`,
  `PosService::voidOrder()` and `discount()` now lock the row inside `Db::tx`, read it again and stop if it changed.
  Tests send a refund, a deposit and a void twice (`ReservationsAndFrontDeskTest`, `PosKitchenQrTest`).
- **Fixed (29 December):** `BanquetService` saves each Banquets action once when it is sent twice. `BanquetsTest` sends
  them twice.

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

## 5. Most lists load every row — fixed

- **Fixed:** the lists that keep growing for the whole hotel load one page at a time, with a search on the server:
  - FIN invoices, collections, customers, supplier bills and past payments, and the general ledger's journals
  - LOG1 purchase orders, purchase requests, documents, stock requests, work orders and stock movements; LOG2 trips
  - HR3 attendance log and shift requests; HR4 check-up requests
  - CORE1 reservations, guests, feedback, loyalty members and lost and found history; CORE2 banquets
  - the helpdesk queue, ADM records, the audit trail, the user log and the notification list

  The POS screen loads open orders only.
- **Left as it is on purpose:** lists that stay short (settings, types, suppliers, rooms), waiting lists (payments to
  approve) and lists of one person or one day still load every row.
- **For a new long list:** `App\Support\ListPage` in the service and `paging()` from `resources/js/lib/paged.ts` in the
  page. Add the list to `tests/Database/LongListsTest.php`.
- **Good to know:** clicking a column heading sorts only the page on screen.

## 6. Guest emails are sent during the request

- **Fixed (28 December):** reservation, table, kiosk, loyalty, Lost & Found, job offer and welcome emails go through the
  queue (`App\Support\Mail\SendGuestEmail`), and so does the final bill at check-out (`SendBillEmail`). They need
  `php artisan queue:work` running. The loyalty points code is still sent at once on purpose, because the desk must know
  whether it went out.
- **Fixed (29 December):** the account links (verify and password reset for staff, guests and applicants), the new
  sign-in alert and the HR4 referral email (`SendReferralEmail`) go through the queue too. Docker has a `queue` container
  that sends them.
- **Left as it is on purpose:** the sign-in code and the staff invite or one-time password are sent at once, because the
  page must know whether they went out.
- **To check:** the Docker change was written without Docker at hand. Run `docker compose up --build -d` once and see that
  the `queue` container stays up.

## 7. Confirm the old secrets were changed

- **Done (29 December):** the owner confirmed that all the old passwords and keys were replaced. This is on the owner's
  word; it cannot be checked from the code.
- **Why it mattered:** the [archived security audit](archive/security-audit.md) found live passwords and API keys in the
  old code and in git history. Moving a secret into `.env` does not hide it from git history. Only a new value protects it.
