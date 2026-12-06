# Release 2026-12-06 (1) — a short form for each kind of shop, Copy, first-order steps, Shop ease report

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `ce028549` |
| Full test suite | 5,408 passed, 0 failed (--parallel --processes=2) |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | **yes** (new Tailwind classes on the seller pages) |
| Version | `VERSION` file bumped to `2026.12.06.1` |

## What's in it
Owner 2026-12-06: "Make sure 1CallFix the easiest local-commerce platform for a small Indian shop owner … register,
add products and receive their first local order without needing a computer expert." Targets: one simple product in
5 minutes, ten in 15 minutes, 90% of first-time shop owners add products without help.

1. **"What do you sell?"** — a shop with no kind chosen gets one tap of big tiles (Grocery, Clothing, Electronics,
   Beauty, Furniture, General store; Pharmacy shows "Opening soon"). The Add a product form then shows only that
   kind's few details, numbered, and the rest under "More details (optional)":
   - Grocery: name, size of one (tap g / kg / ml / litre …), price, stock;
   - Clothing: name, sizes (chips), colours (chips + "other colours"), price, "how many of each" — every size × colour
     becomes a choice the customer picks (up to 100);
   - Electronics: brand, model, warranty (chips), price, stock — the name is "brand model" unless typed;
   - General store: name, category, price, stock;
   - Pharmacy: built and **closed** (owner: "Build it, keep it closed"): new Shop Settings switch "Pharmacy shops can
     open" (off). While off, nobody can pick it and an admin cannot approve a pharmacy shop; when on, approval also
     needs the drug licence number (Shop details). Products get "Prescription needed?" yes / no.
   The kind can be changed in Shop details (seller) and Admin → Stores → Edit. Restaurants are unchanged.
2. **Copy** on every product row: a new product with the same details (photos copied to their own files) for the next
   size, colour or model. "Save and add next" now keeps the category.
3. **Your first order in 6 steps** on the seller home (replaces "Add your first product"): what you sell, shop
   details, first product, approved, open, first order (Share button). Each step numbered, coloured, one button.
   Gone once the first order arrives.
4. **Measuring the targets** (owner: "Timer + one-tap question"): each new product records the seconds from opening
   the form to Save (over an hour = not counted) and how it was added (typed, spoken, copied, from our list, from a
   photo, Add many). After the first product a shop is asked once: "did anyone help you?". New page **Admin → Shop →
   Shop ease report** (permission stores.manage, own scope) shows per kind of shop: median time per product, % within
   5 min, the first ten's time, % within 15 min, % "I did it myself" — green when 90% or more.
5. Customers see brand, model, warranty and "Prescription needed" on the product page (English and Telugu).
   A change of brand, model, warranty or "prescription needed" on a live product waits for approval like the name;
   a drug licence change on an approved shop waits like the GSTIN.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_06_100000_add_shop_types_and_quick_add` (adds `stores.shop_type`, `drug_licence`, `first_add_help`,
  `first_add_help_at`; `products.brand`, `model`, `warranty`, `needs_prescription`, `add_seconds`, `added_via`)

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and browser checks after deploy
No new app or role: the walk-through uses the existing test seller (`php artisan test-accounts`).
- test.seller → Products → + Add a product → "What do you sell?" tiles show, Pharmacy says "Opening soon" →
  tap Clothing → Sizes and Colours chips show → tap M, L, Red, price 499, how many of each 3 → ✓ Add product →
  the message ends "Customers pick size and colour."; the row says "Choices: Size, Colour · 2 on sale", stock 6 (M / Red and L / Red, 3 each).
- On that row tap **Copy** → the form opens filled in → change the name → Add.
- After the first product the purple "did anyone help you?" card shows → tap "No, I did it myself" → it goes away.
- Seller home shows "Your first order in 6 steps" with the done steps ticked.
- Admin → Shop → Shop ease report opens; the test seller's products show under Clothing.
- Admin → Stores → Edit shows "Kind of shop"; Admin → Shop Settings → Sellers shows "Pharmacy shops can open" = off.

## Admin settings to do after deploy (owner)
- None required. Leave "Pharmacy shops can open" off until legal advice.
