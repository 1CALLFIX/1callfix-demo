# 2026-12-30: choose the place on the map, approval headings that name the item (VERSION 2026.12.30.7)

Owner 2026-12-30: "user will be not at the location always, so user can select that location from the map"; and "You are approved" must say what is approved, by name.

| | |
|---|---|
| Live before | `56df017e` |
| Migrations | none |
| composer | no |
| Front-end build | YES (steps 6–7: `resources/js/place-picker.js`, new styles) |
| New scheduled commands | none |

## What changed
- One shared `<x-place-picker>`: "Choose on the map" (search, move the map under the red pin or tap the place, "Use this place") beside "Use my current location". In the property, function hall, vehicle, event, hotel and property-for-sale forms. New forms that ask where something is use it.
- If the phone's location is off or Google does not answer, it says so and points to the other button.
- Alert heading: "Your 1 BHK portion of a house is approved for rent", "Your laptop is approved for rent", "Your shop "Flower Bokey" is approved", "Your rider account is approved". The WhatsApp text for listings names the listing.

## Settings after deploy
None. The Google key already allows 1callfix.com and www (checked on live 2026-12-30: map and address both answer).

## Walk-through
- `test.homeowner@1callfix.test`: Rental app → add a property → step 4 → Choose on the map → search or move → Use this place → Save.
- Approve a property in Admin → Property for rent: the owner's alert names it.
