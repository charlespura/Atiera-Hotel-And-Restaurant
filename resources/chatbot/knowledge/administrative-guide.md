# Administrative department guide (ADM): facilities, records, legal, visitors
Source: /adm/administrative/facilities.php

This guide explains how the Administrative pages work. It describes the system's workflow only and does not set company policy. Current bookings, documents, permits and visitors come from live system data. Each page shows only what the signed-in person's role allows.

## Who uses the Administrative pages

Every employee can book facilities, read documents shared with all staff, and pre-register their own visitors. Managers also see their department's documents and legal items. The Administrative Officer (and administrators) manage facilities, approve bookings, keep the records register, track contracts, permits and cases, and run the visitor front desk.

## Booking a room, hall, equipment or vehicle / mag-book ng kwarto, function hall, van

1. Open Administrative → Facilities (/adm/administrative/facilities.php).
2. Choose the facility, the date, the start and end time, the number of people (optional) and the purpose.
3. Submit. The booking is Pending until the Administrative office approves or rejects it. A rejected booking shows the reviewer's note.
4. The system refuses a time that overlaps an approved booking of the same facility, and the number of people cannot be more than the facility's capacity.
5. You can cancel your own booking while it is Pending or Approved.

The Facilities page shows the schedule of pending and approved bookings for the next 7 days, so you can check whether a room is free before you book. Ask the chatbot "Is the function hall free on Friday?" or "Show facility bookings this week".

Facility types are Room, Hall, Equipment and Vehicle. The Administrative office adds facilities, sets their capacity and location, and can deactivate them.

## Documents and records / mga dokumento, records, archive

1. Open Administrative → Documents and records (/adm/administrative/records.php).
2. Each document has a title, a category (Policy, Contract, Permit, Memo, Form, Report, Employee file, Other), an owning department and an access level.
3. Access levels: "All staff" is visible to every employee, "Department" is visible to that department's manager, and "Restricted" is visible only to the Administrative office and administrators.
4. The Administrative office uploads documents and new versions (with a note on what changed), archives or reactivates them, and disposes of them after the retention period ("Keep for (years)").
5. Disposal deletes the files; the register keeps a record that the document was disposed of. Downloads are recorded in the audit trail.

## Legal: contracts, permits, licenses and cases / kontrata, permit, lisensya, kaso

1. Open Administrative → Legal (/adm/administrative/legal.php).
2. Each item is a Contract, Permit or Case, with the other party or agency, a reference number, the department, a start or filing date and an end, expiry or deadline date.
3. Open items that expire or are due within 30 days are flagged, so permits such as the business permit, sanitary permit and fire safety inspection certificate can be renewed on time.
4. A "next action" and "next action date" record what must happen next. Notes keep the history, and items can be closed or reopened.
5. Managers see their own department's items; the Administrative office manages all of them. Contract values are shown only on the Legal page, never in the chatbot.

## Visitors / bisita, guest, supplier, delivery

1. To expect a guest, supplier or delivery, open Administrative → Visitors (/adm/administrative/visitors.php) and pre-register the visitor's name, company (optional), purpose and expected time. You are recorded as the host.
2. When the visitor arrives, the front desk checks them in and gives a badge. You get a notification that your visitor has arrived. Walk-in visitors can be checked in directly by the front desk.
3. Only the type of ID shown is recorded, never the ID number. The front desk checks visitors out when they leave.
4. Visit statuses are Expected, Inside, Left and Cancelled. You can cancel a visit you registered while it is still Expected.
5. Applicants invited to an on-site interview are pre-registered automatically by the hiring module.

## Asking the chatbot about Administrative data

ATIERAbot can read live Administrative data for you, limited by your role: facilities and the booking schedule, your own bookings, documents you may see, legal items for your department (or all of them for the Administrative office), and visitors you are hosting (or all visitors for the front desk). It never shows contract values, visitor phone numbers or ID details. To book, upload, register or approve, use the page itself.
