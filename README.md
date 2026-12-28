# ATIERA Hotel & Restaurant

ATIERA is a hotel and restaurant management system (ERP). One Laravel 13 app runs the hotel front desk, the
restaurant, HR from hiring to payroll, purchasing and inventory, the fleet, and the books, on one MariaDB database.
It also has a public guest website, a careers site, a lobby kiosk and an AI assistant (ATIERAbot) for staff.

It started as a plain PHP project and was moved page by page to Laravel 13, Inertia and React. The record of that move
is in [docs/archive/Laravel13.md](docs/archive/Laravel13.md).

![Staff dashboard](docs/screenshots/dashboard.png)

| | |
| --- | --- |
| ![Sign-in page](docs/screenshots/sign-in.png) | ![GM dashboard](docs/screenshots/gm-dashboard.png) |
| Sign-in page | GM dashboard: all departments on one screen |
| ![Room status board](docs/screenshots/room-status.png) | ![Live Office](docs/screenshots/live-office.png) |
| Room status board (CORE1) | Live Office: the whole hotel in 3D, with what everyone is doing now |

<details>
<summary>More screenshots</summary>

| | |
| --- | --- |
| ![Payroll periods](docs/screenshots/payroll.png) | ![Attendance log](docs/screenshots/attendance.png) |
| Payroll periods (HR4) | Attendance log (HR3) |
| ![Financial reports](docs/screenshots/financial-reports.png) | ![General ledger](docs/screenshots/general-ledger.png) |
| Financial reports (FIN) | General ledger, posted from guest folios and POS sales |
| ![Inventory](docs/screenshots/inventory.png) | ![Roles and permissions](docs/screenshots/roles-and-permissions.png) |
| Inventory stock levels (LOG1) | Roles & Permissions matrix |
| ![Audit trail](docs/screenshots/audit-trail.png) | ![ATIERAbot](docs/screenshots/chatbot-actions.png) |
| Audit trail | ATIERAbot preparing a change for the user to confirm |
| ![Filipino](docs/screenshots/filipino.png) | ![Dark mode](docs/screenshots/dark-mode.png) |
| The same dashboard in Filipino | Dark mode |
| ![Guest website](docs/screenshots/booking-site.png) | ![Careers site](docs/screenshots/careers.png) |
| Guest website (/booking) | Careers site (/careers) |

<img src="docs/screenshots/mobile.png" alt="Dashboard on a phone" width="300">

All screenshots use the demo data from `database/seeds/` and `php artisan demo:operations`. No real records.

</details>

## Module and feature counts

ATIERA has **10 departments**, **57 departmental modules** and **11 shared sidebar links** across all roles.
The [full feature inventory](docs/feature-inventory.md) lists **204 pages and 276 distinct page or tab views**,
including screens outside the staff sidebar. Permissions determine which links each person sees.

| Area | Sidebar links | Pages | Views |
| --- | ---: | ---: | ---: |
| HR1 · Talent acquisition | 5 | 15 | 15 |
| HR2 · Talent development | 5 | 13 | 13 |
| HR3 · Workforce | 6 | 38 | 38 |
| HR4 · Compensation | 7 | 19 | 26 |
| CORE1 · Hotel | 8 | 10 | 31 |
| CORE2 · Restaurant | 6 | 8 | 18 |
| LOG1 · Logistics | 6 | 10 | 25 |
| LOG2 · Fleet | 3 | 6 | 12 |
| FIN · Financials | 7 | 7 | 20 |
| ADM · Administrative | 4 | 8 | 8 |
| Shared workspace and administration | 11 | 50 | 50 |
| Booking | — | 5 | 5 |
| Careers | — | 5 | 5 |
| Guest kiosk | — | 2 | 2 |
| Sign-in and policies | — | 6 | 6 |
| Public information | — | 2 | 2 |
| **Total** | **68** | **204** | **276** |

