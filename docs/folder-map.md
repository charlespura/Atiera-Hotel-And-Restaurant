# Folder map

ATIERA is one Laravel 13 app with Inertia and React. Every layer uses the same department (`hr3`) and module
(`claims`) names, so if you know the department and module, you know where every file of a page is.
[architecture.md](architecture.md) has the longer description; [Laravel13.md](archive/Laravel13.md) records how each page
moved from the old PHP app.

## One page, every layer

Example: HR3 claims (`/hr3/claims/claims`).

| Layer | Where |
|---|---|
| Address | `routes/departments/hr3.php` (an old `.php` address redirects from the same file or from `resources/data/legacy-addresses.php`) |
| Controller | `app/Http/Controllers/Hr3/Claims/ClaimsController.php` |
| Rules (service) | `app/Hr3/Claims/ClaimService.php`, `ClaimWorkflow.php` |
| Page | `resources/js/pages/hr3/claims/claims.tsx` |
| Tests | `tests/Feature/Hr3/Claims/` (own small tables) and `tests/Database/Hr3Claims*Test.php` (installed demo database) |

## Departments

| Folder | Department |
|---|---|
| `Hr1` … `Hr4` | Talent acquisition, talent development, workforce (time, leave, claims), compensation and payroll |
| `Core1`, `Core2` | Hotel front office, Lost & Found and guest loyalty, restaurant |
| `Log1`, `Log2` | Procurement and inventory, fleet |
| `Fin` | Financials |
| `Adm` | Administrative (documents, legal, visitors) |
| `Shared` | Pages every department uses: users and roles, approvals, notifications, helpdesk, settings, the GM dashboard |

The same names are used under `app/`, `app/Http/Controllers/`, `routes/departments/` (lowercase),
`resources/js/pages/` (lowercase) and `tests/Feature/`.

## The rest of the repository

| Folder | What goes there |
|---|---|
| `app/Support/` | What every page uses: `Db`, `Access` (permissions), audit trail, notifications, settings, field encryption, uploads, exports, sign-in helpers |
| `app/System/` | Backups, scheduled-job status (`CronJobs`), System status |
| `app/Services/` | Services without a department: `Chatbot/` (ATIERAbot), `Kiosk/`, `Careers/` |
| `app/Console/Commands/` | `php artisan` commands: the scheduled jobs, backups, the chatbot evaluation, the operations demo |
| `app/Http/Middleware/` | Session checks, permissions (`permission:`), step-up, audit, presence |
| `app/Exceptions/` | `RuleViolation` (a rule said no; its message is shown to the person), `StepUpRequired` |
| `config/` | Laravel settings; `config/atiera.php` holds the app's own (data key, data folder, backups) |
| `routes/` | `web.php` loads `departments/*.php`; `auth.php`, `booking.php`, `careers.php`, `kiosk.php` for sign-in and the guest sites; `console.php` is the schedule |
| `resources/js/` | React: `pages/`, `layouts/` (sidebar, header), `components/`, `lib/`; `routes/`, `actions/` and `wayfinder/` are generated |
| `resources/views/` | The few Blade pages: sign-in, booking site, kiosk, Live Office, export downloads, the clock-in camera page |
| `resources/data/` | Lists in PHP: old addresses, shared page assets, help guides, the chatbot's page catalog |
| `resources/chatbot/` | ATIERAbot knowledge and its evaluation set |
| `database/` | `schema/` snapshot, `migrations/` (dated `.sql` files and Laravel's `.php` ones), `seeds/` demo data |
| `storage/` | Backups, reports, chatbot data, scheduled-job status, private staff files (`private/hr`) |
| `public/` | The web root: `index.php`, `build/` (Vite), `assets/` (shared browser files), `picture/`, uploads |
| `python/face_service/` | The local face service for clock-in |
| `tests/` | `Feature/` (MariaDB, own small tables), `Database/` (installed demo database, opt-in), `js/` (`npm run test:js`), `ci/` (scripts CI runs on the demo database), `Fixtures/` |
| `docker/`, `Dockerfile`, `docker-compose.yml` | The Docker set-up |
| `docs/` | Guides per department and topic |

## Adding a new page

1. Put the rules in a service under `app/<Dept>/<Module>/`. Throw `App\Exceptions\RuleViolation` with the message the
   person should see when a rule says no.
2. Add a controller under `app/Http/Controllers/<Dept>/<Module>/` that renders with
   `Inertia::render('<dept>/<module>/<page>')`.
3. Add the routes to `routes/departments/<dept>.php` inside the signed-in group, with `permission:` middleware. The
   service checks the scope again.
4. Add the React page under `resources/js/pages/<dept>/<module>/`.
5. Add it to the sidebar (`resources/js/components/shell/sidebar.tsx`) and, if the chatbot should find it, to
   `resources/data/hr-module-pages.php`.
6. Add feature tests under `tests/Feature/<Dept>/`.
