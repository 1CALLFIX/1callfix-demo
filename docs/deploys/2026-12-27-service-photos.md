# A photo for every new service (2026-12-27)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `8f51f5cc` (check on the server) |
| Full test suite | 5638 passed of 5638; known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | no |
| Version | `2026.12.27.3` |

## What's in it
- One HD photo for each of the 119 ready-made services, and for their subcategories that had none.
- Only empty photos are filled. A photo the team uploads in Services always stays.
- The owner's postimg gallery (142 pictures) was checked: 110 are under 600 px wide, so Unsplash photos were used instead.

## Step 5 — migrations that must be pending (exactly this)
- `2026_12_27_500000_photos_for_ready_jobs`

Data only: to undo, restore the backup from step 2.

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
No new app or role. Open Services, then Electrical, Plumbing and Bike Service: every card shows its photo.

## Admin settings to do after deploy (owner)
- Jet Spray (Health Faucet) Fitting shows a shower mixer with a hose: no free HD photo of a health faucet was found. Upload an own photo if wanted.
