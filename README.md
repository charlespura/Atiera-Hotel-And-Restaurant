# HR3 Atiera Hotel & Restaurant — Time & Attendance Suite

A complete **HR Management System** with 7 integrated modules, designed for attendance tracking, shift scheduling, timesheets, leave, claims, user management, and a centralized HR dashboard.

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


51




<!-- This suite provides a **full HR management solution** for HR3 Atiera Hotel & Restaurant, ensuring accurate attendance tracking, fair scheduling, streamlined leave and claims management, and secure user control.
# HR3 Atiera Hotel & Restaurant — Time & Attendance Suite

This project is a comprehensive **Time & Attendance and HR Management System** with 6 integrated modules.  
It is designed to manage attendance, shifts, timesheets, leave, claims, and user accounts efficiently, combining biometric verification, scheduling automation, reporting, and security features into a single admin-friendly platform.

---

## Module 1: Time and Attendance
**Face++ Integration with Time Anomaly Detection**

This module focuses on capturing attendance logs, validating employee identity, and detecting anomalies.

### Features
1. **Face Recognition Clock-In/Out**  
   Uses Face++ API for biometric verification.

2. **Attendance Log Management**  
   View, filter, and export daily logs, including:
   - Clock In / Clock Out  
   - Break In / Break Out  
   - Hours Worked  
   - Attendance Photos  
   - Remarks / Manual Entries

3. **Anomaly Detection Engine**  
   Flags issues such as:
   - Missing Break  
   - Short Shift  
   - Incomplete Shift  
   - Missing Clock-In/Out  
   - Manual Attendance Entries

4. **PDF Export**  
   Export Attendance Logs and Anomaly Reports.

5. **Admin Tools**  
   - Manual Clock In/Out  
   - Employee filtering  
   - Date range filtering

### Sample Anomalies Detected
- Missing break logs  
- Clock-in without a corresponding clock-out  
- Short or incomplete shifts  
- Manual entries requiring verification  

### Technologies Used
- Face++ API — biometric verification  
- Custom anomaly detection logic  
- PDF generation module  
- Admin dashboard UI

---

## Module 2: Shift and Schedule Management
**Department-Based Scheduling with Discord Integration**

Manages employee shifts, department-based schedules, and integrates Discord notifications for shift assignments and requests.

### Features
1. **Role-Based Shift Scheduling**  
   Assign shifts by:
   - Department  
   - Position  
   - Week Start  
   - Shift templates (Morning, Mid, Night, Custom)

2. **Employee Shift Schedule Viewer**  
   - View all scheduled shifts  
   - Filter by date, employee, shift type, status, or notes  
   - Download schedules as PDF

3. **No-Shift Employee Monitoring**  
   Lists employees without shifts to prevent gaps.

4. **Shift Request System**  
   Employees can submit requests to:
   - Add, swap, or remove shifts  
   - Change schedules  
   Admins can review, approve, or reject requests.

5. **Discord Integration**  
   - Real-time notifications for new shifts and requests  
   - Slash command `/request_shift` for employees

### Example Shift Entry
```
Date: 2025-09-09
Employee: Charles Pura
Shift: A - MORNING
Time: 08:00 - 15:00
Status: scheduled
Notes: No notes
```

### Example Discord Request Command
```
/request_shift YYYY-MM-DD request_type [shift_id] [notes]
/request_shift 2026-01-01 swap 2a24e721acbeaa045c21a652ad9fabfe cc
✅ Shift request submitted and marked *Pending*.
```

### Technologies Used
- Role-based scheduling logic  
- PDF generation module  
- Discord Bot API (notifications & slash commands)  
- Admin dashboard UI

---

## Module 3: Timesheet Management
**Admin-Controlled Timesheet Review & Reporting**

Allows viewing, validation, and export of employee timesheets.

### Features
1. **Timesheet Viewing & Filtering**  
   Filter by employee, department, position, status, or date range.

2. **Detailed Timesheet Records**  
   Track:
   - Period  
   - Total Hours  
   - Overtime  
   - Undertime  
   - Break Duration  
   - Status

3. **Timesheet Status Management**  
   Approve/reject individual or bulk timesheets.

4. **Timesheet Reporting**  
   Generate reports for specific periods or employees.

