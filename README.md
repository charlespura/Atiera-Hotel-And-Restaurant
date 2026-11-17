# HR3 Atiera Hotel & Restaurant 

A complete **HR3 Management System** with 7 integrated modules, designed for attendance tracking, shift scheduling, timesheets, leave, claims, user management, and a centralized HR dashboard.

See [project architecture](docs/architecture.md) for folder responsibilities and request flow, [UI architecture](docs/ui-architecture.md) for shared controls and themes, and the [feature inventory](docs/features.md) for implemented pages.

Workspace navigation keeps the sidebar, global search and chatbot in place while loading the next PHP page's content, without an iframe. URLs and browser Back/Forward remain usable. POST forms, uploads, destructive actions, downloads and authentication flows retain native navigation; unsuitable responses fall back to opening the page normally.

---

## Table of Contents
1. [Module 1: Time & Attendance](#module-1-time-and-attendance)  
2. [Module 2: Shift & Schedule Management](#module-2-shift--schedule-management)  
3. [Module 3: Timesheet Management](#module-3-timesheet-management)  
4. [Module 4: Leave Management](#module-4-leave-management)  
5. [Module 5: Claims & Reimbursement](#module-5-claims--reimbursement)  
6. [Module 6: User Management](#module-6-user-management)  
7. [Module 7: HR Dashboard](#module-7-hr-dashboard)  
8. [AI chatbot functions and role permissions](#ai-chatbot-functions-and-role-permissions)
9. [Technologies & Deployment](#technologies--deployment)
10. [Local development](#local-development)

---

## Module 1: Time and Attendance
**Face++ Integration with Time Anomaly Detection**  

- Face Recognition Clock-In/Out via **Face++ API**  
- Attendance logs: Clock In/Out, Breaks, Hours Worked, Photos, Remarks  
- Anomaly Detection: missing breaks, short/incomplete shifts, missing clock-ins/outs  
- PDF export for attendance logs and anomalies  
- Admin tools: manual clock in/out, filtering, date range selection
- <img width="800" height="600" alt="Screenshot 2025-12-31 at 3 28 18 PM" src="https://github.com/user-attachments/assets/4c4fc1f5-34ab-42ac-94ea-d40182f1b650"/>
---

## Module 2: Shift & Schedule Management
**Department-Based Scheduling with Discord Integration**  

- Assign shifts by department, role, week, and templates  
- View, filter, and download schedules  
- Monitor employees with no assigned shifts  

- Employee shift requests: add, swap, remove, change schedule  
- **Discord Bot**: notifications for new shifts and request updates  
- Slash command `/request_shift` for employee requests  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 32 32 PM" src="https://github.com/user-attachments/assets/195e93df-d697-4ec1-a543-03617e47c633" />
---

## Module 3: Timesheet Management
**Admin Timesheet Review, Approval & Reporting**  

- Filter and view timesheets by employee, department, position, status, or date  
- Track total hours, overtime, undertime, break duration  
- Approve or reject timesheets individually or in bulk  
- Generate PDF reports for selected periods  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 33 34 PM" src="https://github.com/user-attachments/assets/112c6935-9354-45d2-b01c-cf9fecfa0e85" />

---

## Module 4: Leave Management
**Leave Tracking, Approval & Balance Management**  

- Assign leave with type, dates, reason, and optional attachment  
- Manage leave requests: pending, approved, rejected  
- Track leave balances per employee and leave type  
- PDF reports of leave activity and balances  
- Monitor upcoming leaves  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 33 58 PM" src="https://github.com/user-attachments/assets/d32aef28-bbce-4d09-8be2-ccebe71fd49f" />

---

## Module 5: Claims & Reimbursement
**Expense Submission, Approval & Reimbursement Tracking**  

- Employee claim submission: event, currency, expenses, notes, attachments  
- Admin claim management: approve, reject, mark as paid  
- Track claim statuses: pending, approved, paid, rejected, cancelled  
- Automatic total calculations and PDF export  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 34 15 PM" src="https://github.com/user-attachments/assets/d7d8a9e4-1b9e-4f61-9759-dca2791ae1d0" />

---

## Module 6: User Management
**Account Administration, Security & PDF Protection**  

- Create/manage employee accounts and assign roles  
- User profile viewing and editing (timezone, locale, contact info)  
- Monitor login activity: active vs inactive, success/failure logs  
- Security: Two-Factor Authentication (2FA), quick sign-in, failed login monitoring  
- PDF report password protection for sensitive exports  
- Discord integration for notifications  
<img width="800" height="600" alt="Screenshot 2025-12-31 at 3 34 37 PM" src="https://github.com/user-attachments/assets/25e5b9c1-fc76-42ac-b77e-eeb259f85afa" />

---

## Module 7: HR Dashboard
**Centralized HR Overview & Analytics**  

- Key metrics: total employees, active employees, total claims, leave requests, attendance today, anomalies  
- Visual analytics: leave distribution, anomaly ratio, employee status, weekly attendance trend, leave request status, claims over time  
- Quick access to detailed modules  
- Export charts and reports as PDFs  
<img width="800" height="600" alt="Screenshot 2025-12-31 at 3 34 55 PM" src="https://github.com/user-attachments/assets/7dc694c7-2163-4f03-9b8b-9903060a0183" />

---

## AI chatbot functions and role permissions

ATIERAbot uses Groq to understand questions, permission-scoped tools for current HR records, and local documents for HR3 guidance. The chatbot displays the user's access scope below its header. **More** contains guided workflows such as leave submission, attendance correction, claim drafts, onboarding and CSV exports.

Permissions are enforced on the server using the current account roles and employee department. Asking the AI to act as an administrator does not grant access. Admin below includes **Admin, HR Admin and HR3 Admin**. Managers without a verified department retain self-service access only. Linked Finance accounts receive the same self-service scope as employees; finance status alone does not grant HR approval access.

| Chatbot function | Employee | Manager | Admin |
| --- | --- | --- | --- |
| Read schedules, attendance, balances, leave, claims and timesheets | Own records | Own or department | Own or all departments |
| Employee directory, account statistics and login activity | Own permitted details | Department | All permitted details |
| Read holidays and system guidance | Yes | Yes | Yes |
| Submit a leave request | Own; Pending | Own or department; Pending | Any employee; Pending |
| Cancel Pending leave | Own | Own or department | Any employee |
| Approve Pending leave | No | Department | Any employee |
| Request an attendance correction | Own | Own or department | Any employee |
| Approve/reject an attendance correction | No | Department; another person's request | All departments; another person's request |
| Create a reimbursement draft | Own | Own or department | Any employee |
| Create an onboarding checklist | No | Department | Any employee |
| View onboarding tasks / mark a task complete | Own | Own or department | Any employee |
| Download attendance, schedule, leave or timesheet CSV | Own | Own or department | Own, named department or all departments |
| Create holidays and shift types | No | No | Yes |
| Assign an existing shift across selected dates/weekdays | No | Department | Any employee |

### Reading records and guidance

- **Schedules:** today, tomorrow, yesterday or custom date ranges; assigned shifts, off days, shift times and employees without shifts.
- **Attendance:** clock-in/out, recorded hours, anomaly categories, and scheduled workdays without clock-in. Missing records are not treated as confirmed absences or approved days off.
- **Leave:** allocated/used/remaining balances, request dates, statuses, pending requests and request numbers.
- **Claims:** claim references, draft/submission status and creation dates. Amounts and attachments remain on the Claims page.
- **Timesheets:** periods, hours, overtime, undertime, late minutes and approval status.
- **People and accounts:** scoped employee directory, department/position counts, verified-account statistics and permitted login activity.
- **Holidays, navigation and help:** current holiday records, verified internal page links, local application guides, and verified Manila date/time. Missing company policies are identified as unavailable.
- **Workflow tracking:** correction request IDs/status/review notes, onboarding checklist IDs/task numbers/due dates/completion, and claim draft references. Request lists show up to 50 recent records and disclose truncation.

Common personal questions such as “My shift today,” “My leave balance,” “My pending leave,” “My claims” and “My timesheet” read fresh system data without using AI capacity. English and Tagalog aliases are supported. Custom questions and guided actions use AI tool calls. Saved answers retain their original timestamp; ask again for refreshed records.

### Making a change through chat

1. Describe the action. The chatbot asks for missing names, dates, types, reasons, shift hours or task details and looks up actual available choices.
2. Review the server-generated preview. It lists the exact employee, dates, values and affected records.
3. Select **Confirm change** to apply it, or **Cancel** before confirmation. Typing “yes” alone does not save a change.
4. Read the completion message and returned draft reference or workflow ID. Refresh the related module page to view the updated records.

Previews expire after ten minutes. Confirmation reloads the current account permissions and rechecks the underlying records. Duplicate confirmations return the saved result instead of repeating the write. Every successful change is recorded in `user_audit_logs`; related writes roll back together on failure. Saved previews cannot be executed from chat history. After an interrupted confirmation, retry the same confirmation button to retrieve or finish that action safely.

| Workflow | Example message | Result after confirmation |
| --- | --- | --- |
| Holiday creation | “Add Founding Day on November 17–19, 2026, using [an existing holiday type].” | Creates the listed holiday dates; an existing holiday type and explicit name are required. |
| New shift type | “Create shift D, Day Shift, 09:00–18:00, break 60 minutes, not overnight.” | Creates the new unique shift code and hours. |
| Weekday assignment | “Assign shift D to Charles Pura from November 1–30, 2026, Monday to Friday only.” | Adds the selected weekdays; lists existing identical assignments as unchanged and blocks conflicting schedules, off days, approved leave or overnight overlap. |
| Leave submission | “Request Test Vacation leave from November 20–21, 2026, for personal time.” | Creates Pending leave after type, gender, balance, maximum-day and overlap checks. Uses calendar days, including weekends. Managers/admins still need a separate approval action. |
| Leave approval | “Approve Charles Pura’s pending leave covering November 17, 2026.” | Approves one matching Pending request and deducts its stored days once. The preview shows the entire request even if the message mentions one included date. |
| Leave cancellation | “Cancel my pending leave request #123.” | Changes only a Pending request to Cancelled; used days are unchanged. Approved leave uses the existing Leave page workflow. |
| Attendance correction request | “For November 10, 2026, request my clock-out to be corrected to 2026-11-10 17:00 because I missed clocking out.” | Creates a Pending correction request and returns its workflow ID. Attendance stays unchanged until another reviewer approves. |
| Attendance correction review | “Approve correction [workflow ID]; I verified the times.” | An authorized independent reviewer applies the requested timestamps and recalculates hours using recorded breaks, or rejects without altering attendance. Stale attendance and incomplete/conflicting breaks require review. Existing timesheet summaries still follow the normal Timesheet sync process. |
| Reimbursement draft | “Create a reimbursement draft for Test Transport, PHP, for my work-related transport.” | Creates an Initiated claim and returns its reference. Add expense lines, amounts and attachments on the Claims page before submitting. |
| Onboarding checklist | “Create a first-day checklist for Charles Pura: read the staff guide by November 20, 2026, and complete orientation by November 21, 2026.” | Stores assigned tasks and due dates; returns the checklist ID. It does not create accounts or send messages. |
| Onboarding completion | “Complete task 1 in onboarding checklist [checklist ID].” | Marks that task complete; the checklist becomes Completed when every task is complete. |
| CSV report | “Generate my attendance CSV for November 1–30, 2026.” | Generates a Download CSV button immediately; no change confirmation is needed for an export. Managers can request department reports; admins can name a department or request all accessible employees. |

CSV exports include at most 1,000 rows across at most 366 calendar days and require a narrower request if the result is larger. Exports use the same role scope as chat records, exclude private contact details, photos, claim amounts and attachments, and neutralize spreadsheet formulas. CSV contents are not copied into saved chat history. Existing password-protected PDF/report downloads retain their normal module workflows.

### Chatbot screenshot

The screenshot below uses the actual chatbot component and inert demo data. It demonstrates the Admin scope label and a shift preview with confirmation controls; it is not evidence of a saved HR change.

![ATIERAbot Admin scope and shift creation preview, using demo data](docs/screenshots/chatbot-actions.png)

Employee self-service shows its own scope and available workflows. This example prepares a reimbursement draft:

![ATIERAbot Employee scope and reimbursement draft preview, using demo data](docs/screenshots/chatbot-employee.png)

### Chatbot setup and verification

Configure the server-side `GROQ_API_CHATBOT` key and optionally `GROQ_CHATBOT_MODEL` and `GROQ_CHATBOT_FALLBACK_MODEL` (default `openai/gpt-oss-20b`; `none` disables it). Apply the additive workflow migration once before using attendance corrections or onboarding:

```sh
php tools/migrate-chatbot-workflows.php
```

That CLI helper uses the configured local main database. For another deployment, apply `database/migrations/20261113_chatbot_workflows.sql` to its main HR database with that deployment's database credentials. It creates only `chatbot_workflows`; it does not replace existing HR tables. The schema snapshot predates this table, so new installations need the migration too. Chatbot confirmations continue to use the existing `user_audit_logs` table.

```sh
npm test
HR3_CHATBOT_ACTION_DB_TEST=1 php tests/chatbot-actions-database.php
HR3_CHATBOT_ACTION_DB_TEST=1 php tests/chatbot-workflows-database.php
```

Measure answer quality against the real AI with canned HR data (no employee records are sent):

```sh
php tools/chatbot-eval.php
```

It scores tool choice, answer content, cited sources and safe behavior, and saves a report in `storage/reports/`. See [Responsible AI in ATIERAbot](docs/chatbot-responsible-ai.md) for privacy, human oversight and evaluation details.

The database fixtures write only connection-local temporary tables; existing HR records are untouched. Regenerate the screenshot HTML with `php tests/chatbot-preview.php > /tmp/atiera-chatbot-preview.html` and capture it with an isolated browser profile. See [the chatbot technical guide](docs/chatbot.md) for provider limits, shared capacity, retrieval, audit behavior and other configuration.

## Technologies & Deployment

### Front-End
- **HTML, CSS, JavaScript**  
- **Tailwind CSS** for responsive UI  

### Back-End & API
- **PHP** for server-side logic and custom APIs  
- **Composer** with **mPDF** for password-protected PDFs  
- **Google reCAPTCHA** for form security  
- **Google Authenticator (PHP)** for 2FA  

### Authentication & Database
- **Firebase Authentication** for secure login and sessions  

### Notifications & Integrations
- **Discord Bot API** for shift notifications and requests  

### Deployment & Workflow
- Hosted on **https://manage.indevfinite.com/**  
- GitHub Actions for automated deployment:


This suite provides a **complete HR management solution** for HR3 Atiera Hotel & Restaurant, ensuring:

- Accurate attendance tracking  
- Efficient scheduling and shift management  
- Streamlined leave and claims processing  
- Secure user authentication and PDF protection  
- Centralized HR analytics for informed decision-making  



## Local development

The browser-facing application lives in `public/`. Shared PHP code, configuration, templates, database files and dependencies live outside that web root:

```text
AtieraHr3/
├── app/                # Controllers, services, middleware and shared helpers
├── bootstrap/          # Application initialization and filesystem paths
├── config/             # Private configuration and database connections
├── database/           # SQL schema
├── docs/               # Architecture and deployment guides
├── lib/                # Bundled PHP libraries and legacy export dependencies
├── public/             # Apache DocumentRoot: pages, APIs, assets and existing media
├── resources/          # Views, Tailwind source and chatbot knowledge
├── storage/            # Private generated reports, caches and logs
├── tests/              # Regression checks and presentation fixtures
├── tools/              # CLI diagnostics, demo tooling and scheduled jobs
├── vendor/             # Composer dependencies
└── node_modules/       # Local frontend build dependencies
```

Set Apache's **DocumentRoot to `AtieraHr3/public`** and enable its `.htaccess` rules. A ready-to-adapt XAMPP virtual-host example is in [docs/apache-vhost.conf](docs/apache-vhost.conf); see [public-folder deployment](docs/public-root.md) for setup and verification. The repository `.htaccess` also preserves existing `http://localhost/AtieraHr3/` URLs when XAMPP still serves the parent `htdocs` directory. Pages keep their existing URLs such as `/user/profile.php` and `/api/chatbotApi.php`; do not add `public` to application links.

```sh
composer install
composer install --working-dir=lib/shift
npm ci
npm run build:css
npm test
```

The second Composer command installs the existing legacy shift exporter's separate dependencies. Configure the main and employee database connections in `config/database/` and the integrations' existing environment settings. The schema snapshot is `database/schema/hr3.sql`; dependency installation does not create or migrate the database. Keep environment files and service account keys out of source control and outside `public/`.

Tailwind source lives in `resources/css/tailwind.css`; the build writes `public/assets/css/tailwind.css`. `config/assets.php` declares browser URLs relative to the public root, in load order. Use `hr3_path()` for private project files, `hr3_public_path()` for browser files on disk, and `hr3_storage_path()` for runtime files. These helpers create filesystem paths, not URLs.

`public/index.php`, `logout.php`, chat-history files and `app-shell.php` remain thin adapters to controllers in `app/Http/Controllers/`. Existing feature pages and API handlers live in their corresponding folders inside `public/`. Put new shared business behavior in `app/`, templates in `resources/views/`, and browser files in `public/assets/`.

The PHP process needs write access to `storage/cache/mpdf/`, `storage/reports/` and existing upload directories under `public/`. Existing uploads and pictures retain their relative URL and database paths. Public placement does not require login for media downloads; page and API access remains controlled by each handler's session and role checks. See [security notes](docs/security.md) for existing upload-access limitations.

Workspace navigation uses `app/Support/page_response.php`, `public/assets/js/navigation.js` and `page-runtime.js`. Keep shared assets in manifest order, add new UI destinations to the existing navigation allowlist, and use `data-native-navigation` for full-document flows. See [UI architecture](docs/ui-architecture.md) for lifecycle and fallback rules.

Scheduled email processing now runs as `php tools/cron/email_notifications.php`; update any external cron entry that used `settings/cron_email_notifications.php`. Diagnostics in `tools/` may contact external services or send mail and should only be run deliberately in development.

## Running with Docker

Docker runs the app without XAMPP: PHP 8.2 + Apache (serving `public/`), MariaDB 10.11 and phpMyAdmin.

```sh
docker compose up -d --build
```

| Service    | URL                    |
|------------|------------------------|
| HR3 app    | http://localhost:8080  |
| phpMyAdmin | http://localhost:8081  |
| MariaDB    | `127.0.0.1:3307` (user `root`, no password) |

- On the first start, MariaDB loads `database/schema/hr3.sql` and then `database/migrations/*.sql`. That only happens while the `db-data` volume is empty. To reload the schema from scratch, run `docker compose down -v` (this **deletes** the Docker database), then `docker compose up -d`.
- The project folder is mounted into the container, so code edits show up immediately. `.env`, `firebase-admin-key.json` and `vision-api-sa.json` are read from the project root as usual. They are excluded from the image.
- The app reaches the database as `localhost` through MariaDB's shared Unix socket, so the existing `config/database/*.php` local settings work unchanged. Open the app as `localhost`, not a LAN IP; other hostnames select the production credentials.
- Change ports with `HR3_HTTP_PORT`, `HR3_PMA_PORT` or `HR3_DB_PORT`, e.g. `HR3_HTTP_PORT=9000 docker compose up -d`.
- Missing `vendor/` folders are installed automatically when the container starts. Run CLI tools inside the container, e.g. `docker compose exec app php tools/migrate-chatbot-workflows.php`.
- Logs: `docker compose logs -f app`. Stop: `docker compose down`.
