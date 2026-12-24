# Release 2026-12-24 — richer product pages, and full product editing for Super Admin and franchise

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | check with `git log -1` on the server (expected `5cc8b40f`) |
| Full test suite | 5572 passed / 0 failed of 5572 (2026-12-24); shop and customer website tests re-run after the last small edits |
| Composer | no change in this release |
| Front-end build (steps 6–7) | yes |
| Version | `2026.12.24.1` |

## What's in it
- Customer product page: swipe photos with a counter, % off badge, size cards with their own price, price per 100 g / 100 ml,
  veg mark, delivery and returns card with the shop's rating, good points, details table, questions and answers,
  buyers' ratings, similar products from the same city.
- Admin → Products → "Edit & photos": photos (up to 8, 10 MB each), name, category, brand, size, price, discount, stock, GST,
  sizes / choices, description, details, questions, on sale / approved, hide a review. Admin changes are live at once.
- Sellers have the same new fields; on a live item they wait in "Changes to approve", as before.
- Buyers rate each item once, from a completed order.
- Also carries the small property-sale fix `69742304`.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_24_100000_richer_product_pages`
- `2026_12_24_100100_franchise_owner_manages_products` (data only: gives the franchise owner role `products.manage`)

Rollback count for `migrate:rollback --step=`: `2`

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- `test.franchise@1callfix.test`: Products → Edit & photos → add a photo from a phone, Save, "See it as a customer".
- `test.seller@1callfix.test`: edit a live item, add a good point; it must wait for approval.
- `test.customer@1callfix.test`: open a product, swipe the photos, pick a size.
- Upload a photo of 5 to 10 MB. If it is refused, the server's PHP `upload_max_filesize` / `post_max_size` is too low.

## Admin settings to do after deploy (owner)
- The franchise owner role can now also approve products and decide sellers' item changes in its own franchise.
  To stop that, take `products.manage` off the role in Admin → Roles.
