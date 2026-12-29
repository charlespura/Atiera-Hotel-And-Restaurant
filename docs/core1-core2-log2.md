# CORE1 Hotel, CORE2 Restaurant and LOG2 Fleet

Built on 2026-11-28, after [LOG1 and FIN](log1-fin.md). Like every other department, they live in this system with their own sidebar sections, roles and permissions, and they share the login, employee list, audit trail, notifications, search, exports and dashboard. They connect through shared tables and helper functions, not APIs:

- [app/Core1/core1.php](../app/Core1/core1.php): rates and availability, the guest folio (`hotel_folio_post()` writes every folio line and its journal entry), room nights, deposits, housekeeping tasks, occupancy forecast.
- [app/Core2/core2.php](../app/Core2/core2.php): order totals and `rest_close_sale()` (revenue, recipe stock and cost of sales in one step), banquet hall clash check.
- [app/Log2/log2.php](../app/Log2/log2.php): vehicle and driver clash checks, registration, insurance and license checks, fuel posting.
- [app/Core1/Hotel/booking.php](../app/Core1/Hotel/booking.php) and [app/Core1/Hotel/site.php](../app/Core1/Hotel/site.php): the guest website (its own session, no staff login) and its photos and hotel details. See [booking-site.md](booking-site.md).

Tables, roles and permissions: [20261128_core1_core2_log2.sql](../database/migrations/20261128_core1_core2_log2.sql). Guest prices (rooms, menu, transfers, banquets) include VAT; FIN splits it out (`fin_vat_split()`). Dine-in and room-service bills and banquets add a 10% service charge (VAT-able) that belongs to the staff ([payroll-upgrades.md](payroll-upgrades.md#service-charge-ra-11360)).

## 1. CORE1 Hotel

| Page | What it does |
| --- | --- |
| [Front desk](../public/core1/hotel/frontdesk.php) | Arrivals, in-house guests and departures. Check-in needs a clean or inspected room that is free; the guest's ID is stored encrypted; deposits are applied to the stay. The folio takes charges (restaurant, minibar, laundry, transport, other), discounts, payments, refunds, the [senior citizen and PWD discount](senior-pwd-discount.md), and "bill to company" (moves the balance to the company's FIN city-ledger account as an invoice). **Move room** takes a guest to another clean, free room during the stay: the nights before today keep their price, the desk chooses the old rate or the new room's rate for the nights left, the old room goes to housekeeping (or out of order, with a repair reason), and every move stays on the stay's history. **Take ₱… and check out** takes the last payment and checks out in one step. Check-out posts any room nights not charged yet, and the fee of every guest transfer that did not finish yet (the guest pays for the ride before it starts), needs a zero balance, sends the room to housekeeping and gives a feedback link. A guest with an email address gets a thank-you email with the final bill attached and that link; the queue worker sends it, so the desk never waits, and the stay shows whether it is waiting, sent or failed (with **Email it again**). Local installs email no guest. **Print bill** opens an A4 PDF for the guest: *Bill so far* while they are in house (with the nights not charged yet and the transfers not finished yet in the amount to pay), and the *Final bill* after check-out, also from the reservation. The VAT comes from the journal entries, a restaurant order is one line, and the reason of a discount is left out. Every copy is kept in `hotel_bill_prints` and the audit trail, and a second copy of the final bill says *Reprint*. **Print slip**, beside each deposit and payment on the bill (also in Reservations), opens a half-page *Payment slip* with its own number (`PS-2027-0001`, kept in `hotel_payment_slips`); it records no money, and later copies keep the number and say *Reprint*. Neither is an official BIR invoice. The **night audit** posts tonight's room charge once per in-house guest and plans tomorrow's stay-over cleaning. |
| [Reservations](../public/core1/hotel/reservations.php) | Availability for 14 nights per room type, new reservations (walk-in, phone, email, agency, corporate), online requests to confirm or decline (the guest is emailed by the queue worker; if the email cannot be sent after four tries, everyone who manages reservations gets a notification), room assignment, date changes, deposits (held in 2300 until check-in), cancellations and no-shows (deposit refunded or kept as a fee), airport transfers through LOG2. A type is never sold beyond its rooms that are not out of order. |
| [Rooms and rates](../public/core1/hotel/rooms.php) | Room status board per floor (occupied, vacant ready, dirty, out of order) and a 7-day occupancy forecast; room types with base rates and extra-person rates; rooms; seasonal rates; the department that earns room revenue. |
| [Housekeeping](../public/core1/hotel/housekeeping.php) | Daily tasks (check-out cleans from check-out, stay-over cleans from the night audit), assignment to room attendants, done → inspected (the room becomes ready to sell), out-of-order rooms, room problems sent to LOG1 maintenance, amenities requested from LOG1 storerooms. Attendants see only their own rooms. |
| [Lost & Found](../app/Http/Controllers/Core1/Hotel/LostFoundController.php) | Every employee logs an item they found (tag number, photo); the desk (Housekeeping, Front Desk) receives it into storage, answers guests who lost something (also from `/booking/lost-found.php`), matches the item to its owner and releases it with a claim code or by courier (COD). Unclaimed items are disposed of after 180 days with an approver and a witness. See [lost-and-found.md](lost-and-found.md). |
| [Guests and feedback](../public/core1/hotel/guests.php) | Guest profiles with stays, nights, total spent and ratings; preferences, VIP, blacklist (blocks booking and check-in), the company that pays; feedback from the guest's link or recorded by staff. |
| [Loyalty](../app/Http/Controllers/Core1/Hotel/LoyaltyController.php) | Guests who join earn points for what they pay at check-out and at the restaurant, and use them for up to half of a bill with a code sent to their email. Members and their points history, enrolling, Silver and Gold levels, rules, and reports of points given, used, expired and still owed. See [loyalty.md](loyalty.md). |
| [Website](../public/core1/hotel/website.php) | What the guest website says: headline, introduction, highlights, events text, address, phone, email, landing-page and events photos. Room-type photos are edited on Rooms and rates. |
| [/booking/](../public/booking/index.php) (public) | The guest website ([booking-site.md](booking-site.md)): rooms with photos, restaurants, events and contact details. Guests choose dates and see free room types with the price for the stay, then send a request; they can also request a restaurant table, which CORE2 confirms in Tables → Online requests. Nothing is charged; the front desk confirms it. Guests can check their request with the reference and email, and rate their stay after check-out ([feedback.php](../public/booking/feedback.php)). Honeypot field and per-session rate limit against spam. |

## 2. CORE2 Restaurant

| Page | What it does |
| --- | --- |
| [POS](../public/core2/restaurant/pos.php) | Table floor per outlet, dine-in, take-out and room service. Dishes are added and sent to the kitchen in one batch; servers mark ready dishes served. The bill is paid by cash (change shown), card or e-wallet, or charged to an in-house guest's room. Discounts and voids need `pos.supervise` and a reason; the [senior citizen and PWD discount](senior-pwd-discount.md) does not. Quick taps on a dish are saved together, the floor refreshes itself, and the page opens with the outlet used last. A loyalty member can be put on the bill to earn or use points. **Print bill** gives the guest the bill before payment, **Print receipt** the receipt after it (payment, change, and the VAT from the journal entry), and **Print room slip** a slip to sign when the bill goes on a room. They are 72 mm wide for an 80 mm printer. Every copy is kept in `rest_bill_prints` and the audit trail, and copies after the first say *Reprint*. The papers use the hotel name, address and TIN from HR4 → Remittances, and are not an official BIR invoice. Daily sales by outlet and payment method, best sellers, voids. |
| [QR orders](../public/core2/restaurant/qr.php) | Digital room service and QR table ordering ([qr-ordering.md](qr-ordering.md)). Guests scan the code on a table or in their room and order from their phone (a room first checks the checked-in guest's last name). Servers accept the order, which adds the dishes to the table's or stay's POS bill and sends them to the kitchen, or reject it with a reason the guest reads. The guest's phone shows Received → Preparing → Ready / On the way → Served. Printable QR codes per table and room, a new code when one is lost, and an on/off switch. |
| [Kitchen display](../public/core2/restaurant/kitchen.php) | Dishes sent from the POS by order, oldest first, with the waiting time (red after 15 minutes); Start → Ready. Refreshes every 20 seconds. |
| [Tables](../public/core2/restaurant/tables.php) | Table bookings (no double booking within 2 hours); seating a booking opens its order in the POS; table setup per outlet; **Online requests** from the guest website to confirm (optionally on a table) or decline with a note for the guest. The guest is emailed by the queue worker, and staff get a notification if the email cannot be sent. |
| [Menu and recipes](../public/core2/restaurant/menu.php) | Menu items and prices, availability ("86" when sold out), and each dish's recipe from LOG1 stock items with its food cost %. Outlets choose their storeroom and revenue department. |
| [Banquets and events](../public/core2/restaurant/banquets.php) | Inquiry → confirmed (books the hall in ADM Facilities, refused if taken) → deposit (FIN official receipt) → billed after the event for the final headcount (FIN invoice, deposit applied) or cancelled (hall released; deposit refunded or kept). An inquiry, booking, deposit, bill or cancellation sent twice (a double click) is recorded once. Shows the suggested service staff (1 per 15 guests) for HR3 scheduling. |

## 3. LOG2 Fleet

| Page | What it does |
| --- | --- |
| [Trips](../public/log2/fleet/trips.php) | Requests (staff trips, guest transfers from the front desk, supplier pickups for LOG1 POs, deliveries) → the dispatcher assigns a vehicle and driver (seats, overlapping trips, registration, insurance and license are checked) → the driver starts and finishes with the odometer and any fuel bought. A finished guest transfer adds its fee to the guest folio, unless the guest paid it at check-out already. A transfer that is cancelled or rejected after its fee was charged comes off the bill again, and the front desk is told to refund a guest who already left. |
| [Vehicles and drivers](../public/log2/fleet/vehicles.php) | Fleet register with odometer, LTO registration and insurance expiry, link to the LOG1 asset; maintenance as LOG1 work orders (finishing the work order makes the vehicle available again); drivers with license number, type and expiry; 30-day expiry warnings. |
| [Fuel and costs](../public/log2/fleet/costs.php) | Fuel log (posted to FIN and the department budget); cost per vehicle (fuel and repair parts, cost per km, km per liter), per department and per trip type, and guest-transfer revenue. |

The ADM "Hotel service van" and any future van bookings were moved here by the migration (plate set to `TBD-…`; enter the real plate). ADM Facilities no longer offers vehicles.

## 4. What each step posts in the ledger

| Event | Debit | Credit |
| --- | --- | --- |
| Deposit before check-in | Cash/bank | 2300 Guest deposits |
| Check-in (deposit applied) | 2300 | 1100 AR guests |
| Room night (night audit or check-out) | 1100 | 4000 Room revenue + 2200 Output VAT |
| Folio charge | 1100 | 4100 Food / 4110 Beverage / 4300 Other operating revenue + 2200 |
| Discount on a folio | 4000 + 2200 | 1100 |
| Senior citizen or PWD discount on a folio | 2200 + 4800 Senior citizen and PWD discounts | 1100 |
| Loyalty points used on a folio | 4000 + 2200 | 1100 (the same as a discount) |
| Loyalty points used in the restaurant | (none of their own) | The sale is booked at the lower total |
| Folio payment | Cash/bank | 1100 |
| Bill to company | 1110 AR city ledger | 1100 (and a FIN invoice for collection) |
| Cancellation or no-show fee | 2300 | 4900 Other income |
| Restaurant sale paid | Cash/bank (+ 4800 for a senior or PWD) | 4100 + 4110 + 2200 (+ 2170 Service charges payable on dine-in and room service) |
| Restaurant sale charged to room | 1100 (folio line) | 4100 + 4110 + 2200 (+ 2170) |
| Recipe ingredients used | 5000 Cost of food / 5010 Cost of beverage (outlet department) | Inventory |
| Banquet deposit | Cash/bank | 2300 |
| Banquet billed | 1110 | 4200 Banquet revenue + 2170 service charge + 2200 |
| Banquet deposit applied | 2300 | 1110 |
| Fuel | 5600 Transportation and fuel (department) | Petty cash or bank |

## 5. Connections

| From → To | What happens |
| --- | --- |
| CORE2 → CORE1 | Restaurant and room-service bills charged to the room appear on the folio. Their loyalty points are earned at check-out, with the rest of the stay. |
| LOG2 → CORE1 | A finished airport or city transfer adds its fee to the folio. |
| CORE1 → LOG2 | Front desk requests guest transfers from the reservation or the folio. |
| CORE1 → LOG1 | Housekeeping sends room problems as work orders and requests amenities from the storerooms. |
| CORE2 → LOG1 | Every sale takes its recipe ingredients from the outlet's storeroom; shortfalls are noted on the order and sent to the storekeeper. Banquets link to purchase requests. |
| LOG2 ↔ LOG1 | Vehicles can be LOG1 assets; repairs are LOG1 work orders; supplier pickups link to purchase orders. |
| CORE1/CORE2/LOG2 → FIN | Every charge, payment, sale, deposit and fuel purchase posts its journal entry; city-ledger and banquet invoices are collected in FIN Receivables (they cannot be voided there because their revenue was posted by the module). Fuel counts against department budgets. |
| CORE2 ↔ ADM | Banquets and staff bookings share the ADM hall list, so a hall is never double-booked. |
| ADM → LOG2 | Vehicles moved from ADM Facilities to the fleet. |
| CORE1/CORE2 → HR3 | The *Staffing planner* (opened from the dashboard's *Staffing outlook* card) turns occupancy, arrivals and banquet guests into staff needed per day for Housekeeping, Front Office and Food & Beverage, suggests free employees and assigns their shifts. See [how the departments connect](department-links.md#5-staffing-planner). |
| HR3 → LOG2/CORE1 | Dispatch refuses a driver, and housekeeping a room attendant, who is on approved leave that day; no HR3 shift gives an overtime warning. The pickers show who is on shift. |
| HR → all | Room attendants, servers, cooks, coordinators, dispatchers and drivers are employees; their accounts and roles are managed in HR and RBAC. |

## 6. Roles

| Role | What they do |
| --- | --- |
| Front Desk Officer | Reservations, front desk and folios, night audit, guests, loyalty members, transfer requests |
| Housekeeping Supervisor | Plans and inspects cleaning, out-of-order rooms, requests amenities for the department |
| Room Attendant | Cleans the rooms assigned to them |
| Restaurant Supervisor | Everything in CORE2, including discounts, voids, sales, menu and banquets |
| Restaurant Server | POS (including finding a loyalty member and using their points) and table bookings |
| Kitchen Staff | Kitchen display |
| Banquet Coordinator | Banquets and events, table bookings |
| Fleet Dispatcher | Vehicles, drivers, trip approval, fuel, transport costs |
| Driver | Their own trips |
| Every employee | Can request a vehicle trip for their own work; department heads for their department |

## 7. Settings (`erp_settings`)

| Key | Default | Meaning |
| --- | --- | --- |
| `hotel_checkin_time` / `hotel_checkout_time` | 14:00 / 12:00 | Shown to guests and at the front desk |
| `hotel_deposit_nights` | 1 | Deposit asked to confirm a reservation |
| `hotel_department_id` | (empty) | Department that earns room revenue; set on *Rooms → Room types and rooms* |
| `guest_transfer_fee` | 1500 | Default airport transfer fee on the folio |
| `loyalty_*` | 1 point per ₱100, worth ₱1 | The loyalty program's rules, set on *Loyalty → Rules* ([loyalty.md](loyalty.md)) |
| `staffing_*` | 14 rooms per attendant; 3 + 1 per 20 arrivals; 4 + 1 per 15 banquet guests | Staffing planner ratios and the HR department of each area; set on *HR3 → Shift & Schedule → Staffing planner* |

## 8. Try it with the demo accounts

Import `database/seeds/20261128_core_log2_seed.sql` after the other demo seeds. Password: `Demo@12345`.

1. Open `/booking/` (not signed in), choose dates and send a request. As **demo.frontdesk**, confirm it under *Reservations → Online requests*.
2. **demo.frontdesk** → *Front desk → Arrivals*: check in RES-DEMO-0001 to D201. The deposit is already on the folio.
3. **demo.server** → *POS*: seat table T1, add dishes, send them; **demo.cook** marks them ready on the *Kitchen display*; the server charges the bill to room D201.
4. **demo.dispatcher** → *Trips*: approve TRP-DEMO-0001 with a vehicle and **demo.driver**; the driver starts and finishes it. The transfer fee appears on the D201 folio.
5. **demo.frontdesk** → *Night audit*; then check out RES-DEMO-0004 by moving the balance to Acme (city ledger). See the invoice in *FIN → Receivables*.
6. **demo.attendant** finishes room D202; **demo.housekeeping** inspects it.
7. **demo.banquet** → *Banquets*: try a second event in Function Hall A at the wedding's time; confirming is refused, and so is a staff booking of the hall in ADM.
8. **demo.finance** → *FIN → Reports*: room, food, beverage, banquet and transport revenue in the income statement; the trial balance stays balanced.
9. **demo.dispatcher**: approving a trip three days from today with **demo.driver** is refused, because he is on approved leave in HR3. See [how the departments connect, section 7](department-links.md#7-try-it-with-the-demo-accounts) for the staffing planner and training scenarios.

## 9. Not built yet

- Online payment on the booking page (it sends requests only; the user chose this).
- Split folios and group bookings.
- Monthly depreciation of vehicles and other assets.
- GPS tracking of vehicles; trips record the odometer only.
