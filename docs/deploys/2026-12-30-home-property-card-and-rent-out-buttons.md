# Property for sale card on the homepage, "Rent out yours" buttons for owners (2026-12-30)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `9aeced43` |
| Composer | no |
| Front-end build (steps 6–7) | no (every style used is already in the live build) |
| Version | `2026.12.30.4` |

## What's in it
- **Homepage:** a "Property for sale" card with the other business cards, right after "Property for rent". It shows up to four posts
  (✓ Verified first) with photo, price and kind; fewer than four adds "Sell yours". Nothing posted yet: Sell a plot / a house /
  a flat / a farm, each opening the form with that kind already chosen.
- Shows only where Property for sale is on, by the same location rule as every other business.
- Admin → Growth → Homepage sections: on/off, order and the line under the heading, like the other cards. Words: Website text & language.
- **Top bar on phones:** long names ("Property for sale", "Second-hand") use two lines instead of being cut off.
- **Rentals, for owners:** "Rent out your property / vehicle", "List your function hall" on those pages (top, and inside the empty box), and
  one box with every kind on the Rentals page. Until now nothing on them led to the add forms. An owner who already has a rental goes
  straight to the add form; anyone else to the partner sign-up with the right card chosen (approval as before).
- **"Vehicle owner" on /partners** was hidden: it asked whether Vehicles was on for the whole country, but it is on for Nellore only. Now it
  shows when Vehicles is on in at least one place.

## Step 5 — migrations that must be pending
- none

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
No new app or role. Homepage → "Property for sale" card → "Sell a house" → sign in as `test.customer` → the form opens with
"Independent house" chosen.
Rentals → Vehicles for rent → "Rent out your vehicle" → the form opens with Vehicle owner chosen → code, details, documents →
add the vehicle → Admin → Vehicles for rent → approve.
