# 2026-12-31: franchise page, starting price by town size and a checked earnings example (VERSION 2026.12.31.1)

Owner 2026-12-31: "the franchisee cost depends on the modules u select and it varies from 2 lacs for small town, and 5 lacs
for districts & district head quarters", show what 2 and 4 modules earn; "leave extra module for now".

| | |
|---|---|
| Live before | `8094d528` |
| Full test suite | 5,755 passed of 5,755; known failures: none |
| Migrations | 1 |
| composer | no |
| Front-end build | no |
| New scheduled commands | none |

## What changed
- Prices: "Small town, from ₹2 Lakhs" and "District or district headquarters, from ₹5 Lakhs". The final cost depends on the
  businesses chosen; the full list is sent on WhatsApp. No crossed-out prices, no price for all or for an extra business.
- Earnings: 4 businesses (food, function halls, shopping, hotels) or a small start with 2 (food, function halls), always
  with the royalty and the team taken off. A month that does not cover the costs says so. Food average ₹460 (was ₹1,000);
  property rent left out (posting is free).
- Hidden until the owner sets a price for an extra business: the business picker (admin field "fee for ALL businesses",
  was 950000) and the "on your own vs us" line (field "total line, left side figure", was ₹30–59 Lakhs).
- New admin fields (Franchise page, Revenue potential): the two button labels and how many rows make the small start.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_31_100000_franchise_page_prices_by_town`: swaps each part of the saved page only where it is still word for word
  what was live on 2026-12-31. Rolling back puts the same parts back.

Rollback count for `migrate:rollback --step=`: `1`

## Browser checks after deploy
- /franchise in English and Telugu, phone and computer: two price cards; 4 businesses = ₹1,43,500 and ₹57,020 left;
  small start = ₹80,500 and −₹940; no ₹9.5 Lakhs, ₹20 Lakhs or "₹1 Lakh each" anywhere.

## Admin settings to do after deploy (owner)
None.
