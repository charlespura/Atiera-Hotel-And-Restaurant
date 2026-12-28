# Lost & Found (CORE1 Hotel)

Items left behind by guests and visitors, from the moment an employee finds one until it is back with its owner or
disposed of. It lives in CORE1 because Housekeeping keeps the items and the Front Desk talks to the guests, but every
employee can report a found item.

| Layer | File |
|---|---|
| Page | `/core1/hotel/lost-found.php` → [LostFoundController.php](../app/Http/Controllers/Core1/Hotel/LostFoundController.php) |
| Rules | [LostFoundService.php](../app/Core1/Hotel/LostFoundService.php) |
| View | [lost-found.php](../resources/views/core1/hotel/lost-found.php) |
| Guest page | [public/booking/lost-found.php](../public/booking/lost-found.php) ("Lost something?" in the website footer) |
| Daily job | `php artisan lostfound:expire` |
| Tables | `lost_items`, `lost_inquiries`, `lost_item_events` ([migration](../database/migrations/20270106_lost_and_found.sql)) |
| Test | `tests/Feature/Core1/Hotel/LostFoundTest.php`, `tests/Feature/Booking/LostFoundGuestTest.php` |

## Who does what

| Permission | Given to | What it allows |
|---|---|---|
| `lostfound.report` | Every employee (own) | Log an item they found; follow it under **My reports**; they are told when it is returned |
| `lostfound.manage` | Housekeeping Supervisor, Front Desk Officer | Receive and store items, guest inquiries, match, release, propose an early disposal |
| `lostfound.dispose` | Housekeeping Supervisor, Admin | Decide disposals (also in **My approvals**); never the person who proposed it |

## The flow

```
Found ──► Reported ──► In storage ──► Matched ──► Claimed (pickup) / Shipped (courier COD)
                            │
                            └─ hold date passed ─► For disposal ─► Disposed
                                                        └─ keep 30 more days ─► In storage
```

1. **Report.** Any employee logs the item: kind (category), description, where (guest room, restaurant or bar,
   somewhere else), when, optional photo. They get a tag number (`LF-2026-0001`), write it on a tag and bring the
   item to the desk. Room attendants have a **Found item** button on their housekeeping tasks. The desk is notified
   (valuables and cash also by email/Discord).
2. **Receive.** The desk takes the item into storage and records where it is kept. The category decides the rules
   (*Settings → Dropdown types → Lost & Found item categories*):
   - *valuable* (electronics, jewelry, wallets, IDs): in the safe in a sealed bag; seal number and the second person
     who checked it are required;
   - *cash*: counted and turned over to the FIN cashier; amount and FIN receipt number are required; FIN is told;
   - *perishable* (food and drinks): kept 1 day;
   - *standard*: shelf or bin.
   The hold date is the day found + 180 days (`lostfound_hold_days`; perishables `lostfound_perishable_days`).
3. **Inquiry.** A guest who lost something asks at the front desk, by phone or email (the desk records it), or on the
   website (they get a reference number `LQ-2026-0001` by email and can check its status with the reference and their
   email). For an item found in a room, the page lists the guests who stayed in that room around that day; **Start
   inquiry** makes an inquiry from the hotel record.
4. **Match.** The item page lists open inquiries that may be about it, and the inquiry page lists items that may be
   theirs (same category, same room, near the same day). **Match** sends the guest a 6-character claim code by email.
   When the guest has no email the code is shown once to the desk to tell by phone. A wrong match can be undone. Every email to the guest goes out from the queue; if
   one cannot be sent, everyone who manages Lost & Found gets a notification (never with the claim code in it).
5. **Release.**
   - *Pickup*: the claim code, the name of the person, the type of ID shown (never the ID number). Someone other than
     the owner needs a signed authorization letter (uploaded).
   - *Courier*: address, courier and tracking number; the guest pays the courier on delivery (COD), so nothing goes
     through FIN. Not for cash or perishables.
   The inquiry is resolved and the finder is told.
6. **Disposal.** Each morning the daily job proposes every item past its hold date. The desk can propose earlier with
   a reason (spoiled, unsafe). An approver other than the proposer picks the method with a witness: donate, destroy,
   give to the finder (only when an employee found it), or for cash, turn over to FIN. Or keeps it 30 more days.
   Check the rules on found property (Civil Code Art. 719) before giving items to finders.

Every step is in the item's **chain of custody** (who, when, what) and in the audit trail. Inquiries nobody can match
are closed as **Not found** and the guest is told.

## Where it shows up

- Sidebar: *CORE1 · Hotel → Lost & Found*; search: "lost and found", "naiwan", "nawala".
- Dashboard: Lost & Found card, *Found items to receive* and *Guests looking for an item* to-dos.
- My approvals: *Lost & Found disposals*.
- Notifications open the item or inquiry.
- Export (PDF/Excel): *Lost & Found items and guest inquiries* (one-time password by default).
- *Settings → Monitoring & maintenance → Scheduled jobs*: *Lost & Found hold dates*.
- ATIERAbot knowledge: *Lost and found* in the hotel guide.

## The screens

`pages/core1/hotel/lost-found.tsx` only chooses the view; the views are in `components/lost-found/`: the list with a filter
for each status, one item, the guest inquiries, the history and the forms. An item shows where it stands (reported, in
storage, matched, returned) and what to do next. Reporting an item takes three steps, and a release or an inquiry two.