The columns measure different things. For example, Front Desk is one sidebar link and one page with five views
covering arrivals, in-house guests, departures, night audit, and adjustments or refunds. Government remittances
appear in the FIN menu. Their page and eight views count under HR4 because payroll hosts them.

<details>
<summary>How the counts were checked</summary>

- [Staff navigation](app/Shared/Navigation/Shell.php) defines 56 department links, seven workspace links and four administration links.
- The [staff page registry](resources/data/pages.php) supplies 181 titled pages after excluding the local migration preview and access-only entries. The [routes](routes/) add the staff clock-in kiosk, purchase request details and 20 guest, applicant, sign-in, policy and public pages.
- The [module tab catalog](app/Shared/Navigation/ModuleTabs.php) defines 98 named tab views across 28 paths. The other 175 paths count once each. Repeated links, filters, record IDs and legacy aliases do not add views.
- These totals measure navigable screens. Embedded tools such as ATIERAbot, individual actions, exports, APIs and background jobs have no separate count.

</details>

## What it does

Ten departments, each with its own menu, pages and permissions, plus shared pages used by everyone.

| Department | What staff do there |
| --- | --- |
| **CORE1 Hotel** | Front desk (arrivals, in-house, departures, night audit, voids and refunds), reservations and online requests, rooms and seasonal rates, housekeeping tasks and room status, lost and found, guest feedback, loyalty members and points, the guest website's content |
| **CORE2 Restaurant** | POS for dine-in, take-out and room charges with loyalty points, kitchen display, QR ordering from a table or hotel room, tables, menu and recipes, banquets and events |
| **HR1 Talent acquisition** | Job requisitions, postings, applicant pipeline, interviews, offers and hiring, onboarding, probation and performance reviews, recognition |
| **HR2 Talent development** | Competencies, courses and learning, training, succession plans, employee self-service |
| **HR3 Workforce** | Shifts and schedules, face clock-in at registered kiosks, attendance exceptions and corrections, leave, overtime and official business, timesheets and cut-off, claims and reimbursements |
| **HR4 Compensation** | Payroll with SSS, PhilHealth, Pag-IBIG and withholding tax, loans and advances, salary grades, benefits, diagnostic (medical) scheduling, separation, HR analytics |
| **LOG1 Logistics** | Purchase requests and orders, suppliers, inventory across storerooms, assets and maintenance, documents |
| **LOG2 Fleet** | Trips, vehicles and drivers, fuel and costs |
| **FIN Financials** | Payables and payment vouchers, receivables, general ledger, budgets, financial reports, government remittances |
| **ADM Administrative** | Facilities and room bookings, documents and records, legal (contracts and permits), visitors |
| **Shared** | Dashboard, GM dashboard, Live Office, announcements, helpdesk with SLA rules, one approvals inbox, notifications, user management, roles and permissions, audit trail, configurable types, settings |

Departments pass work to each other instead of keeping separate copies. For example, an approved payroll becomes a
payment voucher in FIN, and a restaurant sale posts to the ledger or the guest's folio and takes its recipe ingredients
out of inventory.

Outside the staff app:

- **Guest website** (`/booking`): rooms with photos and the price for the whole stay, room and table requests, an
  optional guest account with loyalty points, feedback after check-out. Nothing is paid online; staff confirm each
  request.
- **QR ordering** (`/booking/order.php`): guests order from their phone at a table or in their room. The bill is still
  closed in the POS.
- **Careers site** (`/careers`): open roles, applicant accounts and applications that go into the HR1 pipeline.
- **Kiosk** (`/kiosk`): a lobby touch screen for food orders and room requests, with an AI helper. Nothing is paid at
  the kiosk.

More detail per department is in [docs/](docs/), for example [core1-core2-log2.md](docs/core1-core2-log2.md),
[loyalty.md](docs/loyalty.md), [senior-pwd-discount.md](docs/senior-pwd-discount.md), [log1-fin.md](docs/log1-fin.md), [hr3-processes.md](docs/hr3-processes.md) and [gm-dashboard.md](docs/gm-dashboard.md).

