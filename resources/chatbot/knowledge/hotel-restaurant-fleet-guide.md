# Hotel, restaurant and fleet guide (CORE1, CORE2, LOG2): reservations, front desk, housekeeping, POS, banquets, vehicle trips
Source: /core1/hotel/frontdesk.php

This guide explains how the hotel, restaurant and fleet pages work. It describes the system's workflow only and does not set company policy. Current reservations, orders and trips come from live system data. Each page shows only what the signed-in person's role allows.

## Reservations and online booking / reservation, booking, pa-book ng kwarto

Front desk staff create reservations in CORE1 → Reservations (/core1/hotel/reservations.php) for walk-in, phone, email, travel agency and corporate guests. The Availability tab shows how many rooms of each type are free each night. Guests can also send a request from the public booking page (/booking/). A request is not confirmed until the front desk confirms it; nothing is charged online. A deposit of one night holds the room and is kept until check-in. When a reservation is cancelled, the deposit is refunded or kept as a cancellation fee; a guest who does not arrive is marked no-show.

## Check-in and check-out / mag check-in, check-out, folio

1. CORE1 → Front desk (/core1/hotel/frontdesk.php) → Arrivals: open the guest and choose a clean room. The guest's ID number is stored encrypted.
2. While the guest stays, charges go on the folio: room nights (posted by the night audit), restaurant bills charged to the room, airport transfers, laundry and minibar. Payments and discounts are recorded on the same folio.
3. At check-out the balance must be zero: the guest pays, or the balance is billed to the guest's company (city ledger) as a FIN invoice. The room goes to housekeeping and the guest gets a feedback link.
4. Run the night audit once each night: it posts tonight's room charge for every in-house guest and plans tomorrow's cleaning.

## Housekeeping / linis ng kwarto, dirty room, out of order

CORE1 → Housekeeping (/core1/hotel/housekeeping.php) lists the rooms to clean each day. Room attendants see only the rooms assigned to them and mark them Done. A supervisor inspects the room; after inspection it is ready for the next guest. Rooms with a problem can be set out of order (they are not sold) and the problem is sent to maintenance (LOG1 work order).

## Lost and found / naiwan, nawala, nakapulot ng gamit

CORE1 → Lost & Found (/core1/hotel/lost-found.php). Any employee who finds an item logs it under "Report a found item" (where, when, a photo) and gets a tag number, then brings it to the Lost & Found desk (Housekeeping office). The desk receives it into storage: valuables in the safe with a seal number and a second person, cash to the FIN cashier with a receipt. A guest who lost something asks the front desk or uses "Lost something?" on the guest website and gets a reference number. When the desk matches an item to the guest, the guest gets a claim code by email; they pick it up with the code and an ID (someone else needs an authorization letter), or it is sent by courier, cash on delivery. Items nobody claims are kept 180 days (food and drinks 1 day), then an approver decides the disposal with a witness.

## Loyalty points / points, puntos, member, membership, Silver, Gold

CORE1 → Loyalty (/core1/hotel/loyalty.php) keeps the guests who joined the loyalty program. The front desk enrolls a guest with their email (required) and, if they like, their birthday; guests can also join on their account on the guest website. A stay earns points at check-out for what the guest paid, including meals charged to the room. A restaurant bill earns when it is paid, if the server put the member on it with their member number, email or phone. The service charge, what a company pays and banquets earn no points. Silver and Gold members earn extra points.

To use points: open the stay in Front desk or the bill in POS, choose how many points, and press "Email a code to the guest". The guest reads out the six-digit code and you type it in; it works once, for ten minutes. "Take points off" gives them back. The Rules tab shows how many pesos earn a point, what a point is worth, the fewest points and the largest part of a bill. Points expire after some months without activity, and the guest is emailed first. Changing points by hand or a member's email needs a different manager's PIN. Staff cannot handle their own membership. Managers see points given, used and still owed under Reports.

## Restaurant orders and billing / order, bill, charge to room, POS

CORE2 → POS (/core2/restaurant/pos.php): seat a table or open a take-out or room-service order, add dishes, and send them to the kitchen. The kitchen marks dishes ready on the kitchen display. The bill is paid by cash, card or e-wallet, or charged to an in-house guest's room. Open the bill and press Print bill before payment, Print receipt after it, or Print room slip for the guest to sign; a supervisor finds an older bill under Sales, and a second copy says Reprint. Discounts and voids need a supervisor and a reason. Each sale takes the recipe ingredients out of the storeroom automatically.

## Banquets and events / kasal, debut, event, function hall

CORE2 → Banquets (/core2/restaurant/banquets.php) records event inquiries with the hall, date, number of guests and price per guest. Confirming the event books the hall; a hall that is already booked cannot be booked twice, also for staff meetings. The deposit gets an official receipt. After the event, the final headcount is billed in FIN and the deposit is deducted.

## Requesting a vehicle / van, sasakyan, airport pickup, driver

Any employee can request a vehicle trip in LOG2 → Trips (/log2/fleet/trips.php) with the purpose, pickup, destination and times. The dispatcher assigns a vehicle and a licensed driver; you are notified. The driver records the odometer at the start and end, and any fuel bought. Airport transfers for hotel guests are requested from the reservation, and their fee is added to the guest's folio when the trip is done. Vehicles are no longer booked in Administrative → Facilities.
