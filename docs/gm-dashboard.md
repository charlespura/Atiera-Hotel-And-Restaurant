# Owner / GM dashboard

Migration: `database/migrations/20261214_general_manager.sql` · Figures: [app/Shared/Executive/executive.php](../app/Shared/Executive/executive.php) · Page: **Workspace → GM Dashboard** ([shared/executive/dashboard.php](../public/shared/executive/dashboard.php))

All ten departments on one screen, for the **General Manager** role and for Admin and Super Admin (`executive.dashboard.view`).

The General Manager only views. The role has company-wide *view* permissions (analytics, employees, attendance, leave, schedules, rooms, housekeeping, inventory, assets, ledger, budgets, financial reports, fleet, records, legal). It has no approval or edit permission, so the Open links go to pages the GM can read but not change.

## What it shows

Pick a month. A running month counts up to today and is compared with the same days of the month before.

| Tile | How it is worked out |
| --- | --- |
| Occupancy | Room nights sold (the folio's nightly room lines) ÷ (active rooms × days) |
| ADR | Revenue of those room nights without VAT ÷ room nights sold |
| RevPAR | Revenue of those room nights without VAT ÷ (active rooms × days) |
| Total revenue | All revenue accounts in the general ledger, without VAT |
| Food and beverage | Ledger 4100 + 4110; bills, covers and average check from closed POS bills (without the service charge) |
| Banquets and events | Ledger 4200, and confirmed events in the next 7 days |
| Labor cost | Payrolls whose period ends in the month (gross pay without the service charge share, plus the employer share), computed or later, ÷ total revenue |
| Waiting for a decision | Every pending request in the company (the same sources as My approvals, without scope) |

There are two charts for the 30 days up to the end of the period (up to yesterday in a running month, because tonight's room nights are posted by the night audit):

- **Revenue by stream:** rooms, food and beverage, banquets and other, stacked by day.
- **Occupancy:** a separate chart, because two different scales never share one axis.

Both charts have a hover tooltip, a legend and a **Show as table** view. Colors are the shared chart series tokens (`--hr-series-1..3` in `hr-modules.css`), validated for color-blind safety in light and dark mode.

**Today:**

- in-house rooms, arrivals and departures;
- staff clocked in and on leave;
- open restaurant bills and table bookings;
- rooms out of order and vehicle trips.

**Money today** (from the ledger):

- cash and bank, receivables and payables;
- the service charge waiting for the next payroll;
- budget used this year.

Logistics adds low stock, open purchase orders and open work orders. The table of pending decisions is grouped by department, with the oldest item's age; items past the escalation limit are marked *Overdue*.

Money figures come from posted journal entries, so they match the financial statements. A month with no posted entries shows zeros.