## ATIERAbot

The assistant on every staff page. It answers questions about the user's own work (shifts, leave balances,
attendance, claims, payslips) and about how the system works, and it can prepare changes such as a leave request.

- It runs on Groq through `laravel/ai` (default model `openai/gpt-oss-120b`, with `openai/gpt-oss-20b` as a fallback).
- The AI cannot query the database. It can only call fixed, read-only tools, and the server runs each tool with the
  signed-in user's own permissions and scope.
- Answers about procedures come from the documents in `resources/chatbot/knowledge/`, found by keyword search and
  cited in the answer.
- It never changes a record by itself. The server writes a preview of the change, and only the user's **Confirm
  change** button applies it. Previews expire after 10 minutes.
- `php artisan chatbot:eval` runs 38 test questions against it (`resources/chatbot/eval/chatbot-eval.json`).

How it handles privacy and mistakes: [docs/chatbot-responsible-ai.md](docs/chatbot-responsible-ai.md). Setup and
behaviour: [docs/chatbot.md](docs/chatbot.md).

## Tech stack

| Part | Used |
| --- | --- |
| Backend | PHP 8.3, Laravel 13, Laravel Fortify, `laravel/ai` (Groq), `lbuchs/webauthn` (passkeys) |
| Frontend | Inertia 3, React 19, TypeScript, Tailwind CSS 4, Radix UI, Recharts, three.js (Live Office), Sonner, Lucide icons |
| Build | Vite through Vite+ (`vp`), Laravel Wayfinder for typed routes |
| Database | MariaDB 10.11, plain SQL through a small helper (`App\Support\Db`), dated SQL migration files |
| Reports | mPDF for PDF, PhpSpreadsheet for Excel |
| Face clock-in | A local Python service (`python/face_service`) |
| Tests and checks | Pest 4, Larastan (PHPStan level 7), Laravel Pint, Vitest for React pages, Node's test runner |
| Running it | XAMPP or any Apache with PHP, or Docker (app, MariaDB and phpMyAdmin) |

## How it is built

- **One layout for every department.** Each department has the same layers under the same name: routes in
  `routes/departments/<dept>.php`, controllers in `app/Http/Controllers/<Dept>/`, business rules in services under
  `app/<Dept>/`, React pages in `resources/js/pages/<dept>/`, and tests. Controllers stay thin, and a test fails if a
  controller talks to the database directly. See [docs/architecture.md](docs/architecture.md).
- **Permissions with a scope.** Every page and action checks a named permission, and each permission is held for the
  person's own records, their department, or everyone. Roles are edited in **Roles & Permissions** without code
  changes.
- **Confirm before sensitive actions.** Approving payroll, releasing a payment, posting a journal entry and similar
  actions ask for the password again. The confirmation lasts five minutes.
- **Protected report exports.** Every PDF, Excel or CSV export gets an ID and the name of the person who made it on the
  file. Depending on the report, it can be locked with a one-time password (Excel and CSV inside an AES-256 ZIP).
- **Audit trail.** Every change, approval, sign-in and sign-out is recorded with who did it and what changed.
  Passwords and codes are never stored, and government ID and bank numbers are masked. The database blocks edits to
  audit rows.
- **Money stays consistent.** Ledger entries are balanced and posted once per source, budgets are checked before
  spending, and stock uses a movement ledger with weighted average cost.
- **Two languages.** Every screen works in English and Filipino. `lang/fil.json` has 7,339 entries, and
  `npm run i18n:check` fails the build when a text is missing a translation.
- **Background jobs.** Emails are queued, and scheduled jobs handle attendance exceptions, reminders, approval
  escalation, helpdesk SLA checks, loyalty points that expire, data retention and an encrypted nightly database backup that is test-restored
  every time.
