# Project architecture

ATIERA Hotel & Restaurant is one Laravel 13 app (PHP 8.3) with Inertia v3 and React. It uses the same MariaDB
database (`atiera_db`) the earlier plain-PHP version used: every table, status and setting stayed, and the old page
addresses still work. [folder-map.md](folder-map.md) lists where each kind of file lives; [ui-architecture.md](ui-architecture.md)
covers the screen layout. [Laravel13.md](archive/Laravel13.md) is the record of the move, page by page.

## A request, start to finish

1. Apache serves `public/` only. `public/index.php` is Laravel's own front door; the repository-level `.htaccess`
   keeps `/AtieraHotelAndRestaurant/...` addresses working on XAMPP ([public-root.md](public-root.md)).
2. Middleware in `bootstrap/app.php` runs first: the session checks (`session.checks`: a turned-off account, the idle timeout,
   a session signed out elsewhere, the forced password change or 2FA set-up), appearance, Inertia's shared props, the audit trail and Live Office presence.
3. The route in `routes/departments/<dept>.php` adds `permission:` (any of the listed permissions) and, for risky
   actions, `step-up` (the password again).
4. The controller in `app/Http/Controllers/<Dept>/<Module>/` reads the request and calls the service.
5. The service in `app/<Dept>/<Module>/` holds the rules: its SQL, checks, messages, audit action names and
   notifications. A rule that says no throws `App\Exceptions\RuleViolation`; Laravel turns it into a red message on
   the page (or a 422 JSON answer).
6. The controller answers with `Inertia::render('<dept>/<module>/<page>', [...])`, a redirect with a flash message, or
   a file.

## Old addresses

Every page had a `.php` address in the old app, and QR codes, documents, notifications and bookmarks still carry
them. A page's old address is a route in its department file that redirects (keeping the `?query`) to the Laravel
page; the rest are in `resources/data/legacy-addresses.php`, answered by `LegacyAddressController`. The old app shell
(`app.php?page=...`) is `SiteController::appShell`. Keep these as long as old links may exist.

## Access

Permissions and their scope (`own`, `department`, `all`) come from the `roles`, `permissions` and `user_roles`
tables. `App\Support\Access` reads them once per request: `scope()`, `can()` and `for()`. Routes check that a person
holds a permission; services check the scope on every read and write, so a hidden button is never the only guard.
`App\Shared\Navigation\PageAccess` decides which pages a person may open from a link (notifications, search, the
chatbot).

Every staff page is one row in `resources/data/pages.php`: its heading, the module whose tabs it shows, and who may
open it (`any` permissions, a scope `rule`, or `signed-in`). `App\Shared\Navigation\PageList` reads it for `Shell`
and `PageAccess`. `tests/Feature/Shared/Navigation/PageListTest.php` checks that every staff route is listed, that
the list and the route ask for the same permissions, and that the sidebar, module tabs, search and chatbot catalog
only link to listed pages.

## Data

Services and query classes use `App\Support\Db` (`all`, `one`, `val`, `exec`, `tx`) for plain SQL on Laravel's connection, so the queries
are the ones the old services ran. Controllers do not touch `Db` (`tests/Feature/ArchitectureTest.php`). New schema changes go into `database/migrations/` as Laravel migrations; the
dated `.sql` files there are the history every install already has, and `database/schema/` is the starting
snapshot. Sensitive HR fields are encrypted with `HR_DATA_KEY` (`App\Support\FieldCrypto`).

## Things every department uses

| What | Where |
|---|---|
| Audit trail | `App\Support\Audit\AuditTrail`, the `AuditRequest` middleware ([audit-trail.md](audit-trail.md)) |
| Notifications | `App\Support\Notifications\Notifier`; links and icons in `App\Shared\Notifications\NotificationRoutes` ([hr3-notifications.md](hr3-notifications.md)) |
| Approvals inbox | `App\Shared\Approvals` ([approvals.md](approvals.md)) |
| Uploads and private files | `App\Support\Files\UploadStore`, `App\Support\PrivateFile` (files under `storage/private/hr`) |
| Exports | `App\Support\Exports` (password-protected Excel and PDF, [report-exports.md](report-exports.md)) |
| Sign-in | Fortify, passkeys, QR and quick-code sign-in, step-up ([login-security.md](login-security.md)) |
| Chatbot | `App\Shared\Chatbot` ([chatbot.md](chatbot.md)) |

## Scheduled jobs and commands

`routes/console.php` is the schedule; run `php artisan schedule:run` every minute from cron (or Windows Task
Scheduler). The jobs are `hr3:attendance-exceptions`, `backup:run`, `hr1:retention`, `notifications:reminders`,
`lostfound:expire`, `loyalty:daily`, `approvals:escalate`, `notifications:discord`, `notifications:email` and
`helpdesk:sla-check`. Each records its last run for **Settings → System status** (`App\System\CronJobs`). Other commands:
`backup:tool`, `chatbot:eval`, `chatbot:quality-report`, `chatbot:review-cases`, `atiera:encrypt-sensitive-data`,
`hr3:private-files`, `face:switch`, `demo:operations` and `atiera:move-legacy-files` (moves stored files from an
older install's `legacy/` folder).

## Files on disk

Backups, reports, chatbot data, the jobs' status file and private staff files live under `storage/`
(`config('atiera.data_root')`, or `ATIERA_DATA_ROOT` to put them elsewhere). Claims, leave and kiosk uploads stay
under `public/hr3/...` at their old addresses; `public/.htaccess` stops scripts from running there.

## Guest sites and services

The booking site, careers portal, guest kiosk and document check have their own route files (`routes/booking.php`,
`careers.php`, `kiosk.php`) and use Blade or React pages without the staff layout. The Python face service
(`python/face_service`) runs beside the app for camera clock-in; `php artisan face:switch` starts and stops it.

## Building and testing

```sh
composer install
npm ci
npm run build            # Vite: React pages and app.css into public/build
php artisan test --exclude-testsuite=MariaDB
npm run test:js          # shipped browser scripts, the face service, the shared AI budget
```

The MariaDB suite (`tests/Database`) runs against a disposable seeded database with `ATIERA_MARIADB_TEST=1`; its
comparisons with the old code also need `LEGACY_ROOT` ([Laravel13.md](archive/Laravel13.md), Phase 9). CI
(`.github/workflows/ci.yml`) runs all of it and installs a brand-new database from the schema, every migration and
every demo seed. Docker builds the same app (`Dockerfile`, `docker-compose.yml`, [README](../README.md)).
