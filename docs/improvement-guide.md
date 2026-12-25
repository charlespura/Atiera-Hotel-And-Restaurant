# What to Improve Next

This is the current list of improvements for the Laravel 13 app on `main`, from a code review on 15 December 2026.
The older guides written for the plain-PHP app are in [archive/](archive/) and are kept as history only.

Each item says what is wrong, where it is, why it matters and a rough size (small: up to a day, medium: one to three
days). Line references can move after edits.

## 1. Money actions that can post twice

- **What is wrong:** some actions check the order, reservation or balance first, then save in a separate step with no
  row lock. Two clicks, or two people at once, can both pass the check.
- **Where:** `FrontDeskService::refundBalance()` reads the folio balance outside any lock
  (`app/Core1/Hotel/FrontDeskService.php`). `PosService::voidOrder()` and `discount()` save without re-reading the
  order (`app/Core2/Restaurant/PosService.php`), and `PosController::requireOpenOrder()` checks the status without a
  lock, so a void and a payment can cross. `ReservationService::cancel()` and `deposit()` have the same gap.
- **Why it matters:** a refund can be paid twice, or a bill can be voided just after it was paid, and the journal no
  longer matches the cash.
- **What to do:** follow the pattern already in `ReservationService::assign()` and `modify()`: inside `Db::tx`, lock
  the row, read it again, and throw `RuleViolation` if it changed. Add a Feature test per action that runs it twice.
- **Size:** medium.

## 2. Scheduled jobs need the scheduler running

- **What is wrong:** the nine jobs in `routes/console.php` (backup, email and Discord notifications, approval
  escalation, helpdesk SLA, reminders, lost and found expiry, HR1 retention, attendance exceptions) only run when
  something starts Laravel's scheduler. A fresh install has nothing set up.
- **Why it matters:** without it there are no backups, no emailed notifications and no escalations.
- **What to do:** add the one cron line on every server ([setup guide](setup.md#6-keep-the-two-background-jobs-running)). Settings → System
  status shows each job as "Not run yet" or "Late" until it runs.
- **Size:** small (setup only, no code).

## 3. Hotel stay and restaurant sale flows are only tested against the old code

- **What is wrong:** the CI step "Department flow checks" runs `legacy/tests/database/*-flow-database.php` from the
  last commit that had `legacy/`, and those scripts load the old code (`legacy/app/Core1/core1.php` and so on). The
  Laravel side has a few small feature tests for CORE1 and CORE2, and `tests/Database/MigratedWorkflowsTest.php` covers
  FIN, LOG1 and LOG2, but nothing runs a full hotel stay or a full POS sale through the Laravel services. HR2 and LOG2
  have no Feature tests.
- **Why it matters:** a break in check-in, folio, check-out or POS closing would not fail CI.
- **What to do:** port the hotel-stay and restaurant-order flows into `tests/Database` (reservation → check-in →
  charges → payment → check-out → journal; POS open → add → send → discount → close → journal).
- **Size:** medium.

## 4. CI does not run the code style and type checks

- **What is wrong:** CLAUDE.md lists `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` and `npm run check`, but
  `.github/workflows/ci.yml` runs none of them.
- **Why it matters:** style drift and type errors land on `main` unnoticed.
- **Size:** small to add, more if the checks fail today.

## 5. Most lists load every row

- **What is wrong:** only a handful of the 184 React pages use `DataTable`'s server paging. For example, the "All" tab
  of reservations (`ReservationService::list()`) has no limit.
- **Why it matters:** fine with demo data, slow after a year of real use.
- **What to do:** add server paging to the busiest lists first (reservations, POS orders, journals, attendance).
- **Size:** medium.

## 6. Guest emails are sent during the request

- **What is wrong:** reservation and check-out emails are sent with `Mail::html()` inside the request
  (`ReservationService::sendGuestMail()`, `FrontDeskService::checkOut()`), and `QUEUE_CONNECTION=sync`.
- **Why it matters:** with a real mail server, a slow or failing send slows down or breaks check-out.
- **What to do:** queue the mail, or hand it to the existing email notification job.
- **Size:** small to medium.

## 7. Confirm the old secrets were changed

- **What is wrong:** the [archived security audit](archive/security-audit.md) found live passwords and API keys in
  the old code and in git history. Its checklist still shows "Rotate every secret" as not done.
- **Why it matters:** moving a secret into `.env` does not hide it from git history. Only a new value protects it.
- **What to do:** confirm the database password, reCAPTCHA keys, camera password and Google keys were replaced, then
  tick it off here.
- **Size:** small.
