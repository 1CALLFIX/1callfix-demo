# Minimum bill per booking + distance charge (2026-12-30)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (also carries 2026.12.29.3, see `2026-12-29-approved-message-daily-posts.md`) |
| Live before | `4d498736` |
| Full test suite | 5688 passed of 5688 |
| Composer | no |
| Front-end build (steps 6–7) | no (every style used is already in the live build) |
| Version | `2026.12.30.1` |

## What's in it (`App\Services\VisitCharges`), **off until the amounts are set**
- **Minimum bill:** a booking whose services add up to less than the minimum is topped up to it. A whole cart counts as one
  booking, so two small jobs together usually need no top-up. It looks at the price before offers.
- **Distance:** up to 5 km free, one amount for 5–10 km, one above 10 km; straight line from the address to the nearest
  approved partner of that trade (last known location, test logins ignored). None known = no charge. The customer never pays
  more than the distance charge shown on their screen.
- Both are shown in the cart, checkout, booking summary, order page and invoice, sit inside `price_quoted` (commission,
  refunds and the stop-work cap follow it), and are never discounted by a coupon.
- Not added to: free services, bookings fully covered by a membership, prices our team agreed by phone.
- Not the visit / inspection charge: that rule is unchanged.

Known limits: jobs are offered only inside the zone's radius (10 km in Nellore), so "more than 10 km" does nothing until that
is raised. In a cart the amounts sit on one of its services, so cancelling that service refunds them too. The customer API
returns both amounts with the booking but has no quote before it (our apps use the web screens, which show it).

## Step 5 — migrations that must be pending (exactly this)
- `2026_12_30_100000_add_visit_charges_to_bookings`

## Step 10 — scheduled commands that must be listed
- none new

## After deploy
Super Admin: Services → 🛵 Small jobs and far places → smallest bill 199, 5–10 km ₹50, above 10 km ₹100.

## Test logins and walk-through
No new app or role. As a test customer: put one ₹149 job in the cart (₹199 shown), add a second (top-up gone), pick an address
6–9 km from the partners (distance row shown), book, open the order.