5. **PDF Export**  
   Export individual or bulk timesheet reports.

### Example Timesheet Entry
```
Employee: Charles Pura
Period: 2025-10-18 → 2025-10-18
Total Hours: 0 hrs 14 mins
Overtime: 0.00 hrs
Undertime: 7.44 hrs
Break: 0.00 hrs
Status: Rejected
```

### Technologies Used
- Timesheet calculation engine  
- Overtime/undertime logic  
- PDF report generator  
- Admin dashboard UI

---

## Module 4: Leave Management
**Employee Leave Tracking, Approval, and Balance**

Manages employee leave requests, balances, and approvals.

### Features
1. **Assign Leave**  
   Specify employee, leave type, dates, reason, and attachments.

2. **Leave Requests Management**  
   Track leave requests with status: pending, approved, rejected.

3. **Employee Leave Balance**  
   Track total, used, and remaining leave per type.

4. **Leave Reports**  
   Generate PDF reports summarizing leave activity.

### Example Leave Request
```
Leave ID: 48
Employee: jj manzano
Leave Type: Paternity Leave
Dates: 2025-10-06 → 2025-10-07
Days: 2
Status: Approved
Approved By: Charles Pura
Attachment: None
```

### Example Leave Balance
```
Employee: Charles Pura
Leave Type: Vacation Leave
Total Days: 5.00
Used Days: 0.00
Remaining Days: 5.00
```

### Technologies Used
- Leave tracking and balance calculation  
- PDF report generation  
- Admin dashboard UI

---

## Module 5: Claims & Reimbursement
**Expense Submission, Approval, and Reimbursement Tracking**

Manages employee expense claims and reimbursements.

### Features
1. **Employee Claim Submission**  
   Submit claims with event, currency, expenses, notes, and attachments.

2. **Admin Claim Management**  
   Approve, reject, or mark claims as paid. Filter by employee, event, or status.

3. **Claim Status Tracking**  
   Track pending, approved, paid, rejected, or cancelled claims.

4. **Expense Details**  
   Multiple expense entries per claim with automatic total calculation.

5. **PDF Reporting**  
   Export claims and reimbursement reports.

### Example Claim Record
```
Reference ID: 20251009093644
Employee Name: Charles Pura
Event: Meal Reimbursement
Currency: EUR
Submitted Date: 2025-10-09
Status: Paid
Amount: 5,000.00
Expenses:
- Accommodation: 5,000.00 EUR (2025-10-08)
Attachments:
- Screenshot 2025-10-09 at 8.54.27 PM.png
```

### Technologies Used
- Claim submission and tracking system  
- PDF reporting module  
- Admin dashboard UI

---

## Module 6: User Management
**Account, Security & PDF Protection**

Manages user accounts, login activity, security, and report protection.

### Features
1. **Employee Account Management**  
   Create accounts, assign roles, set secure passwords, and add profile images.

2. **User Profiles**  
   View and edit employee information, timezone, locale, and contact details.

3. **User Activity & Login Logs**  
   Track successful/failed logins, active vs inactive users, IP address, and user agents.

4. **Security Features**  
   Two-Factor Authentication (2FA), quick sign-in approval, and failed login tracking.

5. **PDF Report Protection**  
   Set passwords for exported reports, including claims, shifts, timesheets, and attendance.

6. **Discord Integration**  
   Link accounts for shift notifications and alerts.

### Example User Profile
```
User ID: 68b291ad33a3d
Full Name: Charles Pura
Username: admin
Role: Admin
Phone: 09121212121
Timezone: Asia/Manila
Locale: fil_PH
Status: Active
```

### Example PDF Report Password
```
Report Name: Claims Report
Password: claimsreport
Protected: ✅
Updated By: Admin (ID 68)
Updated At: 2025-12-29 15:57:52
```

### Technologies Used
- Firebase for user authentication and management  
- Two-Factor Authentication (2FA)  
- Role-based access control  
- PDF report protection  
- Discord Bot API for notifications

---

This suite provides a **full HR management solution** for HR3 Atiera Hotel & Restaurant, enabling accurate attendance tracking, efficient scheduling, streamlined leave and claims management, and secure user account control. -->
