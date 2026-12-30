# 2026-12-30: add a property, function hall or vehicle without documents (VERSION 2026.12.30.5)

Owner 2026-12-30: "in starting only we ask for documents then nobody will add function halls & vehicles ... we can restrict later once completely live".

| | |
|---|---|
| Live before | `4d99ab9a` |
| Migrations | none |
| composer | no |
| Front-end build | no |
| New scheduled commands | none |

## What changed
- "Rent out your property / vehicle", "List your function hall": sign in, tap the area (a hall also gives its name), and the add form opens. No documents, no joining form. A verified mobile number is still needed.
- Your team still checks every rental before customers see it, and now gets an Inbox alert "Rental to check".
- Owners who only rent out are not shown "upload documents" and get no document reminders. Asked as before: anyone who also has a shop, hotel, events or services, and a hall owner once a booking is confirmed.
- New switch, Rental Settings → Rental kinds → **Ask owners for documents** (off). On: documents first, then send for checking. Can be set per area.
- Unchanged: the withdrawal rule for partners without approved documents.

## Settings after deploy
None. The new switch is off by default.

## Walk-through
- A signed-in customer: `/<city>/property` → Rent out your property → tap the area → add form → send. Then Admin → Inbox → approve.
- Existing test logins for halls, property and vehicles (`test-accounts`) go straight to the add form.
