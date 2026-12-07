# How the 10 departments connect

ATIERA Hotel & Restaurant runs all ten departments in one system: HR1–HR4, ADM, CORE1 (hotel), CORE2 (restaurant), LOG1 (supply chain), LOG2 (fleet) and FIN (financials). They share one database and call each other's helper functions directly. There are no integration APIs between them, so a record entered in one department is used by the others without being typed again.

This page lists every link. Each department's own guide explains its pages: [LOG1 and FIN](log1-fin.md), [CORE1, CORE2 and LOG2](core1-core2-log2.md), and the [full HR testing guide](full-hr-testing-guide.md).

## 1. Map

```mermaid
flowchart LR
  HR1[HR1 hiring] -->|new employee, login| HR3[HR3 time, leave, shifts]
  HR1 -->|manpower budget| FIN[FIN financials]
  HR3 -->|timesheets, leave| HR4[HR4 payroll]
  HR3 -->|claims| FIN
  HR4 -->|payroll, final pay| FIN
  HR3 -->|leave and shifts| LOG2[LOG2 fleet]
  HR3 -->|leave and shifts| CORE1[CORE1 hotel]
  HR3 -->|leave and shifts| LOG1[LOG1 supply chain]
  HR3 -->|leave and shifts| HR2[HR2 training]
  HR2 -->|training room| ADM[ADM facilities]
  HR2 -->|training cost| FIN
  CORE1 -->|occupancy, arrivals| PLAN[HR3 staffing planner]
  CORE2[CORE2 restaurant] -->|banquet guests| PLAN
  PLAN -->|shifts| HR3
  CORE2 -->|room charges| CORE1
  LOG2 -->|transfer fees| CORE1
  CORE1 -->|work orders, amenities| LOG1
  CORE2 -->|recipe stock| LOG1
  CORE2 <-->|halls| ADM
  LOG1 -->|budget check, bills| FIN
  CORE1 -->|folios, invoices| FIN
  CORE2 -->|sales, deposits| FIN
  LOG2 -->|fuel| FIN
  LOG1 -->|issued assets| HR4
```

## 2. Every link

