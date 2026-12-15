# Self-service kiosk with an AI helper

Built on 2026-12-03. The kiosk is a touch screen in the lobby or the restaurant. Guests can **order food** (dine-in or take-out) or **request a room**, by tapping or by talking to an **AI helper**. **Nothing is paid at the kiosk**: guests pay at the counter or the front desk.

The kiosk is a hybrid: the AI helps the guest, and the system makes the decisions.

| Part | Who does it |
| --- | --- |
| Understanding what the guest wants, recommending dishes and rooms | AI helper (Groq) |
| Dishes, prices, opening hours, free rooms and room prices | The database, checked again on every request |
| Sending the order or the room request | The guest's own tap on **Send** |
| Payment | Cashier (POS) or front desk, as usual |
| Accepting the order and cooking it | Staff in Restaurant → QR orders, then the kitchen display |

## Files

| Part | Where |
| --- | --- |
| Kiosk screen (no login) | `/kiosk/` → [guest.tsx](../resources/js/pages/kiosk/guest.tsx), [components/kiosk/](../resources/js/components/kiosk/), [kiosk.css](../public/assets/css/kiosk.css) |
| Kiosk endpoint (JSON) | [public/kiosk/api.php](../public/kiosk/api.php) |
| Order status on the guest's phone | [public/kiosk/status.php](../public/kiosk/status.php) |
| Helpers: cart, orders, rooms | [app/Core1/Hotel/guest-kiosk.php](../app/Core1/Hotel/guest-kiosk.php) |
| AI helper | [app/Services/Kiosk/KioskAssistant.php](../app/Services/Kiosk/KioskAssistant.php) |
| Staff page | Restaurant → QR orders → **Kiosks** ([/core2/restaurant/qr.php](../public/core2/restaurant/qr.php)) |
| Database | [database/migrations/20261222_kiosk.sql](../database/migrations/20261222_kiosk.sql) |
| Tests | `tests/Feature/Booking/GuestKioskTest.php`, `tests/js/shipped-assets.test.cjs` |

This is not the staff **clock-in kiosk** of Time & Attendance (`app/Hr3/TimeCheck/kiosk.php`, table `kiosk_devices`). The two are separate.

## Set it up

1. Import `database/migrations/20261222_kiosk.sql` into `atiera_db` (safe to run again).
2. The AI helper uses ATIERAbot's Groq key: `GROQ_API_CHATBOT` in `.env`. Optional: `GROQ_KIOSK_MODEL` picks a different model for the kiosk; otherwise it uses `GROQ_CHATBOT_MODEL`, with the same fallback model and shared rate limits ([chatbot.md](chatbot.md)). Without a key, the kiosk still works by touch, and the AI button says it is not set up.
3. As staff with `table.manage` or `pos.supervise`, open **Restaurant → QR orders → Kiosks** and add a kiosk:
   - **Name**, for example "Lobby kiosk". Guests see it at the top of the screen.
   - **Food orders cooked by**: the restaurant (outlet) that receives its orders, or *No food orders*.
   - **Takes room requests**.
4. Open the kiosk's link (`/kiosk/?k=…`) once on the kiosk's screen. The screen remembers it, and the key disappears from the address bar. Run the browser in full-screen or kiosk mode, for example `chrome --kiosk https://…/kiosk/?k=…`.
5. If a link was copied, press **New link**: the old link stops working. **Turn off** stops one kiosk; **Pause all kiosks** stops every kiosk; **Turn AI helper off** hides the AI everywhere.

## What the guest does

**Order food**
1. Choose **Dine in** or **Take out**.
2. Tap dishes (by category) or ask the AI. The bar at the bottom shows the total, including the service charge where it applies (dine-in).
3. **Review order**: change amounts, add a note for the kitchen, type a name ("we call this name when your order is ready") and tap **Send order**.
4. The screen shows the order number (`KIO-2026-0001`), the amount to pay at the counter and a QR code. The QR code opens the order's status on the guest's phone: Received → Preparing → Ready → Served / Picked up.

**Book a room**
1. Choose the dates (or *Tonight*, *Tomorrow*, *2 nights*) and the number of guests, then **Show free rooms**. Each room type shows its photo, how many are free and the price for the whole stay, VAT included.
2. **Choose this room**, then type the first and last name, mobile (email optional) and requests, agree to the privacy notice, and **Send request**.
3. The screen shows the reference (`RES-…`) and asks the guest to go to the front desk.

