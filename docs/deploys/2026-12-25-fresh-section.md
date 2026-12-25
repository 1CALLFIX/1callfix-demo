# Release 2026-12-25 — Fresh section (vegetables, fruits, meat, fish, eggs)

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | check with `git log -1` on the server (expected `df827f16`) |
| Full test suite | 5585 passed / 0 failed of 5585 (2026-12-25) |
| Composer | no change in this release |
| Front-end build (steps 6–7) | yes |
| Version | `2026.12.25.1` |

## What's in it
- Everything is off after the deploy. Customers see no change until Super Admin turns it on.
- Admin → Shop → **Fresh Settings** (Super Admin only): one main switch for the whole section (everyone, one franchise or one
  zone), "Fresh shops can join", a switch per tab, the Home card, "wait for a fruit or vegetable shop", FSSAI needed, minutes to
  report a problem.
- `/{city}/fresh`: a tab per kind, the shops, and cards where the customer taps a weight (or pieces) and Add.
- Home: a Fresh button after Shop and one green card. Order, name, picture and on/off also in Admin → Homepage sections.
- Two new kinds of shop: "Meat, chicken & fish" and "Fruits & vegetables", with a short form: name, what it is, weights, one price
  for 1 kg. Every pack's price is worked out from it, again whenever it changes. "Fresh today" button; halal tick; FSSAI number.
- Meat and fish stay out of the general product lists. Only a meat shop can add them.
- A problem with a fresh order: told within minutes, with a photo, nothing sent back, refund through the usual approval.
- Seller's product list on a phone: names are readable again (all shops).

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_25_100000_fresh_section`

Rollback count for `migrate:rollback --step=`: `1`

## Step 10 — scheduled commands that must be listed
- none new

## Test login and walk-through
- `test.freshseller@1callfix.test` at `/seller/login` (made by `php artisan test-accounts create`; the owner passes the password).
  It has "Test Fresh Shop" with 7 items. It never turns Fresh on.
- Turn Fresh on for one test zone → open `/nellore/fresh` as a customer → pick 500 g → Add → order → as the seller accept it →
  after delivery tap "Report a problem" → turn the main switch off → the page, button and card are gone.

## Admin settings to do after deploy (owner)
1. Shop Settings → "Blocked words in product names": take out mutton, chicken, meat, fish or egg if any are there.
2. Fresh Settings → "Fresh shops can join" On. Siraj signs up as a shop, picks "Meat, chicken & fish", adds the FSSAI number, items
   and own photos. Approve the shop.
3. When at least one fruit or vegetable shop is ready too, main switch On.
