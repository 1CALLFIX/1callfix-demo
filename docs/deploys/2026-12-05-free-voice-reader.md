# Release 2026-12-05 (2) — Smarter free voice reader (no AI, no cost)

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `63dd0a6a` |
| Full test suite | run before push (step 1) |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | no (PHP only) |
| Version | `VERSION` file bumped to `2026.12.05.2` |

## What's in it
Owner 2026-12-05: "make the free reader smarter". The live server has no `ANTHROPIC_API_KEY`, so "Speak to fill" uses
the free reader (`app/Services/Ai/PlainVoiceReader.php`). It used to fill only the name and the price; now it also
understands, at no cost:
- amounts said as words in English, Telugu and Hindi ("two thousand five hundred", "రెండు వందల యాభై", "डेढ़ सौ",
  "2.5k"), Telugu / Hindi digits;
- stock ("3 pieces"), size ("5 kg"), discount ("10 percent"), rooms / adults / children / beds, seats, km, deposit,
  maintenance, area, parking, people sitting, tickets, model year;
- veg / egg / non-veg from the dish (chicken, mutton, fish → non-veg; egg → egg; paneer, veg → veg);
- any choice or tick whose name was said: category, meals, fuel, gear, BHK, furnishing, facilities, features, AC / non-AC;
- a cleaner name ("Chicken biryani 180 non-veg" → "Chicken Biryani").
Fixed: in "Add many", "Titan watch 2,500" was split at the comma into two items.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- test.seller → Products → Add a product → 🎤 Type it instead: "titan watch two thousand five hundred rupees 3 pieces"
  → Name Titan Watch, Price 2500, Stock 3.
- test.restaurant → Menu → Add a dish: "chicken biryani 180" → Non-veg is ticked.
- test.hotel → Rooms → Add: "deluxe AC room with breakfast 2500 per night 2 adults 5 rooms" → meals, adults, rooms fill.

## Admin settings to do after deploy (owner)
- None.
