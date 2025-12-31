# HR3 Atiera Hotel & Restaurant — HR3 Management System by Charles Pura 

# Do not copy
This project is a comprehensive **Hotel and Restaurant and HR3 Management System** with 6 integrated modules, designed to track attendance, schedules, timesheets, leave, claims, and users efficiently. It combines biometric verification, scheduling automation, reporting, and security features into one admin-friendly platform.

---

## Module 1: Time and Attendance
**Face++ Integration with Time Anomaly Detection**

- **Face Recognition Clock-In/Out**: verify employee identity via Face++ API.  
- **Attendance Log Management**: view, filter, and export logs including Clock In/Out, Breaks, Hours Worked, Photos, and Remarks.  
- **Anomaly Detection**: automatically flags issues such as missing breaks, short or incomplete shifts, and missing clock-ins/outs.  
- **PDF Export**: generate reports of attendance logs and anomalies.  
- **Admin Tools**: manual clock in/out, employee filtering, and date range selection.

---

## Module 2: Shift & Schedule Management
**Department-Based Scheduling with Discord Integration**

- Assign shifts based on **department, role, week, and shift templates** (morning, mid, night).  
- **Employee Schedule Viewer**: view, filter, and download schedules.  
- Track employees **without assigned shifts** for proactive scheduling.  
- **Shift Request System**: employees can submit requests (add, swap, remove) and admins can review, approve, or reject.  
- **Discord Notifications**: real-time alerts for new shifts and request updates.  
- Slash command `/request_shift` allows employees to request or swap shifts directly via Discord.

---

## Module 3: Timesheet Management
**Admin-Controlled Timesheet Review and Reporting**

- View timesheets filtered by **employee, department, position, status, or date range**.  
- Track **total hours, overtime, undertime, break duration, and status**.  
- Approve or reject timesheets individually or in bulk.  
- Generate **timesheet reports** for selected periods.  
- Export detailed **PDF reports** for record-keeping and audits.

---

## Module 4: Leave Management
**Employee Leave Tracking, Approval, and Balance Management**

- Assign leave specifying **employee, leave type, start/end dates, reason, and attachments**.  
- Track and manage **leave requests**: pending, approved, or rejected.  
- Maintain **leave balances** per employee and leave type, including total, used, and remaining days.  
- Generate **PDF reports** to summarize leave activity and balances.  
- Supports **future leave planning and monitoring** of upcoming leaves.

---

## Module 5: Claims & Reimbursement
**Expense Submission, Approval, and Reimbursement Tracking**

- Employees can submit claims with **event, currency, expense entries, notes, and attachments**.  
- Admins can approve, reject, or mark claims as paid.  
- Track claim **statuses**: pending, approved, paid, rejected, and cancelled.  
- Automatic calculation of **total claimed amounts** per employee or event.  
- Export **PDF reports** for claims and reimbursement audits.

---

## Module 6: User Management
**Account Administration, Security, and PDF Protection**

- Create and manage **employee accounts**, assign roles, and set secure passwords.  
- View and edit **user profiles**, including timezone, locale, and contact details.  
- Monitor **user activity and login logs**, including active vs inactive users.  
- **Security features**: Two-Factor Authentication (2FA), quick sign-in approval, and failed login tracking.  
- **PDF Report Protection**: set passwords for exported reports like claims, timesheets, shifts, and attendance.  
- **Discord Integration**: link accounts for shift notifications and alerts.


# HR Dashboard — Module 7
## Real-Time Overview of HR Metrics

This module provides administrators with a **centralized dashboard** for key HR metrics at HR3 Atiera Hotel & Restaurant.

---

## Features

- **Key Metrics**: Total Employees, Active Employees, Total Claims, Leave Requests, Attendance Today, Attendance Anomalies  
- **Visual Analytics**: Leave Distribution, Anomaly Ratio, Employee Status, Weekly Attendance Trend, Leave Request Status, Claims Over Time  
- **Admin Tools**: Quick access to Attendance, Leave, Claims, Timesheets modules; PDF export of reports  

---



---

The **HR Dashboard** provides a clear snapshot of workforce activity, trends, and actionable insights for administrators.


## Technologies Used
- **Face++ API** for biometric attendance verification  
- **Firebase** for authentication and user management  
- **Discord Bot API** for shift notifications and request management  
- **PDF generation** for reports  
- Admin dashboards with **role-based access** and security monitoring

---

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
