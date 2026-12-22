# Guest website (/booking/)

ATIERA's public website, for guests rather than staff. It shows the rooms with photos and the price for the whole stay, the restaurants and menu, events and contact details. Guests can send a **room request** or a **table request**. Nothing is paid online: the front desk or the restaurant confirms each request.

- Local address: `http://localhost/AtieraHotelAndRestaurant/booking/`
- No staff login. It has its own session, no sidebar and no RBAC.
- Files:
  - Pages: [booking/index.php](../public/booking/index.php) (landing page, room request, confirmation and guest lookup), [booking/account.php](../public/booking/account.php) (optional customer account and booking dashboard), and [booking/feedback.php](../public/booking/feedback.php) (rating after check-out).
  - Helpers: [app/Core1/Hotel/site.php](../app/Core1/Hotel/site.php) (photos and hotel details) and [app/Core1/Hotel/booking.php](../app/Core1/Hotel/booking.php) (layout and rate limit).
  - Look and behaviour: [site.css](../public/assets/css/site.css) and the React pages in `resources/js/pages/booking/` with `layouts/guest-layout.tsx`.

## 1. The look: "Hearth"

The design grows out of the ATIERA gold flame. It does not copy other hotel sites: there is no full-width video, no centred logo on a coloured bar and no booking bar pinned to the bottom.

- **Colours.** Charcoal and gold in dark mode; warm ivory linen in light mode. The page follows the guest's light or dark setting, and the button in the header switches it.
- **Booking as a sentence.** "I'm arriving on __ and leaving on __, with __ guests." It sits in a card next to a photo collage.
- **Arch frames** (like a fireplace opening) are used for places: the hero photo, the restaurants and the events hall. Rooms get wide photo cards with a gold, slightly tilted **price stamp**.
- **The menu** has dotted leaders, like a printed menu card. Events are shown as an arch photo with a round inset.
- **Fonts:** Fraunces for headings and Manrope for text. Both are self-hosted, so opening the page sends nothing to Google or other sites.
- It works at phone width (the sections stack and the menu folds into a button), with keyboard focus outlines and reduced motion when the device asks for it.

## 2. What guests can do

| Section | What it shows | Data from |
| --- | --- | --- |
| Hero | Headline, introduction, the stay sentence, three photos, check-in and check-out times, highlights | CORE1 → Website |
| Stay | Every active room type: photos (thumbnails switch the main photo), amenities and the price per night. With dates: available rooms first, the total for the stay, "Only 2 left", and fully booked or too-small rooms greyed out | CORE1 Rooms and rates |
| Dine | Each outlet shown online, with photo, hours and description; up to 8 available menu items with prices; the table request form | CORE2 Menu → Outlets and Menu |
| Events | Events text, photos, the halls and how many guests they hold, email and call buttons | CORE1 → Website, ADM Facilities (halls) |
| Find us | Address (with an "Open in Maps" link), phone, email, stay times and deposit | CORE1 → Website, hotel settings |

### Room request

1. The guest picks a room, sees the summary (arrive, leave, total, VAT included) and enters their name, email, mobile and requests.
2. The reservation is saved as **Request** (source Online). Staff with `reservation.manage` are notified.
3. The front desk confirms it in *CORE1 → Reservations → Online requests* and asks for the deposit.

### Table request

1. The guest picks the restaurant, date, time and party size, and enters their name, email and mobile.
2. Only these requests are accepted:
   - the outlet must have *Online table requests* switched on;
   - the time must be one of the outlet's half-hour times, from opening until one hour before closing;
   - the table must be at least one hour from now and at most 60 days ahead;
   - the party must be no bigger than the website setting (12 by default).
3. The request is saved in `rest_table_bookings` with status **Requested** and source **Online**. Staff with `table.manage` are notified.
4. In *CORE2 → Tables → Online requests* (the page opens on that tab while any are waiting), staff can:
   - **confirm**, optionally on a table, after a seat-count and clash check, which makes it Booked;
   - **decline** with a note for the guest, which makes it Cancelled.

   The guest is emailed either way (not in local mode).

### My booking

Guests can sign in to an optional account to see all room and table requests made with its verified email. Upcoming bookings appear first, followed by past bookings. The dashboard shows staff-updated status and any restaurant decline note. Signing up does not require a booking, and bookings still work without an account.

