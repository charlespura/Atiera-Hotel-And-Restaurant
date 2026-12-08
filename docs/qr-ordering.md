# Digital room service and QR table ordering (CORE2)

Built on 2026-12-02. Guests order from their own phone by scanning a QR code on a restaurant table or in a hotel room. It is part of **CORE2 Restaurant** and plugs into the existing POS, kitchen display and CORE1 guest folio. Nothing about billing changes: the bill is still closed in the POS.

| Part | Where |
| --- | --- |
| Guest ordering page (no login) | [public/booking/order.php](../public/booking/order.php) |
| Staff page: incoming orders and QR codes | [/core2/restaurant/qr.php](../public/core2/restaurant/qr.php) (Restaurant → QR orders) |
| Helpers | [app/Core2/Restaurant/qr-ordering.php](../app/Core2/Restaurant/qr-ordering.php) |
| Tables and settings | [database/migrations/20261221_qr_ordering.sql](../database/migrations/20261221_qr_ordering.sql) |
| Tests | [tests/unit/qr-ordering.test.cjs](../tests/unit/qr-ordering.test.cjs) |

## How it works

1. **QR codes.** Restaurant → QR orders → *QR codes* (`table.manage` or `pos.supervise`) shows a code for every table (per outlet) and every hotel room, ready to print. Each code holds only a random 32-character key (`rest_tables.qr_key`, `hotel_rooms.qr_key`). *New code* replaces a lost or copied code; the old printed code stops working. The same tab turns QR ordering on or off for everyone.
2. **The guest scans it.** `/booking/order.php?k=<key>` opens the menu (available dishes only, VAT-inclusive prices) with a + / − stepper, a note per dish and a running total that includes the service charge.
   - **Table:** the guest can add their name and sends the order.
   - **Room:** the guest first types the last name the room is booked under. It must match the guest **checked in** to that room in CORE1 (5 tries per 10 minutes). Orders go to the outlet in the `qr_room_outlet` setting (default *Room service*).
   - Orders are refused outside the outlet's opening hours, with more than 3 orders already waiting at that table or room, or more than 6 orders per 10 minutes from one phone. A hidden bot field and the form token protect the form.
3. **Staff accept it.** Restaurant → QR orders → *Incoming* (`pos.use`) lists waiting orders, oldest first (red after 5 minutes), and refreshes every 20 seconds. Servers are notified, and the POS shows a banner while any are waiting.
   - **Accept** adds the dishes to the table's open POS bill (or opens one, with the number of guests) or to the stay's open room-service bill, and sends them straight to the kitchen display. The bill and its dishes are marked *QR*.
   - **Reject** needs a reason, which the guest reads on their phone. A room order whose guest has checked out cannot be accepted.
   - The guest can cancel the order while it is still waiting.
4. **The guest follows it.** The status link (`…&o=<secret>`) shows **Received → Preparing → Ready / On the way → Served / Delivered**, from the kitchen display and POS statuses, and refreshes itself. Dishes the restaurant voids show as removed.
5. **Billing is unchanged.** The server closes the bill in the POS: paid at the table, or **Charge to room** for room service (the bill already carries the stay). Revenue, service charge, VAT, recipe stock and cost of sales post exactly as for any POS sale ([core1-core2-log2.md](core1-core2-log2.md)).

Self-service kiosks in the lobby or restaurant use the same queue: their orders arrive under *Incoming* as "Kiosk · <name>", and each opens its own POS bill that the guest pays at the counter. See [kiosk.md](kiosk.md).

## Settings (`erp_settings`)

| Key | Default | Meaning |
| --- | --- | --- |
| `qr_ordering_enabled` | `1` | `0` pauses QR ordering; guests are asked to call the staff. Also switched on the QR codes tab. |
| `qr_room_outlet` | `Room service` | Name of the outlet that cooks room orders. |

## Audit trail

`core2.qr_order.place`, `core2.qr_order.accept`, `core2.qr_order.reject`, `core2.qr_order.cancel`, `core2.qr_code.renew` and `core2.qr_ordering.on` / `off`.
