Charles Pura @2025



ok
30


hr3 atiera hotel and restaurant is 

6 modules

# Time and Attendance System — Module 1
## Face++ Integration with Time Anomaly Detection

This module is the first part of a 5-module Time & Attendance Suite. It focuses on capturing attendance logs, detecting anomalies, and validating employee identity using the Face++ API.

## Features
### 1. Face Recognition Clock-In/Out
Uses the Face++ API to validate employee identity during attendance logging.
### 2. Attendance Log Management
View, filter, and export employee logs, including Clock In/Out, Break In/Out, Hours Worked, Photos, and Remarks.
### 3. Anomaly Detection Engine
Automatically detects issues such as:
- Missing Break
- Short Shift
- Incomplete Shift
- Missing Clock-In/Out
- Manual Entries
### 4. PDF Export
Export Attendance Logs and Anomaly Reports to PDF.
### 5. Admin Tools
- Manual Clock In/Out
- Employee Filtering
- Date Range Filtering

## Sample Anomalies Detected
The system may flag:
- Missing break logs  
- Clock-in without clock-out  
- Short or incomplete shifts  
- Manual entries requiring verification  

All anomalies include automatically generated explanations.

## Technologies Used
- Face++ API (biometric verification)
- Custom anomaly detection logic
- PDF generation module

# Shift and Schedule Management — Module 2
## Department-Based Scheduling with Discord Notification & Request Bot

This module is the second part of the 5-module Time & Attendance Suite. It manages employee shifts, department-based schedules, and integrates Discord notifications for shift assignments and shift request handling.

## Features

### 1. Role-Based Shift Scheduling
Create and assign shifts based on:
- Department  
- Position  
- Week start date  
- Shift templates (Morning, Mid, Night, Custom)

### 2. Employee Shift Schedule Viewer
Allows admins to:
- View all scheduled shifts  
- Filter by date, employee, shift type, status, or notes  
- Download schedules as PDF  

### 3. No-Shift Employee Monitoring
Automatically lists employees who:
- Have no assigned shift for the selected date range  
- Need scheduling or reassignment  

### 4. Shift Request System (With Admin Review)
Supports employee-driven shift requests:
- Add Shift  
- Swap Shift  
- Remove/Cancel Shift  
- Change Schedule  

Admin can view:
- Pending requests  
- Approved requests  
- Rejected requests  

### 5. Discord Integration
Built-in Discord bot delivers:
- Real-time notifications for newly assigned shifts  
- Alerts for shift requests (pending, approved, rejected)  
- Slash commands for employees to submit shift requests

Discord status indicator: **Connected ✅**

---

## Example Shift Schedule Entries
```
Date: 2025-09-09
Employee: Charles Pura
Shift: A - MORNING
Time: 08:00 - 15:00
Status: scheduled
Notes: No notes
```

---

## Discord Bot — Shift Request Command

Employees can submit shift requests directly through Discord using:

```
/request_shift
```

### Usage:
```
/request_shift YYYY-MM-DD request_type [shift_id] [notes]
```

### Example:
```
/request_shift 2026-01-01 swap 2a24e721acbeaa045c21a652ad9fabfe cc
```

### Bot Response:
```
✅ Shift request submitted and marked *Pending*.
```

---

## Technologies Used
- Department & role-based scheduling logic  
- PDF generation module  
- Discord Bot API (notifications + slash commands)  
- Admin dashboard UI  


# Timesheet Management — Module 3
## Admin-Controlled Timesheet Review, Period Management & PDF Reporting

This module is the third part of the 5-module Time & Attendance Suite.  
It provides tools for viewing, validating, approving, and exporting employee timesheets.

---

## Features

### 1. Timesheet Viewing & Filtering
Administrators can view timesheets with filters for:
- Employee  
- Department  
- Position  
- Status (Approved, Pending, Rejected)  
- Date range (Start Date → End Date)

### 2. Detailed Timesheet Records
Each timesheet entry displays:
- Period (e.g., 2025-10-18 → 2025-10-18)  
- Total Hours  
- Overtime  
- Undertime  
- Break Duration  
- Status (Approved, Pending, Rejected)

### 3. Timesheet Status Management
Admins can:
- Approve timesheets  
- Reject timesheets  
- View detailed timesheet logs  
- Perform bulk actions  

Timesheet Period View includes:
- Period range  
- Status indicator  
- Approve (✅)  
- Reject (❌)  
- View details  

### 4. Timesheet Reporting
Generate timesheet reports using:
- Employee filter  
- Date range selection  
- Status filter  

Timesheet reports include:
- Total hours worked  
- Overtime and undertime  
- Break time  
- Timesheet status  

### 5. PDF Export
Admins can export:
- Individual timesheets  
- Full-period timesheet reports  
- Filtered results  

---

## Example Timesheet Entry
```
Employee: Charles Pura
Period: 2025-10-18 → 2025-10-18
Total Hours: 0 hrs 14 mins
Overtime: 0.00 hrs
Undertime: 7.44 hrs
Break: 0.00 hrs
Status: Rejected
```

---

## Example Timesheet Period Status
```
2025-10-16 → 2025-10-31   Status: Rejected   Actions: [Approve ✅] [Reject ❌] [View]
2025-09-16 → 2025-09-30   Status: Approved   Actions: [View]
```

---

## Technologies Used
- Timesheet calculation engine  
- Overtime/undertime computation logic  
- PDF report generator  
- Admin dashboard UI  








Leave Management 




Claims and Reimbursement
User Management

