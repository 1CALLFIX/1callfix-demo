# Cut the photo before it is sent (2026-12-29)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `ce914e78` |
| Full test suite | 5663 passed of 5663 |
| Composer | no |
| Front-end build (steps 6–7) | **yes** (`photo-crop.js`, `photo-crop.css`, `photo-shrink.js`) |
| Version | `2026.12.29.2` |

## What's in it
- After a photo is taken or chosen, a crop screen opens: drag the green corners, "Use this photo". Also Take again /
  Cancel, Turn, Keep whole. Several photos at once: one after the other, or "Keep all whole". One tap when nothing is cut.
- Where: partner and rider documents (Go live, registration), shop logo / cover / products / price-list photos, hotels,
  halls, homes, vehicles, organisers, property for sale, rent anything, and the admin / franchise product page.
- Logo and product photos keep a square, the shop cover 8:3, event cover 16:9, as the app shows them; the rest is free.
- The cut photo is made small on the phone (logos and covers too, which used to fail above 2 / 4 MB).
- Not cut on purpose: job evidence, rider safety photo, parcel claims, returns.
- The server is unchanged; if a photo cannot be opened in the browser the original is sent as before.

## Step 5 — migrations that must be pending (exactly this)
- none

## Order for this release
Upload the build (steps 6–7) straight after step 4: until then the admin product edit page has no build file for the crop
screen and shows an error.

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
`test.provider@1callfix.test`: Go live → Take photo → cut → uploaded. `test.seller@1callfix.test`: My shop → Logo.
