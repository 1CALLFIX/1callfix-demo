# Free property posts, ankanams & furnishing, one Sort on every list, Verified badges (2026-12-30)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `9b1a68d3` |
| Composer | no |
| Front-end build (steps 6–7) | no (every style used is already in the live build) |
| Version | `2026.12.30.3` |

## What's in it
- **Property form:** size in **ankanams**; Fully / Semi / Unfurnished for houses and flats; optional extras to tap (almirahs, furniture,
  modular kitchen, lift, borewell; land: fencing, compound wall ...). Ankanams are never converted: 1 ankanam is 72 sq ft in Nellore
  but 36 in some other places.
- **Free posting** (`propsale.free_posting`, off by default): no papers and no fee. The team looks at the post, taps "Looks fine", and it
  goes up marked "Papers not checked yet", with its own safety words. An agent's post still needs the owner's yes.
- **✔ Verified on a property** only after the team checks the papers; the free post stays up meanwhile. The badge has its own fee (the
  same check fee settings). New team tab "Want the badge"; "Ask for a clearer paper" keeps the post up. No paper = cannot be verified.
  Verified ones show first. After a year without a new check the badge goes and the free post stays.
- **One Sort** on property, homes, vehicles, rent items, second-hand, halls, events, hotels, food, shop, a shop's page and Fresh
  (date, price low / high, and rating, quickest kitchen or seats where they fit). Services already had it.
- **✔ Verified on shops, restaurants, hotels, halls and professionals:** automatic, only while their KYC and business are approved and on.
- **Daily posts:** the evening is one more service (never the afternoon's) until 7 shops are selling; then shops.

## Step 5 — migrations that must be pending
- `2026_12_30_120000_add_free_posting_and_furnishing_to_property_sales` (four empty columns, no enum)

## Step 10 — scheduled commands that must be listed
- none new

## After deploy (settings, owner's yes needed)
- `propsale.free_posting` = 1
- `propsale.owner_check_fee`, `propsale.agent_check_fee`: 0 while the badge is free too; the owner sets the fee later.
- `marketing.daily.on` = 1 from 2 January.

## Test logins and walk-through
No new app or role. `test.customer`: Account → Sell land or a house → kind, 6 ankanams, semi-furnished, almirahs → "Post it free".
Admin → Property for sale → open → "Looks fine, show to buyers". The page says "Papers not checked yet". Edit → "Want the ✔ Verified
badge?" → add a paper → admin tab "Want the badge" → Verify → the page shows ✔ Verified.
