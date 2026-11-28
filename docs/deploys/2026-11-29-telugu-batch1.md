# Release 2026-11-29 — Telugu Batch 1: fixed words on the services, offers, sign-in, How it works and Help pages

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `9e013e6` (2026.11.28.1) |
| Full test suite | passed 5,307 of 5,307 (local, 2026-11-29); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **yes** (the banner slider's pause/play words come from the page now: resources/js/carousel.js) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.29.1` |

## What's in it (plain words)
Owner 2026-11-29: "many pages are not converting to telugu". A check of 33 live pages in Telugu found them only 35–65%
Telugu. This release turns the **fixed words** (written in the code, not typed by the team) into Telugu when TE is
chosen. **The footer stays English** (owner: "Footer stays same").
- Banner slider (read-aloud words), skip link, search box (label, Searching…, suggestions).
- Category and All services / Offers pages: Home, All, Search in…, Sort and its 4 choices, "N services", Loading…,
  nothing-found and empty messages, page headings and lines.
- Service cards and prices: "N% off", Usual price, From / Starts from, minutes, the cash-price note, star rating.
- Sign in page (every word), How it works (every word), Help centre (every word), Careers form (experience chips,
  Uploading…), « Previous / Next » page buttons.
- Every word is in Admin → Growth → Website text & language: new groups "Common words", "How it works page",
  "Help centre page" (and Careers page), English + Telugu, so the Super Admin can change any of them.
- Measured locally in Telugu: How it works 41% → 71%, Sign in 46% → 69%, All services 33% → 65%, Help 47% → 64%; what is
  still English there is the footer (by choice) and names the team typed (service names, job posts) = Batch 3.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Test login and walk-through
No new app or role. Walk-through (no login needed): choose TE at the top, then open /services (Sort list, "% off",
"కనీసం"), /how-it-works, /help, /login: all Telugu except the footer and the service names.

## Browser checks after deploy
- /services, /how-it-works, /help, /login in TE and EN; the home banner slider still turns and pauses.
