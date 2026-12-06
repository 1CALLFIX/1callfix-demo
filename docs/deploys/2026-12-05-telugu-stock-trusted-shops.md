# Release 2026-12-05 (4) — Telugu stock by voice, trusted shops skip approval

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `4139a45f` |
| Full test suite | run before push (step 1) |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | no (PHP only) |
| Version | `VERSION` file bumped to `2026.12.05.4` |

## What's in it
Owner 2026-12-05, from the ease-of-use comparison with Amazon, Flipkart and Meesho.

1. **Stock said in Telugu or Hindi** — the free voice reader (`PlainVoiceReader`, no AI key) now reads stock words:
   "5 పీసులు", "ఐదు ముక్కలు", "స్టాక్ 8", "4 పీస్", "12 पीस", "10 नग". Before, a Telugu seller had to type the stock by
   hand on every product, and on every row of a spoken "Add many" list.
2. **Trusted shops skip approval** (owner chose "Trusted shops skip"). With Shop Settings → "New seller products wait
   for admin approval" on:
   - a product picked from the 1CallFix master list, name unchanged, shows at once (checked on the server);
   - once an admin has approved **10** of a shop's products by hand (new setting "Trusted shop: new products show at
     once after this many were approved", 0 = off) and refused or took down none, the shop's new products show at once;
   - everything else waits as before. Blocked words still apply. A new name or photo on a LIVE product still waits.
   Admin → Products now records who approved a product and when; archiving a waiting product, or un-ticking
   "Approved", counts as refused. Products approved before this release have no approver recorded, so every shop
   starts at 0 hand approvals.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_05_100000_add_approval_record_to_products` (adds `products.approved_by`, `approved_at`, `refused_at`)

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and browser checks after deploy
- test.seller, partner app → Products → + Add a product → tap తెలుగు and the 🎤, say
  "టేకు సోఫా సెట్ 24999 రూపాయలు 5 పీసులు" → name, price **and stock 5** fill in.
- test.seller → Products → Add many → From our list → tick one item, give price and stock, Add → the message says
  "1 products added." (no "once approved") and the item is in the shop at once.
- Admin → Products → edit a waiting product, tick Approved, Save → no error.
- Admin → Shop Settings → Sellers shows "Trusted shop: new products show at once after this many were approved" = 10.

## Admin settings to do after deploy (owner)
- Optional: change the trusted-shop number (default 10) in Admin → Shop Settings → Sellers. 0 switches it off.
