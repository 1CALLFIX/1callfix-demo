# Release 2026-12-04 — Shop details fits the phone; event venue by one tap, no latitude / longitude

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `1bce5c37` (2026.12.03.1, optional photo copy) |
| Full test suite | 5,367 of 5,368 passed (local, 2026-12-04, `paratest --processes=2`); the 1 failure (`ContactAndFranchisePagesTest` franchise application, missing font file) came from running `npm run build` during the suite and passes on re-run (17 of 17); known failures only: none; 2 new tests |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **no** (a fresh build gives the same `app-DUFjOB3g.css` as live; skip 6–7) |
| Scheduled commands | none new |
| Version | `VERSION` bumped to `2026.12.04.1` |

## What's in it (plain words)
- **Shop / restaurant "Shop details"**: the logo row (picture, file box, size hint) now wraps to the next line on a
  phone instead of making the whole screen wider than the phone. The cover photo box gets the same limit. Seen in
  the vendor set-up videos; those 4 videos are to be filmed again after this is live.
- **Event form (organisers)**: "Map latitude" and "Map longitude" boxes are gone (ease-of-use rule: never ask anyone
  to type them). In their place one big "📍 Use my current location" button, the same one the hall form has, with
  "Stand at the venue and tap". Still optional; "Remove the location" takes it off.

## Step 5 — migrations that must be pending
- none

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- On a phone: seller / restaurant app → Shop details: no sideways scrolling; the logo file box sits under the logo.
- Organiser app → New event → Venue: one "Use my current location" button, no latitude / longitude boxes.