An account can also be created after a guest booking: verifying the same email address lets the dashboard show earlier requests made with that address. Guests who do not want an account can still enter a reference and email on **My booking**:

- `RES-…` for a room, which shows its status (waiting, confirmed, in house, completed);
- `TBL-…` for a table, which shows waiting, confirmed, or not available with the restaurant's note.

Accounts use a separate guest session, verified email, password hashes and one-hour password reset links. A reset link also verifies an account that was never verified, because it proves the guest owns the email (the same rule as the careers portal). This stops someone who signed up with another person's email from keeping access once the real owner takes it over. They sign out after 30 minutes idle. A customer session associates bookings by the verified email stored with the booking. In local development, verification and reset links appear on the page because no email is sent; production sends them by email.

### Loyalty points

The signed-in account page also has **ATIERA Loyalty**. A guest can join for free (birthday optional), then sees their points and what they are worth, the last day to use them, their level and what is left to reach the next one, and the last 50 entries. The membership is the one with the account's verified email, so a guest enrolled at the front desk sees the same points here. A guest sets their birthday once; the front desk changes it after that. Points are used with staff, not on the website. See [loyalty.md](loyalty.md).

### Protection on every form

- Form token.
- A hidden bot field.
- A rate limit per session: 3 requests per 15 minutes, 10 lookups per 10 minutes.
- Validation on the server for everything.
- Mobile numbers: a Philippine mobile as `09171234567` or `+639171234567` (both saved as `+639171234567`), or `+` and the country code for a number abroad (8 to 15 digits). The browser keeps only digits and a leading `+` while typing or pasting, and the server (`booking_mobile_normalize()`) rejects anything else.
- The guest's consent under the Data Privacy Act of 2012.
- Account creation, sign-in, password-reset requests and guest lookup are rate-limited and use form tokens. Password reset and verification links are single-use and expire.

## 3. What staff manage

| Where | Permission | What |
| --- | --- | --- |
| CORE1 → **Website** ([core1/hotel/website.php](../public/core1/hotel/website.php)) | `room.manage` | Headline (the part after the comma shows in gold italics), introduction, highlights, events text, address, phone, email, largest party for an online table request, landing-page and events photos. Also shows how many room and table requests are waiting. |
| CORE1 → Rooms and rates → Room types → Edit | `room.manage` | The room type's photos (the first one is the main photo) |
| CORE2 → Menu → Outlets → Edit | `menu.manage` | Description, opening and closing time, shown on the website, online table requests, photos |
| CORE2 → Tables → Online requests | `table.manage` | Confirm or decline table requests |

The hotel details start as **samples**: "123 Sample Avenue", "+63 900 000 0000" and `stay@atiera.example`. The Website page warns about this until someone saves real details.

## 4. Photos

- **Upload:** JPG or PNG, at least 800 × 500 pixels, up to 8 MB, and up to 8 photos for each room type, outlet or section.
- **Processing:** every upload is rotated the right way and scaled to at most 1800 px wide. It is then **re-encoded as JPEG, which removes camera data such as GPS location**.
- **Storage:** photos are kept in private storage (`storage/private/hr/site/`) and served by [booking/photo.php](../public/booking/photo.php). That script only serves files registered in `site_photos`.
- **Refused uploads** leave nothing behind.
- **Fallback:** a room type without photos shows sample photos chosen by its name (suite, deluxe or standard), and the staff list marks it "sample photo on the website".

### Sample photos and licences

