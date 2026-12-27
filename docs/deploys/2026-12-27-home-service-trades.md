# Home services in nine trades, and "Change services" for staff (2026-12-27)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `a3c13666` (check on the server) |
| Full test suite | 5633 passed of 5633; known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | no |
| Version | `2026.12.27.1` |

## What's in it
- "Home Repairs" becomes nine categories: Electrical, Plumbing, Carpentry, Interior Design, Painting, Home Cleaning,
  Pest Control, Packers & Movers, Installation & Gardening, each with its own subcategories. Job offers match a partner
  by category, so a plumber is no longer offered carpentry work.
- The old row stays as Electrical; `/nellore/services/home-repairs` redirects there. The eight old subcategories are
  moved and renamed, none deleted.
- Partners on Home Repairs get the five trades that came out of it, not the four new ones.
- Common jobs are added switched OFF, with no price. One cannot be switched on until its price is entered.
- Admin → Users & Partners → **Change services**: every home-service partner with their trades as chips, tap and Save.
  Super Admin sees everyone; franchise and zone staff who may review partners see their own area. Changes are logged,
  here and on the partner's own page.
- The homepage shows up to 24 categories by default (was 16): there are 18 now, and two would have dropped off.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_27_100000_home_service_trades`

Data only: `migrate:rollback` does not undo it. To undo, restore the backup from step 2.

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
No new app or role. With the existing service partner from `php artisan test-accounts`:
1. As Super Admin, Admin → Users & Partners → Change services: tick only Plumbing for the test partner, Save.
2. Admin → Services: open "Tap Repair", enter a price, switch it on.
3. As a customer in the test area, book Tap Repair: the test partner gets the offer. Tick Carpentry only: they do not.

## Browser checks after deploy
- `/nellore/services` lists the nine trades with pictures; `/nellore/services/home-repairs` opens Electrical.
- `/partners` sign-up as a service partner offers the nine trades.

## Admin settings to do after deploy (owner)
- Change services: untick the trades each of the six Home Repairs partners does not do.
- Services: enter prices and switch on the jobs you want to sell. Until then the new pages say "No services in this category yet".
