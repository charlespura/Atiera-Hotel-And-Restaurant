# Guest loyalty points (CORE1 Hotel, CORE2 Restaurant, guest website)

Guests who join earn points for what they pay at the hotel and the restaurant, and use the points to pay less next
time. Guests who do not join see no difference.

| Layer | File |
|---|---|
| Staff page | `/core1/hotel/loyalty` → [LoyaltyController.php](../app/Http/Controllers/Core1/Hotel/LoyaltyController.php), [loyalty.tsx](../resources/js/pages/core1/hotel/loyalty.tsx) |
| Members (join, find, change) | [LoyaltyMembers.php](../app/Core1/Hotel/LoyaltyMembers.php) |
| Rules | [LoyaltyRules.php](../app/Core1/Hotel/LoyaltyRules.php) (saved in `erp_settings`, keys `loyalty_*`) |
| Points history | [LoyaltyPoints.php](../app/Core1/Hotel/LoyaltyPoints.php) |
| Using points with a code | [LoyaltyCodes.php](../app/Core1/Hotel/LoyaltyCodes.php) |
| Expiry, birthdays, reports | [LoyaltyExpiry.php](../app/Core1/Hotel/LoyaltyExpiry.php), [LoyaltyBirthdays.php](../app/Core1/Hotel/LoyaltyBirthdays.php), [LoyaltyReport.php](../app/Core1/Hotel/LoyaltyReport.php) |
| On a stay | [FrontDeskService.php](../app/Core1/Hotel/FrontDeskService.php) (check-out earns, the folio uses) |
| On a restaurant bill | [PosService.php](../app/Core2/Restaurant/PosService.php), [SaleCloser.php](../app/Core2/Restaurant/SaleCloser.php) |
| Guest website | [GuestLoyalty.php](../app/Core1/Booking/GuestLoyalty.php), [loyalty-panel.tsx](../resources/js/components/booking/loyalty-panel.tsx) |
| Daily job | `php artisan loyalty:daily` (09:00) |
| Tables | `loyalty_members`, `loyalty_points`, `loyalty_codes`, and four columns on `rest_orders` ([migration](../database/migrations/20270112_guest_loyalty.sql)) |
| Tests | `tests/Feature/Core1/Hotel/Loyalty*Test.php`, `tests/Feature/Booking/GuestLoyaltyTest.php`, `tests/Database/Core1LoyaltyTest.php` |

## Who does what

| Permission | Given to | What it allows |
|---|---|---|
| `loyalty.enroll` | Front Desk Officer, Restaurant Supervisor, Admin | Enroll guests, see members and their history, ask for a change of points |
| `loyalty.manage` | General Manager, Admin | Approve changes of points with a PIN, pause members, set the rules, see the reports |
| `frontdesk.manage` | Front Desk Officer | Use a member's points on a stay |
| `pos.use` | Servers | Put a member on a bill (by exact member number, email or phone; members are never listed) and use points |

Nobody can enroll themselves or handle a membership with their own email.

## The rules

All of them are changed under **Loyalty → Rules**. A change applies from the next bill; points already given stay.

| Rule | Default |
|---|---|
| Earning | 1 point for every ₱100 paid, after discounts |
| Value | 1 point takes ₱1 off |
| Fewest points at a time | 100 |
| Largest part of a bill | 50% |
| Expiry | 12 months without earning or using points, with an email 30 days before |
| Silver | ₱50,000 spent in the last 12 months: 25% extra points |
| Gold | ₱150,000 spent in the last 12 months: 50% extra points |
| Birthday | 100 points |

The program can be paused with one tick: nobody earns, uses or loses points, and balances are kept.

**No points** are earned on the service charge (it belongs to the staff), on what a company or travel agency pays (city
ledger), or on banquets. Stays and bills from before a guest joined earn nothing.

## The flow

1. **Join.** The front desk enrolls the guest (**Loyalty → Enroll a guest**, or from the stay or the guest profile), or the
   guest joins on their website account. An email is required, because the code for using points goes there. The birthday
   is optional and has no year.
2. **Earn.** A stay earns at check-out, for everything on the folio including meals charged to the room. A restaurant bill
   earns when it is paid, when the server put the member on it. Each stay or bill can earn only once, also when a button
   is clicked twice.
3. **Use.** Staff choose the number of points and press **Email a code to the guest**. The guest reads out the six digits
   and staff type them in. A code works once, for ten minutes, for that member, that bill and that number of points. After
   five wrong tries it stops, and a member can get five codes an hour. On a local computer no email is sent, so the code
   is shown on the page.
4. **On the bill.** A restaurant bill shows *Loyalty points* on its own line, below the discount, and the service charge
   stays whole. On a folio it is a *Discount* line. **Take points off** gives them back. So does voiding the order.
   While points are on a restaurant bill, dishes cannot be voided and the discount and member cannot change.
5. **Expire.** The daily job emails members before their points expire and takes the points off only after the full
   warning time. A failed email is tried again the next day, and nothing expires without a warning.
6. **Birthday.** Active members who earned points in the last 12 months get birthday points once a year. They do not
   restart the expiry clock.

A manager can add or take away points by hand: one person asks with a reason, and a different manager approves with
their PIN. Changing a membership's email also needs a manager's PIN, and the old address is told. The welcome email and this one go out from the queue; if one cannot be sent, everyone who enrolls
members gets a notification. The code for using points is sent while the desk waits, so they know at once whether it went out.

## Money and accounts

Points are not booked when they are earned. When they are used, the amount is booked like any other discount: a folio
line lowers 4000 Room revenue, 2200 Output VAT and 1100, and a restaurant sale is booked at the lower total. Points are
then earned on what is left to pay.

**Loyalty → Reports** shows what the hotel still owes guests in points and pesos, points given, used and expired per
month, every change by hand with both names, and which staff member put which member on restaurant bills. The same pair
many times can mean points are collected on other guests' bills.

## The points history

`loyalty_points` is a ledger: rows are only added, and a member's balance is always their sum. A unique key on kind, source
and source id is what makes every bill, code, birthday and expiry count once. A member is locked while points change, so
two bills cannot use the same points.

## Where it shows up

- Sidebar: *CORE1 · Hotel → Loyalty*; search: "loyalty", "points", "puntos", "membership".
- Front desk (a stay), POS (a bill) and Guests (a profile) show the membership.
- Guest website: **My booking** shows the points, their peso value, the last day to use them, the level and the last 50 entries.
- *Settings → Monitoring & maintenance → Scheduled jobs*: *Loyalty points*.
- The audit trail records joining, changes by hand, pausing, the email, the birthday and the rules.

## The screens

`pages/core1/hotel/loyalty.tsx` only chooses the view; the views are in `components/loyalty/`: the member list, one member,
enrolling (find the guest → their details → birthday and consent), the reports and the rules. Changing points or an email
takes two steps: the change, then the manager's PIN.

## Not built

- Points for banquets, and moving points between members.
- Booking points as a liability in FIN when they are earned. The amount owed is in the report.
- Using points on the website. It takes requests only, so there is no bill there to lower.