The sample photos in `public/assets/site/photos/` come from Unsplash under the **Unsplash License**, which allows free commercial use without attribution (<https://unsplash.com/license>). The sources are listed so they can be traced, and they should be replaced with ATIERA's own photos.

| File | Source |
| --- | --- |
| hero-room.jpg | https://images.unsplash.com/photo-1611892440504-42a792e24d32 |
| hero-dining.jpg | https://images.unsplash.com/photo-1414235077428-338989a2e8c0 |
| events-ballroom.jpg | https://images.unsplash.com/photo-1519167758481-83f550bb49b3 |
| events-wedding.jpg | https://images.unsplash.com/photo-1464366400600-7168b8af9bc3 |
| dine-main-restaurant.jpg | https://images.unsplash.com/photo-1555396273-367ea4eb4db5 |
| dine-lobby-bar.jpg | https://images.unsplash.com/photo-1517248135467-4c7edcad34c4 |
| room-standard-1.jpg / room-standard-2.jpg | https://images.unsplash.com/photo-1631049307264-da0ec9d70304, https://images.unsplash.com/photo-1566665797739-1674de7a421a |
| room-deluxe-1.jpg / room-deluxe-2.jpg | https://images.unsplash.com/photo-1618773928121-c32242e63f39, https://images.unsplash.com/photo-1582719478250-c89cae4dc85b |
| room-suite-1.jpg / room-suite-2.jpg | https://images.unsplash.com/photo-1590490360182-c33d57733427, https://images.unsplash.com/photo-1578683010236-d716f9a3f461 |
| dish-adobo.jpg | https://unsplash.com/photos/LCaBh7QSGr8 (adobong pork on rice, sample for the chicken adobo) |
| dish-garlic-rice.jpg | https://unsplash.com/photos/vCNLO20cuwY |
| dish-grilled-chicken.jpg | https://unsplash.com/photos/T_nI-UhMm5g |
| dish-halo-halo.jpg | https://unsplash.com/photos/nIdgiEZTqSQ (shaved ice, look-alike: no free halo-halo photo was found) |
| dish-brewed-coffee.jpg | https://unsplash.com/photos/EVvL-QUu9wE |
| dish-iced-coffee.jpg | https://unsplash.com/photos/3cOehyE_WyY |
| dish-mango-shake.jpg | https://unsplash.com/photos/KlVIYmGVRQ8 |

The dish photos are linked to the demo menu items by [20261225_menu_item_photos.sql](../database/migrations/20261225_menu_item_photos.sql) and the demo seed. They are centre-cropped to 1200 × 900.

Fonts in `public/assets/site/fonts/`: Fraunces (Undercase Type) and Manrope (Mikhail Sharanda), both under the SIL Open Font License 1.1.

## 5. Database

Migration [20261129_booking_site.sql](../database/migrations/20261129_booking_site.sql) (safe to run again):

- **`site_photos`:** photos for room types, outlets and the landing page. `file` is either `asset:<name>` for a shipped sample or `site/YYYY/<random>.jpg` for an upload.
- **`rest_table_bookings`:** new status `Requested`, plus the guest's email, the source (Staff or Online) and the note shown to the guest when declined. Online requests have no `created_by` until staff handle them.
- **`rest_outlets`:** new fields `description`, `opens_at`, `closes_at`, `show_online` and `takes_bookings`. The three standard outlets get sample values: the Main restaurant and Lobby bar take table requests, and Room service is shown but not bookable.
- **`erp_settings`:** new keys `site_tagline`, `site_intro`, `site_highlights`, `site_events_text`, `site_address`, `site_phone`, `site_email`, `site_info_is_sample` and `site_table_max_party`.

Migration [20261130_booking_customer_accounts.sql](../database/migrations/20261130_booking_customer_accounts.sql) adds `booking_customers`, the separate account table for public guests. Import it after `20261129_booking_site.sql` to enable optional customer accounts and the combined booking dashboard.

## 6. Try it with the demo accounts

The demo seed (`database/seeds/20261128_core_log2_seed.sql`) adds two photos to each demo room type and one online table request, TBL-DEMO-0002.

1. Open `/booking/` without signing in. Choose dates three days from today for 2 guests, then change to 9 guests: every room shows "Sleeps up to …".
2. Request the Executive Suite. As **demo.frontdesk**, confirm it in *Reservations → Online requests*.
3. Request a table at the Main restaurant. As **demo.server**, *Tables* opens on *Online requests*: confirm one on a table and decline the other with a note. Then check both with *My booking*.
4. As **demo.admin**, open *Hotel → Website*, replace the sample details, and upload a photo in *Rooms and rates → Room types → Edit*.
5. As **demo.restaurant**, open *Menu → Outlets*, switch off online table requests for the Lobby bar and see it disappear from the request form.
6. Create a guest account, follow its email verification link, and sign in. Room and table requests made with that verified email should appear together under *My booking*. Also try the reference lookup without signing in.
