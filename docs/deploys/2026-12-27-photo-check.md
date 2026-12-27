# Photo check: all services, categories and subcategories (2026-12-27)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `f5feb164` (check on the server) |
| Full test suite | 5641 passed of 5641; known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | no |
| Version | `2026.12.27.4` |

## What's in it
- All 258 photos on live were looked at. 98 change: tiny old pictures (65 to 532 px), photos shared by several items, heavy PNGs.
- `App\Support\PhotoSize`: pages ask for the photo at the size they show (card about 37 KB, icon about 9 KB) instead of the 1200 px file.
- A photo the team changed after the check stays as it is.

## Still old, small pictures (no fitting free HD photo found)
- Window AC: Service, Chemical Wash, Repair, Gas Refill, Install, Un-Install. Service and Chemical Wash still share one.
- Gas Geyser Install, Gas Geyser Un-Install, Geyser Install, Geyser Un-Install.
- The hidden Deeni drawings are left as they are: vector, sharp at any size, 1 KB.

## Step 5 — migrations that must be pending (exactly this)
- `2026_12_27_600000_photo_check_all_services`

Data only; `migrate:rollback --step=1` puts the old photos back.

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
No new app or role. Open the homepage, AC Repair, Appliance Repair and one service page on a phone.

## Admin settings to do after deploy (owner)
- none
