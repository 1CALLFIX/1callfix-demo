# 2026-12-30: approval message for every rental owner, QR for vehicles (VERSION 2026.12.30.6)

Owner 2026-12-30: "everyone should get message right, also function halls, rental vehicles also must have the qr code".

| | |
|---|---|
| Live before | `40df1d44` |
| Migrations | none |
| composer | no |
| Front-end build | no |
| New scheduled commands | none |

## What changed
- Property, vehicle and posted-item owners get the "Congrats ... approved" alert by themselves, and the team gets the "Send on WhatsApp" button, as shops and halls already did. If a listing fee is due, the message says so.
- Vehicles for rent join the existing certificate system (Rental app, Home): QR ID in the approval message, "Scan to rent this vehicle" stickers, certificate, live check. Function halls already had all of it.
- "Verified" is said only when the owner's documents are approved. A hall or vehicle approved without documents gets the QR and stickers with "On 1CallFix", no certificate, and an "Add my documents" button.
- A hidden or ended vehicle's page leads to the city's vehicles instead of "Not found", so a sticker always works.

## Settings after deploy
None.

## Walk-through
- `test.vehicleowner@1callfix.test`: Rental app → Home → certificate card → print. Scan the QR.
- `test.homeowner@1callfix.test`: approve a property in Admin → Property for rent, see the WhatsApp button.