| From → To | What happens | Where |
| --- | --- | --- |
| HR1 → HR3 | A hire creates the employee, the login, leave balances and onboarding tasks. | `hr1_hire()` in [app/Support/hr1/hr1.php](../app/Support/hr1/hr1.php) |
| HR1 → FIN | Approving a manpower request checks the department's salary budget (5100). | [hr1/recruitment/requisitions.php](../public/hr1/recruitment/requisitions.php) |
| HR3 → HR4 | Approved timesheets, attendance and unpaid leave go into payroll. | `hr4_compute_period()` |
| HR3, HR4 → FIN | Approved claims, payroll and final pay become payment vouchers; releasing them posts the journal entry. | `fin_sync_hr_vouchers()` |
| **HR3 → LOG2, CORE1, LOG1, HR2** | A driver, room attendant, technician or training participant on approved whole-day leave cannot be assigned. Someone with no HR3 shift at that time can be, with an overtime warning. Pickers list people on shift first and show people on leave as unavailable. | [app/Support/hr3/workforce.php](../app/Support/hr3/workforce.php) `wf_check()`, `wf_options()` |
| **HR2 → ADM** | A training session books its room or hall in ADM Facilities. Facility managers book at once; for others the booking waits for the Administrative office, who is notified. Clashes and room capacity are checked. Cancelling the session cancels the booking. | [hr2/training/sessions.php](../public/hr2/training/sessions.php) |
| **HR2 → FIN** | The estimated cost is checked against the paying department's 5800 Training and development budget and committed. Going over budget needs `budget.override` and a reason. When Finance records the trainer's bill for the session, the actual cost replaces the commitment. | same, and [fin/financials/payables.php](../public/fin/financials/payables.php) |
| **CORE1, CORE2 → HR3** | The staffing planner works out the staff needed each day for Housekeeping, Front Office and Food & Beverage from hotel occupancy, arrivals and banquet guests. It suggests free employees, and the manager assigns their shifts in one click. | [hr3/staffing/planner.php](../public/hr3/staffing/planner.php), `wf_staffing()` |
| CORE2 → CORE1 | Restaurant and room-service bills charged to a room appear on the folio. | `hotel_folio_post()` |
| LOG2 → CORE1 | A finished guest transfer adds its fee to the folio. | [log2/fleet/trips.php](../public/log2/fleet/trips.php) |
| CORE1 → LOG1 | Housekeeping sends room problems as work orders and requests amenities. | [core1/hotel/housekeeping.php](../public/core1/hotel/housekeeping.php) |
| CORE2 → LOG1 | Each sale takes its recipe ingredients from the outlet's storeroom. | `rest_close_sale()` |
| LOG2 ↔ LOG1 | Vehicles can be LOG1 assets, repairs are LOG1 work orders, supplier pickups link to purchase orders. | [log1/logistics/assets.php](../public/log1/logistics/assets.php) |
| CORE2 ↔ ADM | Banquets and staff bookings share the ADM hall list, so a hall is never double-booked. | `app/Support/core2/core2.php` |
| LOG1 → FIN | Purchase requests go through the department budget check; supplier bills are matched to the PO and receiving (3-way match). | [log1/logistics/requests.php](../public/log1/logistics/requests.php), [fin/financials/payables.php](../public/fin/financials/payables.php) |
| CORE1, CORE2, LOG2 → FIN | Every charge, payment, sale, deposit and fuel purchase posts its journal entry; city-ledger and banquet invoices are collected in Receivables. | `fin_post()` |
| LOG1 → HR4 | Clearance is refused while an asset or uniform is still issued to the employee. | [hr4/separation/requests.php](../public/hr4/separation/requests.php) |
| ADM ↔ LOG1 | Contracts and permits can be linked to suppliers; logistics documents can be filed in Records. | [adm/administrative/legal.php](../public/adm/administrative/legal.php) |
| **All → ATIERAbot** | The chatbot reads live records from every department within the user's permissions (section 6). | [app/Services/Chatbot/HrModuleDataTools.php](../app/Services/Chatbot/HrModuleDataTools.php) |

## 3. HR3 availability: who can be given work

`wf_check($employeeId, $from, $to)` answers one question for every department that assigns people:

| HR3 says | Result |
| --- | --- |
| Approved whole-day leave on that day | **Refused**: "Dino Driver is on approved Vacation Leave (Nov 30) in HR3. Choose another driver." |
| Approved half-day leave | Allowed, with a warning |
| No HR3 shift at that time | Allowed, with a warning that it counts as overtime |
| On shift | Allowed |

| Department | Checked when | Time checked |
| --- | --- | --- |
| LOG2 Trips | The dispatcher approves a trip with a driver | Departure to return |
| CORE1 Housekeeping | The supervisor assigns a room | The task day, 07:00–17:00 |
| LOG1 Work orders | A technician is assigned | The next 4 hours |
| HR2 Training | Participants are added (people on leave are skipped) | The session time |

## 4. Training room and budget

1. A training officer creates a session, chooses a room or hall from ADM Facilities, and enters the estimated cost and the paying department.
2. The system refuses a room that is already booked, or too small for the capacity.
3. The cost is checked against the department's 5800 budget and committed, so the budget page shows it as committed.
4. The room booking is Approved for facility managers, or Pending (and the Administrative office is notified) for others.
5. Finance records the trainer's bill in *FIN → Payables → Record a bill* and picks the session. The bill posts to 5800 for that department, and the commitment becomes actual spending.
6. Cancelling the session cancels the room booking and releases the commitment.

## 5. Staffing planner

*HR3 → Shift & Schedule → Staffing planner* (the first tab; `schedule.manage`) shows the next 7 days. For each day it lists rooms in house, rooms to clean, arrivals, departures and banquet guests. For each area it shows staff scheduled against staff needed, and how many are short.

