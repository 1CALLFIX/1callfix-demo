# Partner's QR in the approval message + daily post fixes (2026-12-30)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `125424fc` |
| Composer | no |
| Front-end build (steps 6–7) | no (every style used is already in the live build) |
| Version | `2026.12.30.2` |

## What's in it
- **QR with the approval message** (`App\Services\Partners\IdentityQr`): shops, restaurants, hotels, halls and organisers get the
  link to their certificate's QR; service partners and riders get their ID card's QR once their face photo is approved, and are asked
  for the photo until then. WhatsApp shows the QR picture; the page (`/verify/{token}?mine=1`) has "Save my QR picture". Customers who
  scan see the same live check as before. Pictures: public disk, `partners/qr/`.
- **Daily posts:** no "un-install" services; no "cleaning" until a cleaner is approved; no "everything" banner while modules are
  empty; shop banners only from 7 selling shops; "Open your shop" has its own picture.

## Step 5 — migrations that must be pending
- none

## Step 10 — scheduled commands that must be listed
- none new

## After deploy
Daily posts stay off until the owner's yes; the first day's three posts are the ones the owner saw.

## Test logins and walk-through
No new app or role. `test.provider` / `test.rider`: open the partner in admin → "Send approval + QR ID" → the page shows the QR.
