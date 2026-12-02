# Release 2026-12-01 — photo zoom where it is needed

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `cc7d2aaa` (2026.11.30.1). Deployed together with `d3ddae5c` (2026.11.30.2, no mail to test logins) |
| Full test suite | passed 5,343 of 5,343 (local, 2026-12-02, `--parallel --processes=2`; 6 new in `tests/Feature/CustomerWeb/PhotoZoomTest.php`); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **no** (plain files: `public/js/photo-zoom.js`, `public/js/photo-zoom-viewer.js`) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.12.01.1` (the two files are cached by version number) |

## What's in it (plain words)
Owner 2026-12-01: "when mouse pointed or clicked on mobile app on image then it should be zoomed in as in flipkart and
amazon make it if low load on the app only"; one way in every module; then "only implement image zooming wherever and
whenever needed but not for every image".
- **Where:** the photos of the item being viewed (product, dish, hall, property, vehicle, rent / second-hand item, event,
  hotel and its rooms, the shop's size / colour pop-up) and photos somebody must check (returns in the seller app and
  admin, parcel safety and claim photos, KYC documents, product and listing approvals, the ID card check page).
- **Not:** logos, icons, banners, category tiles, service pictures, list cards (a tap opens the item), small pictures in
  lists, partners' own photo editors. The hotel, venue, organiser, rider and provider apps load nothing new.
- **Phone / Android apps:** tap, it opens full screen. Pinch or double-tap zooms, drag moves it, swipe shows the next
  photo. The Back button or Close returns to the same place.
- **Computer:** a product page shows a lens with a big view beside it; other big photos a round magnifier, only when the
  photo really has more detail than is shown; small check photos a preview beside them. A click opens full screen.
- **Light:** a page loads one 1 KB file (gzipped). The viewer (about 6 KB gzipped) is fetched the first time somebody
  points at or taps such a photo, and shows the picture the page already has. A product's other photos now load only
  when shown, so product pages are lighter than before.
- Words are Admin → Website text → "Photo zoom" (English + Telugu).
- `tests/Feature/CustomerWeb/PhotoZoomTest.php` holds the list of screens that zoom: any other screen fails, and so does
  a zoom photo placed inside a link, button or file picker.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## After deploy: walk-through
1. A product with several photos, on a computer: point (big view beside), click (full screen), Escape.
2. The same product in the Android app: tap, pinch, double-tap, swipe, phone Back. Still on the product page.
3. A hall or property page: magnifier, See all photos, tap one.
4. Seller app → Orders (`test.seller@1callfix.test`) with a return: tap its photo, close: same place.
5. Shop list, Admin → Services: pointing at or tapping the pictures does not zoom.
