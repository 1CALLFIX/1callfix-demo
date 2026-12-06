# Release 2026-12-06 (2) — new products pass automatic checks and show at once; chip taps never lost; Ease report without test shops

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `4bafbe0c` |
| Full test suite | 5,415 passed, 0 failed (--parallel --processes=2) |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | **yes** (new badge / reason text classes on Admin → Products and Seller → Products) |
| Version | `VERSION` file bumped to `2026.12.06.2` |

## What's in it
Owner 2026-12-06, after Meesho's "wait for checks, usually within 72 hours": "Instantly if checks pass".

1. **Automatic checks** (Shop Settings → Sellers → "New products that pass the automatic checks show at once", on).
   A new product that would wait (not from our list, shop not trusted) is checked by the server when it is added:
   the shop is approved; it has a photo; no phone number, link or email in the name / description / brand / model;
   price above ₹0 and up to "Automatic checks: highest price" (₹50,000; 0 = no limit); discount up to 90%; not a
   medicine; no product of the shop refused in the last 30 days. All pass = customers see it at once. Any fail = it
   waits for an admin; the seller sees "Why: …" (for a missing photo: "Add a photo (Edit) and it can show at once"),
   the admin sees "Waits: …". Checked again when the seller edits a waiting product and when an admin approves the
   shop. A product an admin refused or took down is never auto-approved.
2. **Admin → Products**: "Auto-checked" badge with a **Checked ✓** button, and a filter "Auto-checked, not looked at
   yet" / "Waiting for a person". An admin can still hide or take down any product (taking one down pauses the
   automatic checks for that shop for 30 days).
3. **Money guard**: a field associate's "10 products" reward counts an auto-checked product only after an admin tapped
   Checked ✓ (Product::countsForReward). Hand-approved, trusted-shop and our-list products count as before.
4. **Chips** (walk-through 2026-12-06): size and colour taps stay in the browser until Add, so a quick second tap is
   never lost; the "How many of each size / colour" label switches in the browser.
5. **Shop ease report** leaves out test shops (sellers with an @1callfix.test login).

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_06_200000_add_product_auto_check` (adds `products.auto_approved_at`, `products.wait_reason`)

Rollback count for `migrate:rollback --step=`: 1

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- Admin → Shop Settings → Sellers: "New products that pass the automatic checks show at once" = On; "highest price" = 50000.
- test.seller → Products → + Add a product → name, price, stock, **a photo** → Add → "Customers can see it now".
  Admin → Products → filter "Auto-checked, not looked at yet" shows it → Checked ✓.
- test.seller → add one **without** a photo → "Awaiting approval · Why: no photo yet. Add a photo (Edit) and it can
  show at once." → Edit → add a photo → Save → "It passed the checks: customers can see it now."
- Clothing form: tap M, L, Red, Blue quickly → all four stay blue; the stock label says "How many of each size / colour".
- Admin → Shop → Shop ease report: the footnote says test shops are left out; the Test Shop's kurtas are not counted.
- Afterwards hide the walk-through products (Admin → Products → Edit → untick Active).

## Admin settings to do after deploy (owner)
- None required. Only a Super Admin can switch the automatic checks on or off (Shop Settings is Super Admin only;
  the whole platform, or one city / zone). Franchise admins cannot change it.