| Area | Staff needed | Setting |
| --- | --- | --- |
| Housekeeping | Rooms to clean ÷ 14 per attendant, rounded up (rooms to clean = rooms in house the night before) | `staffing_rooms_per_attendant` |
| Front Office | 3 per day + 1 per 20 arrivals | `staffing_frontoffice_base`, `staffing_arrivals_per_agent` |
| Food & Beverage | 4 per day + 1 per 15 confirmed banquet guests | `staffing_fnb_base`, `staffing_guests_per_server` |

- An all-department scheduler (HR3 Admin) sets which HR department is each area (`staffing_dept_*`) and changes the ratios on the page.
- **Fill** lists the area's employees who are free that day: active, not yet scheduled, and not on approved leave. As many as the gap are pre-selected. The manager picks a shift and clicks **Assign shifts**. The HR3 schedule is written, and each employee is notified.
- A department manager can fill only their own department. The planner suggests people but never creates shifts on its own.

## 6. ATIERAbot across the departments

ATIERAbot's `get_module_records` tool reads these datasets. Each one is offered only to roles that have its page permission, with the same row scope as the page.

| Department | Datasets | Who sees what |
| --- | --- | --- |
| LOG1 | purchase requests, purchase orders, stock levels, suppliers, work orders | Requesters their own, department heads their department, purchasing and Finance all |
| FIN | budgets, payments, supplier bills, receivables, cash position | Finance all; department heads their department's budget |
| CORE1 | rooms, occupancy per night, reservations, housekeeping tasks, guest feedback | Front office all; room attendants their own rooms |
| CORE2 | sales per day and outlet, open orders, menu, banquets | Supervisors sales; servers and kitchen open orders and menu |
| LOG2 | trips, vehicles, fuel | Dispatchers all; staff their own requests; drivers the trips they drive |

**Returned:** business amounts such as budgets left, PO and bill totals, invoice balances, sales, stock value, fuel cost and cash balances, plus sums over all matching records. **Never returned:** anyone's pay (payroll, claim and final-pay vouchers show no amount or name), contact details of guests, suppliers or customers, ID and TIN numbers, and bank details. Guest names are shown to front-office roles only.

Example questions: "What is our occupancy this week?" (demo.frontdesk), "How much of the Kitchen budget is left?" (demo.manager), "Which items are low on stock?" (demo.inventory), "Show unpaid supplier bills" (demo.accountant), "What trips do I drive tomorrow?" (demo.driver).

## 7. Try it with the demo accounts

Import the demo seeds in order (the last one is `database/seeds/20261128_core_log2_seed.sql`). Password: `Demo@12345`. The seed gives the driver, the room attendant, the front desk and a server Day shifts today and tomorrow, and the driver approved vacation leave three days from today. It also maps the planner areas to the demo Housekeeping, Front Office and Food & Beverage departments.

1. **demo.hr3admin** → *Shift & Schedule → Staffing planner*: Front Office and Food & Beverage are short every day. Click **Fill** on a day and assign a free employee a Day (Demo) shift. They are notified, and the gap closes.
2. **demo.employee** → *Trips*: request a trip three days from today. **demo.dispatcher** opens it: the driver list shows *Dino Driver (Demo) · ON LEAVE*, and approving with him is refused. A trip on a day without a shift is approved with the overtime warning.
3. **demo.housekeeping** → *Housekeeping*: the attendant list shows *Ana Attendant (Demo) · on shift Day (Demo)*.
4. **demo.trainer** → *Training sessions*: create a session in the Training Room with an estimated cost of 3,000 for Human Resources (Demo). The room is requested from ADM, and **demo.adminofficer** approves it in *Facilities*. The 3,000 shows as committed in *FIN → Budgets*. Adding Dino on his leave day skips him.
5. **demo.accountant** → *FIN → Payables → Record a bill*: choose the session under *For an HR2 training session*. The session page then shows the bill, and the commitment is now actual spending.
6. Ask ATIERAbot the example questions in section 6 as each demo account.
