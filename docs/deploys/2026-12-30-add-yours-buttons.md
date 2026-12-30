# 2026-12-30: "+ Add your shop / hotel / event" on every module page (VERSION 2026.12.30.8)

Owner 2026-12-30: no hotel, restaurant or shop owner goes to the Partners page by himself; the button belongs on the page he is already looking at, top right, as on the rental pages.

| | |
|---|---|
| Live before | `56df017e` (2026.12.30.6); 2026.12.30.7 (`263895e9`, choose on the map) ships with this one if it is not live yet: read its note too |
| Migrations | none |
| composer | no |
| Front-end build | YES (steps 6-7: new styles) |
| New scheduled commands | none |

## What changed
- Top right of each page, beside Share (phones: one row under the title), and in the middle of an empty Shop, Food, Hotels or Events page: Shop and Fresh "Add your shop", Food "Add your restaurant", Hotels "Add your hotel", Events "Add your event", Services and each category "Offer your service", Parcel "Become a rider". English and Telugu, words in Website text ("Add your shop / hotel / event buttons").
- It opens the one partner form with the kind already picked (the list of kinds folds behind "Change") and the city filled in.
- Someone who already has that business goes to their own app instead ("Open my partner app"; an organiser goes straight to a new event).
- A button hides itself while that module takes no partners (Admin → Modules, sign-up switches, or its card hidden on the partner page).
- The rental, second-hand and property-for-sale buttons have the same look and place.
- New module page: `<x-customer.add-yours role="..." />` and a line in `AddYoursButtonsTest::PAGES`.

## Settings after deploy
None.

## Walk-through
- Signed out: Shop, Food, Hotels, Events, Services, Parcel → tap the button → the form shows the right kind and city.
- `test.seller@1callfix.test`: Shop page → "Open my partner app" → shop dashboard.