**Ask the AI helper**: type or tap the microphone (Chrome's speech recognition, English or Filipino). Examples: "Something spicy for two under ₱800", "Gusto ko ng adobo, dine in", "A room tonight for 2 adults". The AI fills the cart or the room form and says what it changed; the guest still reviews it and taps **Send**. The speaker button reads replies aloud.

The kiosk switches between **English and Filipino** (EN / FIL). After 75 seconds without a touch it asks "Are you still there?" and starts over after 20 more seconds, so the next guest never sees someone else's order. A finished order or request goes back to the start after 45 seconds.

## What staff do

- **Food orders** arrive in **Restaurant → QR orders → Incoming** as "Kiosk · Lobby kiosk", with "the guest pays at the counter". Servers are notified. **Accept** opens a new POS bill (marked *Kiosk order*, source `Kiosk`) and sends the dishes to the kitchen display. When the guest comes to the counter with the order number, take the payment in the POS as usual. **Reject** needs a reason, which the guest sees on the status page.
- **Room requests** arrive in **Hotel → Reservations → Online requests** with source *Kiosk* and "Sent from Lobby kiosk" in the requests. Staff with `reservation.manage` are notified. Confirm the room and take the deposit at the front desk.

## What the AI can and cannot do

The AI helper gets the menu (dishes with short codes M1, M2, …, prices and descriptions), the room types, today's date, the opening hours and the current cart. It has seven tools: `add_to_cart`, `set_quantity`, `clear_cart`, `set_order_type`, `show_cart`, `find_rooms` and `choose_room`.

- It **cannot** send an order, send a room request, take a payment, give a discount or confirm a booking. No such tool exists.
- It can only use dish codes from the menu. An unknown code is refused, so it cannot invent a dish or a price. Every tool runs through the same server checks as the buttons.
- Its replies are plain text: markdown and links are removed, and the screen shows them as text, never as HTML.
- The conversation (last 12 messages) stays in the kiosk's session and is deleted when the kiosk starts over. Guest messages and the menu are sent to Groq; names and mobile numbers typed in the room form are not.
- Limits: 600 bytes per message, 15 questions per minute per kiosk, at most 4 Groq calls per question, and ATIERAbot's shared Groq budget. When Groq is busy, the kiosk says so and the buttons keep working.

## Protection

- Every request carries the kiosk's secret key (32 hex characters, `guest_kiosks.device_key`); a turned-off kiosk or an old link gets "not set up".
- The kiosk has its own session (`ATIERA_KIOSK`, separate from staff and the guest website) and form token (`X-CSRF-Token` header).
- Rate limits per kiosk: 20 orders per 10 minutes, 8 room requests per 15 minutes, and at most 25 food orders waiting for staff.
- Orders are refused outside the outlet's opening hours. Dishes, prices and free rooms are checked again when the guest taps Send.
- A hidden bot field, and database errors are logged instead of shown.

## Settings (`erp_settings`)

| Key | Default | Meaning |
| --- | --- | --- |
| `kiosk_enabled` | `1` | `0` pauses every kiosk; guests are asked to order at the counter. |
| `kiosk_ai_enabled` | `1` | `0` hides the AI helper; touch ordering keeps working. |

## Audit trail

`core2.kiosk_order.place`, `core1.kiosk_room.request`, `core2.kiosk.add`, `core2.kiosk.edit`, `core2.kiosk.new_link`, `core2.kiosk.on` / `off`, `core2.kiosk_enabled.on` / `off` and `core2.kiosk_ai_enabled.on` / `off`. Accepting and rejecting use the QR order entries (`core2.qr_order.accept`, `core2.qr_order.reject`).

## Try it with the demo data

1. Import the migration and the demo seed `database/seeds/20261128_core_log2_seed.sql`.
2. As **demo.admin**, open Restaurant → QR orders → Kiosks, add "Lobby kiosk" for the Main restaurant with room requests, and press **Open kiosk**.
3. Order two adobo meals and an iced coffee for take-out, type a name, send. Scan the QR code with a phone.
4. As **demo.server**, accept the order in QR orders → Incoming and close the bill in the POS. Mark the dishes Ready in the kitchen display and watch the phone's status page change.
5. On the kiosk, book a Deluxe Room for tonight. As **demo.frontdesk**, confirm it in Reservations → Online requests.
6. With `GROQ_API_CHATBOT` set, tap **Ask our AI helper** and say "Gusto ko ng dalawang adobo, dine in" or "A room tomorrow for 3".
