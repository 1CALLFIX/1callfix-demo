# Release 2026-12-12 — Property for sale (land, plots, houses, flats)

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `efbcbd81` |
| Full test suite | passed 5,544 of 5,544 (2026-12-12, --parallel --processes=2); known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | yes (new colours) |
| Version | `VERSION` 2026.12.12.1 |

## What's in it
Owner 2026-12-12 (a doctor colleague's idea): a place to sell land and houses where the buyer knows who really owns the
property, and the owner knows the price the agent shows.
- `/{city}/property-for-sale`: farm land, house plots, houses, flats, commercial land. Every post has its owner's papers
  checked by the franchise or HQ first (one check is enough). Badges: "Owner ✓" or "Agent · owner confirmed ✓",
  "Papers checked ✓ date", "EC checked". A safety box on every page says this is not a legal title guarantee.
- An agent must give the real owner's name and mobile. The owner gets a link, signs in with that mobile and says yes to the
  price. Every later price change needs the owner's OK. Account → "Agents selling for you" → "Stop this agent" hides it at once.
- Papers check fee, paid online or from the wallet, no coupons: owner ₹199 (normally ₹299), agent ₹499.
  Good for a year. Free to send again after "needs changes". Not returned. The fee goes to the franchise share like listing fees.
- Buyers see a number only after sign-in with a verified mobile, up to a daily limit; an agent's post never gives the
  owner's number. Survey numbers, papers and the exact place are never public. 3 reports hide a post until the team looks.
- 1CallFix never holds sale money and takes no commission.
- A suspended or closed account's posts are hidden at once; 30 days after closing, its papers and private details are erased.
- Admin → Property for sale: the check queue (oldest first), reports, settings.
- **Off everywhere until switched on.** Nothing changes for customers on deploy day.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_12_100000_create_property_sales_tables`
- `2026_12_12_100100_property_sales_permission`

Rollback count for `migrate:rollback --step=`: `2`

## Step 9 — worker restart (owner, root)
- As always after a code change, so the worker runs the new code. (Messages to owners and posters are sent at once, not through the worker.)

## Step 10 — scheduled commands that must be listed
- none new (the daily `homes:tidy` now also takes down posts whose papers check is over a year old)

## Test logins (`php artisan test-accounts create --password=...`)
- `test.propertyseller@1callfix.test`: an owner with one verified farm land post.
- `test.propertyagent@1callfix.test`: an agent with one verified flat; its owner is the test seller.
- The command never switches the module on. `test-accounts disable` hides both posts.

## Walk-through (switch Property for sale on for one zone first)
To try it without paying, set both check fees to 0 in Settings for that zone, and put them back afterwards.
1. Agent signs in → Account → Sell land or a house → Sell a property → "I am an agent" → a flat, 3 photos, price, one paper,
   owner = Test Property Seller 6000000122 → pay / send → sends the owner link.
2. Test seller opens the link → sees the price → "Yes, I allow this agent".
3. Franchise operator → Admin → Property for sale → opens the paper → ticks name and record → Verify.
4. Customer opens `/nellore/property-for-sale` → sees both badges and the safety box → "Show agent's number".
   (Real visitors do not see test posts while "hide test shops" is on; signed-in test accounts do.)
5. Agent changes the price → buyers still see the old one → the agent sends the link again → seller taps "OK, new price" → it shows.
   (An owner without the app: the team calls them and taps "The owner agreed on a call" on the post in Admin.)
6. Seller → Agents selling for you → "Stop this agent" → the page is gone at once.

## Admin settings to do after deploy (owner)
- Before switching on: ask a local property lawyer to read the safety words (Site words → Property for sale page).
- The permission `property_sales.check` is given automatically to Super Admin and to every role that already approves Rent anything posts (franchise owner included). Change it on Admin → Roles if needed.
- Admin → Property for sale → Settings: switch on for the Nellore zones when the team is ready to check papers.
