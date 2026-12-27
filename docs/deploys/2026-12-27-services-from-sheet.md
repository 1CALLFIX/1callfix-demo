# 114 ready-made services and Bike Service, priced and switched on (2026-12-27)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `1b3814c8` (check on the server) |
| Full test suite | 5637 passed of 5637; known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | no |
| Version | `2026.12.27.2` |

## What's in it
- The practical jobs of the old app's sheet of 227: 74 new ones in the categories we have, beside the 40 added earlier today.
- All 114 get a price and are switched on. Anything the team already priced, switched on or archived is left as it is.
- Bike Service (owner asked the same day): a new category with 5 jobs, priced and on: Full Service, General Checkup, Minor Repairs,
  Puncture Repair, Breakdown Help.
- Two new Pest Control subcategories: General Pest Control, Bed Bugs.

## Left out of the sheet, and why
- 1–43 except Fridge Repair: already live.
- 131–165 doctors, dental, counselling, nursing, physiotherapy, lab tests: need licensed people or a registered lab.
- 123–126 building sites, 114–115 rent collection and property upkeep, 118 supervision: contracts, not a bookable visit.
- 166–181 diet, gym, yoga; 211–215 car: no category and no partners yet.
- 218, 219, 224 head bath, massage; 86, 94 data recovery; 197 building outside cleaning; 109 new Wi-Fi connection;
  112 on-call support; 192 polish: safety, no sure result, or sold by someone else.
- The rest are the same job under another name.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_27_200000_services_from_the_old_sheet`
- `2026_12_27_300000_price_and_switch_on_ready_jobs`
- `2026_12_27_400000_bike_service`

Data only: to undo, restore the backup from step 2.

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
No new app or role. With the existing test customer and service partner: book Ceiling Fan Repair; the partner ticked for Electrical gets the offer.

## Admin settings to do after deploy (owner)
- No approved partner at release: Interior Design, Painting, Home Cleaning, Pest Control, Bike Service. Switch off what cannot be served.
