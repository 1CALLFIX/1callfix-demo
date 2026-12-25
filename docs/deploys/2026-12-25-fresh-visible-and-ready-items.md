# Release 2026-12-25 (2) — Fresh visible at once, sub-categories, ready-made items, a switch for every part

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | expected `6d7b1b96` |
| Full test suite | 5592 passed / 0 failed of 5592 (2026-12-25) |
| Composer | no change in this release |
| Front-end build (steps 6–7) | no (no new styles; checked against the live build's CSS) |
| Version | `2026.12.25.2` |

## What's in it
- Owner 2026-12-25: "but fresh is not visible on website & app". The Fresh button now shows as soon as the main switch is on, even
  with no shop yet; the page then shows what is coming and a "Have a shop? Sell here" button. The Home card still waits for items,
  and no longer waits for a fruit or vegetable shop when both those tabs are off.
- Sub-categories: Mutton and Chicken (Meat), Fish and Prawns (Fish & Prawns).
- Ready-made items for a meat shop: 7 mutton cuts, 2 prawns, 3 fish. The shop types only its price for 1 kg or 1 piece. They show
  at once (1CallFix's own words, like items of the 1CallFix list); photos are the shop's own.
- Whatever a Fresh shop adds or changes goes on sale at once, with no approval (its own switch). A meat shop may add anything
  fresh: mutton, chicken, fish, prawns, eggs, vegetables, fruits. Blocked words are still refused; an item an admin took down stays
  down.
- A Super Admin switch for every part in Fresh Settings: the button, showing before the first shop, sub-category buttons, "Sell
  here", Fresh today, halal badge, ready-made items, problem reports (besides the switches from the first release).
- The page names only the tabs that are on. A fresh shop's "Returns" tab is called "Problems".

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_25_200000_fresh_sub_categories`

Rollback count for `migrate:rollback --step=`: `1`

## Step 10 — scheduled commands that must be listed
- none new

## Test login and walk-through
- `test.freshseller@1callfix.test` at `/seller/login` → Products → type prices in "Your items are ready" → Add these items → open
  `/nellore/fresh`.

## Admin settings to do after deploy (owner)
- None needed: the main switch is already on, so the Fresh button appears by itself.