- **Schema as SQL files.** `database/schema/atiera_db.sql` is the base, and the 61 dated files in
  `database/migrations/` are applied in order. Each one is safe to run again.

## Security

Staff sign in with a password, a passkey, or a code approved from another device. There are lockouts after wrong
passwords, reCAPTCHA after repeated failures, two-factor sign-in (required for admin, payroll and finance roles),
trusted browsers, alerts for new sign-ins, and an idle timeout with a "Still there?" warning a minute before. Private
HR files are kept outside the web root and sent only after a permission check.

The full list, with the code behind each part: [docs/security.md](docs/security.md) and
[docs/login-security.md](docs/login-security.md).

## Run it locally

### With Docker

```sh
cp .env.example .env
docker compose up -d --build
```

Open http://localhost:8080 (phpMyAdmin is on http://127.0.0.1:8081). To use another port, set it when you start, for
example `HR3_HTTP_PORT=8083 docker compose up -d --build`. The first start loads the schema and every SQL migration.

Then run Laravel's own migrations, and add the demo data if you want to try it:

```sh
docker compose exec app php artisan migrate
for f in database/seeds/*_seed.sql; do docker compose exec -T db mariadb atiera_db < "$f"; done
docker compose exec app php artisan demo:operations
```

### With XAMPP or `php artisan serve`

[docs/setup.md](docs/setup.md) is the full guide: `.env` settings, loading the database, the queue worker and
scheduler, email, and a checklist before real staff use it. In short:

```sh
composer install && npm ci
npm run build
php artisan serve --port 8001
```

### Demo accounts

The demo seeds add staff accounts in every department, for example `demo.admin`, `demo.gm`, `demo.manager` and
`demo.employee`. The password for all of them is `Demo@12345`. The full list is in
[docs/full-hr-testing-guide.md](docs/full-hr-testing-guide.md#2-demo-accounts). Remove the demo data before real staff
use the system: each seed has a matching `_remove.sql` file, and `php artisan demo:operations --remove` takes the
sample activity out.

ATIERAbot and the kiosk helper need a Groq key (`GROQ_API_CHATBOT` in `.env`). Face clock-in needs the Python face
service ([python/face_service](python/face_service)).

## Tests and CI

```sh
php artisan test --parallel --testsuite=Feature   # Pest tests, on MariaDB (never in atiera_db)
npm run test:js && npm run test:react          # JavaScript and React page tests
npx vp lint && npm run types:check             # lint and TypeScript
vendor/bin/phpstan analyse                     # PHP types
```

GitHub Actions ([.github/workflows/ci.yml](.github/workflows/ci.yml)) runs on every push in three jobs:

- **Laravel tests:** builds the frontend, checks types and translations, runs the Pest tests on MariaDB and checks their SQL
  against the installed schema, the face service tests and the JavaScript tests.
- **Code style and types:** PHPStan, the frontend linter, and the formatting of new files.
- **Fresh database install:** builds an empty MariaDB from the schema and every migration (twice, to prove they can
  run again), loads the demo data, runs the database tests (125), renders every React page (284 React tests in all), and
  restores a database backup into a test database.

## Folders

- `app/`, `routes/`, `resources/`: the Laravel code, one folder per department
  ([docs/folder-map.md](docs/folder-map.md)).
- `database/`: the schema, the dated SQL migrations, Laravel migrations and the demo seeds.
- `public/`: the web root. `python/face_service/`: the face clock-in service.
- `docs/`: one guide per department and feature. `docs/archive/` keeps finished plans and records.
- [CLAUDE.md](CLAUDE.md): the coding conventions.

## License

Copyright © 2025-2026 Charles Pura. All rights reserved. The code is public so people can read it. Copying, changing,
selling or running it needs written permission. See [LICENSE](LICENSE). Third-party packages, fonts, photos and 3D models
keep their own licenses.

---

Built by [Charles Pura](https://charlespura.vercel.app) · [GitHub](https://github.com/charlespura)
