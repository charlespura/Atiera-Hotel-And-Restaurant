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
8. [Technologies & Deployment](#technologies--deployment)  
9. [Local development](#local-development)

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

Run the project through PHP/Apache, such as XAMPP. Existing module URLs remain in their feature folders. Root files such as `index.php`, `logout.php`, and `app-shell.php` are small URL adapters; edit their implementations in `app/Http/Controllers/` and their markup in `resources/views/`.

```sh
composer install
npm ci
npm run build:css
npm test
```

Configure the existing main and employee database connections in `config/database/` and the integrations' existing environment settings. The schema snapshot is `database/schema/hr3.sql`; review it before any manual import. Dependency installation does not create or migrate the database. Keep environment files and service account keys out of source control.

Tailwind source lives in `resources/css/tailwind.css`; the build writes `assets/css/tailwind.css`. Deploy the generated stylesheet with the application. `config/assets.php` declares shared CSS and JavaScript in load order; page-specific assets stay with their feature.

`app/Support/page_response.php` prepares workspace responses for `assets/js/navigation.js` and `page-runtime.js`. The runtime initializes each page's scripts and disposes their resources when leaving. Keep shared assets in manifest order, keep new UI destinations in the existing navigation allowlist, and use `data-native-navigation` when a link or form requires a full document load. See the architecture guides for the lifecycle and fallback rules.

The PHP process needs write access to `storage/cache/mpdf/` and `storage/reports/`. Existing cache/report files have been preserved there and are ignored by Git. PDF rendering can fall back to a per-application, per-user system temporary directory when its project cache is unavailable. Uploads and profile pictures retain their existing locations.

Use the application through its public URLs. Internal source folders and `tools/` are not public routes; Apache must apply the supplied access rules. Diagnostics can contact external services or send mail and should only be run deliberately in a development environment. Read [project architecture](docs/architecture.md) before adding another root-level file or moving a feature endpoint.
