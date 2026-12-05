# Release 2026-12-05 — Speak to fill (voice adding on every add-item form)

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `232bc980` |
| Full test suite | run before push (step 1) |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | yes (new `resources/js/voice-fill.js`, new Tailwind classes) |
| Version | `VERSION` file bumped to `2026.12.05.1` |

## What's in it
Owner 2026-12-05: "make it very easy to add a product or hotel menu or a list of both … adding with voice for all
types of product / hotel menu / hotel rooms / events / any items".
- A big colourful 🎤 "Speak to fill" panel at the top of every add-item form: shop products, restaurant dishes,
  hotel rooms, events, function halls, homes and vehicles for rent, things to rent out or sell (customer account).
  Language chips English / తెలుగు / हिंदी (remembered on the phone). The form fills in; nothing is saved until Save.
- Android apps: the phone's Google speech (same add-on as voice search, apps built since 2026-11-08). Web: Chrome's
  own speech. No mic: "Type it instead" box (the keyboard's mic works there too).
- The words are read by Claude (model `ANTHROPIC_VOICE_MODEL`, default claude-haiku-5-5) when `ANTHROPIC_API_KEY`
  is set; it fills only allowed values (a category / kind / facility must be on the list). Without the key a simple
  reader fills the name and the price. Cap: 300 uses per person per day.
- Shop / restaurant "Add many": new first tab 🎤 Speak — say a whole list ("Chicken biryani 180, veg biryani 150, …").
- Fixed for restaurants in "Add many": dishes were asked for stock, never got veg / non-veg, and dish names were
  refused by the shop's blocked words (food, chicken …). Now: veg / egg / non-veg chips per row, no stock.
- "✓ Save and add next" on the single product / dish form; Save bar stays at the bottom on phones.

## Step 5 — migrations that must be pending (exactly these)
- none

Rollback count for `migrate:rollback --step=`: 0

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- Test logins (`php artisan test-accounts`): test.seller, test.restaurant, test.hotel, test.organiser, test.hall,
  test.homeowner, test.vehicleowner, test.renter. In each, open the add form: the purple 🎤 panel shows; tap the mic
  (or "Type it instead"), say "Titan watch 2500 rupees" → Name and Price fill; nothing is saved until Save.
- Restaurant → Menu → Add many → 🎤 Speak: "Chicken biryani 180, veg biryani 150" → 2 rows with veg / non-veg chips.
- On the Android app: tap the mic → Google's "Speak now" box → the form fills.

## Admin settings to do after deploy (owner)
- None. Check the server .env has `ANTHROPIC_API_KEY` (it already reads product photos); without it the simple reader
  still fills name and price.
