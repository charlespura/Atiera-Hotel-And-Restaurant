# Helpdesk

The internal request module is available from **Helpdesk** in the shared Workspace menu.

1. Import **database/migrations/20270107_helpdesk.sql** after the other dated migrations.
2. In **Helpdesk → Settings**, add active categories for each department and tune the four priority SLA rules.
3. Give the right staff **helpdesk.handle** and **helpdesk.assign** permissions in **Roles & Permissions → Matrix**. Department scope limits handlers and assignment managers to their own department. **helpdesk.admin** controls settings and the company-wide dashboard.
4. Schedule **php tools/helpdesk-sla-check.php** every five minutes. For Docker/cron, run it from the application root. On Windows Task Scheduler, use the PHP executable as the program and the script path as its argument.

Tickets move from Open to Assigned to In Progress, may pause On Hold, then reach Resolved. The requester can confirm the resolution to close the ticket or reopen it. The SLA checker sends a department warning at 75% of the active target and flags and escalates a breach. Held time is excluded from both deadlines.

Private ticket photos are stored under **storage/private/hr/helpdesk/** and are delivered only after ticket access is checked.

Tickets can link to a hotel room, a Lost & Found item, and a related Logistics stock or purchase request. A purchase request keeps the current department review and Finance budget check. Handler resolution counts and active resolution times, excluding time spent On Hold, appear on the admin dashboard.
