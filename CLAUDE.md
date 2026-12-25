# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

ATIERA Hotel & Restaurant ERP: one Laravel 13 app (PHP 8.3) with Inertia 3 + React 19 + TypeScript, on a single
MariaDB database `atiera_db`. It covers ten departments (HR1–HR4, CORE1, CORE2, LOG1, LOG2, FIN, ADM) plus shared
pages. It was ported page by page from an older plain-PHP app (`legacy/`, now deleted; `docs/archive/Laravel13.md` is
the record of the move). Development is local XAMPP at `/Applications/XAMPP/xamppfiles/htdocs/AtieraHotelAndRestaurant`, served
from `public/`. Docker (`docker-compose.yml`) is an alternative. `docs/setup.md` is the install guide. There is no live server.

`laravel-13` was merged into `main`, and `main` is the only working branch. `docs/archive/UIux.md` is a finished plan
written before the merge; the note at its top says how its branch steps read now.

## Commands

```sh
composer install && npm ci
npm run dev                      # Vite dev server (vite-plus, `vp`)
npm run build                    # build React pages + app.css into public/build

php artisan test --parallel --testsuite=Feature       # main PHP suite (Pest, on MariaDB; XAMPP's must be running)
php artisan test tests/Feature/Hr3/Claims             # one folder
php artisan test --filter=ClaimsBudgetSummaryTest     # one class or test name
npm run test:js                  # node --test tests/js/*.test.cjs (shipped browser scripts, face service, AI budget)

vendor/bin/pint --parallel       # PHP format (composer lint); --test to check only
vendor/bin/phpstan analyse       # Larastan level 7 (composer types:check)
npm run check                    # JS/TS lint + format check (vp check); check:fix to apply
npm run types:check              # tsc --noEmit
```

`composer test` runs pint --test, phpstan and `artisan test` together. Run Prettier/format fixes only on files you
created or changed: an earlier reformat of whole existing `.tsx` files was reverted.

CI's "Code style and types" job runs PHPStan (`phpstan-baseline.neon` lists only six errors in unused starter-kit files),
`vp lint` on every file (warnings fail), and Pint / `vp fmt --check` on the files a push adds. Older files are not
formatted yet, so `pint --test` and `npm run check` over the whole repo still report them.

The MariaDB suite (`tests/Database`) is skipped unless `ATIERA_MARIADB_TEST=1` is set and Laravel points at a
disposable, seeded MariaDB. Some of its tests compare results with the old code and also need `LEGACY_ROOT`.
CI (`.github/workflows/ci.yml`) sets all of this up. It also installs a fresh database from `database/schema/` plus
every `database/migrations/*.sql`, applied twice, so every SQL migration must be safe to rerun. After that it loads
every seed in `database/seeds/` and renders every React page with real props (`npm run test:react`).

## Architecture: one name, every layer

Each page uses the same department (`hr3`) and module (`claims`) names in every layer, so one page's files are
easy to find:

| Layer | Path |
|---|---|
| Route | `routes/departments/<dept>.php` (loaded by `routes/web.php`) |
| Controller | `app/Http/Controllers/<Dept>/<Module>/` |
| Service (business rules + SQL) | `app/<Dept>/<Module>/` |
| React page | `resources/js/pages/<dept>/<module>/<page>.tsx` |
| Tests | `tests/Feature/<Dept>/<Module>/`, `tests/Database/<Dept><Module>*Test.php` |

`app/Shared/` holds pages every department uses (RBAC, approvals, notifications, helpdesk, settings, GM dashboard).
`app/Support/` holds the building blocks, `app/System/` holds backups and scheduled-job status, and `app/Services/`
holds Chatbot, Kiosk and Careers. Guest sites have their own route files (`booking.php`, `careers.php`, `kiosk.php`).

How a request flows (details in `docs/architecture.md`):
1. Middleware in `bootstrap/app.php` runs first: `session.checks` (disabled account, idle timeout, forced password
   change or 2FA set-up), appearance, Inertia shared props, the audit trail and Live Office presence.
2. The route adds `permission:<a>,<b>` (any one of them) and `step-up` (asks for the password again) on risky actions.
3. The controller stays thin. It calls the service and answers with `Inertia::render('<dept>/<module>/<page>', ...)`,
   a redirect with a flash message, or a file.
4. The service enforces the rules. When a rule says no, throw `App\Exceptions\RuleViolation('message for the user')`.
   It becomes a red message on the page, or a 422 JSON response.

Key conventions:
- **Data access is plain SQL** through `App\Support\Db` (`all`, `one`, `val`, `exec`, `tx`), not Eloquent (the only
  models are User, Employee and Applicant). Sensitive HR fields are encrypted with `HR_DATA_KEY` through
  `App\Support\FieldCrypto`. A copied database needs the same key or those fields cannot be read.
- **Access**: roles, permissions and scope (`own` / `department` / `all`) live in the `roles`, `permissions`,
  `role_permissions` and `user_roles` tables, read through `App\Support\Access` (`can()`, `scope()`, `for()`).
  Routes check that the person holds a permission. Services check the scope again on every read and write, so
  hiding a button is never the only guard. Never check by role name; check permissions only.
  `App\Shared\Navigation\PageAccess` decides which pages a link may open (notifications, search, chatbot).
