# My approvals, backup approvers and escalation

Migration: `database/migrations/20261213_approvals_inbox.sql` · Code: [app/Shared/Approvals/approvals.php](../app/Shared/Approvals/approvals.php) · Page: **Workspace → My Approvals** ([shared/approvals/inbox.php](../public/shared/approvals/inbox.php)) · Job: [tools/cron/approval-escalations.php](../tools/cron/approval-escalations.php)

## The inbox

One list of everything waiting for your decision, from every department. It is grouped by department and kind of request, oldest first, with how long each item has waited. Items older than the escalation limit are marked *Overdue*.

The inbox only lists. **Open the page to decide** goes to the module page where the decision is made, so every module keeps its own rules: notes required to reject, no approving your own request, budget checks, payroll locks. The dashboard has a *Waiting for my approval* card with the same count.

| Department | What appears (permission) |
| --- | --- |
| HR3 | Leave (`leave.approve`), overtime, official business, claims, timesheets, shift requests (`schedule.manage`) |
| HR1 / HR2 | Manpower requests, job offers, probation reviews, appraisals to rate (`performance.review`) and to approve (`performance.manage`), profile changes, document requests |
| HR4 | Salary adjustments, benefit enrollments, separations, check-up schedules, loans and cash advances, payroll to approve (`payroll.approve`, never your own computation) |
| ADM / LOG1 | Facility reservations, purchase requests (department head) and budget checks, purchase orders, stock requests |
| FIN | Vouchers to approve, payments to release, manual journal entries to post |
| CORE1 / CORE2 / LOG2 | Online room booking requests, table requests, vehicle trip requests |

What each person sees follows RBAC. A department approver sees their department, and a company-wide approver sees everything. Nobody sees their own requests.

## Backup approvers

Every approver can name **one backup** on the My approvals page. HR3 Admin (`approval.delegate.manage`) can set or change anyone's backup, and sees the full list there.

**When the backup covers:**

- automatically while the approver is on **approved leave**, or
- between two dates the approver gives (a trip or training that is not leave).

**What the backup gets.** While covering, the backup holds the approver's approval permissions with the same scope (`hr_merge_delegated_approvals()` in [app/Support/system/rbac.php](../app/Support/system/rbac.php)). So the approver's items appear in the backup's inbox and dashboard card under "You are covering for …". The backup can decide them on every module page, including the older HR3 leave, claims and timesheet pages. When the leave ends, the permissions go away on the next click.

**Who can be a backup:** staff in the approver's department, or someone who already approves the same kind of request company-wide (for example, HR3 Admin for a manager's leave). Department approvals mean "my department", so a backup from another department would get nothing usable.

Setting a backup notifies the backup, and the approver when HR made the change. Every change is in the audit trail.

## Escalation

`tools/cron/approval-escalations.php` runs every morning. Any request waiting longer than `approval_escalation_days` (erp setting, default **3**) is sent to the people who approve that kind of request company-wide: a bell notification, plus email and Discord if they are on. Each item is escalated **once**. `--dry-run` lists what would be sent.

```bash
0 8 * * * /usr/local/bin/php /home/<account>/<project>/tools/cron/approval-escalations.php
```