- **Page list**: every staff page is one row in `resources/data/pages.php` (heading, module tabs, who may open it).
  `Shell` and `PageAccess` read it. A new page goes there once; `PageListTest` fails if a staff route, a sidebar
  link, a module tab, a search entry or a chatbot page is missing from it. Controllers never use `App\Support\Db`
  (`ArchitectureTest`); queries live in the department's services and query classes.
- **Old addresses**: old `.php` URLs (in QR codes, notifications, bookmarks) still redirect. They are routes in the
  department files or entries in `resources/data/legacy-addresses.php`, answered by `LegacyAddressController`.
  Keep them working.
- **Shared services**: audit trail (`App\Support\Audit\AuditTrail`), notifications (`App\Support\Notifications\Notifier`,
  with links and icons in `App\Shared\Notifications\NotificationRoutes`; each one with alerts on is also queued as an
  email, `App\Shared\Notifications\SendNotificationEmail`, sent by `php artisan queue:work`), approvals inbox (`App\Shared\Approvals`),
  uploads and private files (`App\Support\Files\UploadStore`, `App\Support\PrivateFile`, stored under
  `storage/private/hr`), and password-protected Excel/PDF exports (`App\Support\Exports`).
- **Schema changes**: `database/schema/atiera_db.sql` is the base snapshot. The dated `.sql` files in
  `database/migrations/` are history every install has already applied; new ones must be safe to rerun.
- **Scheduled jobs** are listed in `routes/console.php`, run through `php artisan schedule:run`, and each records
  its last run for Settings → System status (`App\System\CronJobs`). Nothing is set up in the local crontab.

## Frontend

- Staff pages render inside one persistent layout (`resources/js/layouts/app-layout.tsx` plus
  `components/shell/`). The sidebar menu (`components/shell/sidebar.tsx`) is built from `auth.permissions`. Shared
  props come from `HandleInertiaRequests`.
- Styling comes from main's original CSS in `public/assets/css/` (`theme.css`, `app.css`, `components.css`,
  `sidebar.css`, `hr-modules.css`, ...), loaded by `resources/views/app.blade.php`. Use its class names (`hr-card`,
  `hr-input`, `ui-button`, `ui-table`, `hr-badge-*`). Corners and gaps are the `--corner-*` and `--gap-*`
  values at the top of `components.css`. Dark mode uses `data-theme="dark"` on `<html>`. Check new
  screens in light mode, dark mode and at phone width.
- Use the shared components in `resources/js/components/erp/` before writing new ones: `DataTable` (supports
  server-side paging), `Panel`, `Stats`, `Field`, `Select`, `Tabs`, `Pills`, `RowAction`, `FormModal` (small edit
  forms open as modals), `StepForm` (longer forms, a few fields per step), `List`, `EmployeePicker` (searchable; use
  it for every employee field), `ExportLinks` and `positionsOf`. Shell pieces such as the step-up dialog and confirm dialog are in `components/shell/`. Helpers are
  in `resources/js/lib/`.
- `resources/js/routes/`, `actions/` and `wayfinder/` are generated by Wayfinder; do not edit them. The Vite plugin
  regenerates them; to do it by hand, run `php artisan wayfinder:generate --with-form`.
- A few pages are still Blade (sign-in, booking site, kiosk, Live Office, clock-in camera, export downloads). They
  load assets listed in `resources/data/page-assets.php`.
- **Two languages (English and Filipino)**: every text a person reads goes through `t('English text')` /
  `tc(...)` from `@/lib/i18n` in React and `__('English text')` in PHP, and gets its line in `lang/fil.json` (English
  as the key). Call `t()` while rendering, never at the top of a module. Staff-typed data, codes and names stay as
  they are. `TranslationKeysTest` fails when a key has no Filipino. Dates and money use `@/lib/format`, which follows
  the language. See `docs/translation.md` for the glossary and rules.

## Adding a page

Add the service, controller, route with `permission:`, React page and Feature test, following the layer table
above. Then add the page to the sidebar and, if ATIERAbot should find it, to `resources/data/hr-module-pages.php`.
The chatbot follows the same RBAC as the pages.

## Feature tests

Tests in `tests/Feature` run on MariaDB, on the server in `.env`, but never in `atiera_db`: `tests/TestCase.php` gives
each process its own `atiera_feature_test_<n>` and empties it before every test. There is no full schema, so each test
class creates only the tables it needs in `setUp()` with `Schema::create(...)`, and calls `$this->withoutVite()`. Copy
an existing test in the same module as a starting point. `NOW()` and `CURDATE()` follow `travelTo()`. MariaDB returns
`SUM()` and decimals as text, so cast counts to `int` in the service. SQLite is not used anywhere.

CI records the SQL the app runs in these tests (`tests/SqlRecorder.php`) and checks it against the installed schema
(`tests/Database/RecordedSqlTest.php`), so a column that only exists in a test's own table fails there.

## Other parts

- `python/face_service/`: local face-recognition service for camera clock-in (YuNet, SFace and MediaPipe; no
  external face API). `php artisan face:switch` turns it on and off.
- `resources/js/lib/live-office/`: the 3D hotel of the Live Office page (three.js). Only that page may import it
  (`tests/js/live-office.test.cjs`). `docs/live-office.md` says how it is built; `tools/live-office/` makes its files.
- `docs/`: one guide per department and topic (`folder-map.md`, `architecture.md`, `ui-architecture.md`, `login-security.md`, ...).
