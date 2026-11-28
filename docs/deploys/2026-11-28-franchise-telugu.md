# Release 2026-11-28 — Franchise page: all 8 businesses, Telugu, no location popup

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `bad07ea` (2026.11.27.1) |
| Full test suite | passed 5,303 of 5,303 (local, 2026-11-28); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **no** (no new CSS classes or JS files; skip steps 6–7) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.28.1` |

## What's in it (plain words)
Owner 2026-11-28, after a franchise enquiry from Bhilwara (Rajasthan):
- **All live businesses on /franchise.** The home page shows 8 businesses but the franchise page showed 7: Second-hand
  was missing (it is a switch inside Rentals, not a module of its own). It now shows in the hero tiles, "Every
  business, one franchise", the "Build your own franchise" picker and the live number ("8 businesses live on one
  app") wherever Second-hand is on. The comparison row "Businesses you run" now lists the live businesses itself
  (`:businesses` in the Super Admin's words), so it never goes out of date. New card line "note_secondhand"
  (Admin → Franchise page).
- **Telugu.** With TE chosen, the franchise page's words are Telugu: every shipped line plus the owner's own edited
  lines on live (How you earn, Investment note, FAQ). A line the Super Admin rewrites later shows in English until its
  Telugu is added (never an old, wrong translation). Fees and numbers are never changed. The admin screen always
  edits the English words. The few fixed words (live numbers, "orders", "Lakh/Lakhs") are in Website text → new group
  "Franchise page".
- **No "Where do you need service?" popup on /franchise.** A visitor from a city we don't serve (e.g. Bhilwara) was
  greeted by the location window listing only Nellore. The automatic location check is now off on the Franchise page
  (and Become a partner, which has no location box anyway). The header location button still works.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Test login and walk-through
No new app or role. Walk-through (no login needed):
1. https://1callfix.com/franchise in English: 8 businesses incl. Second-hand; "8 businesses live on one app".
2. Choose TE at the top: the whole page is Telugu (headings, plans, steps, FAQ).
3. In a private window with location allowed: no "Where do you need service?" popup on /franchise.

## Browser checks after deploy
- /franchise (EN and TE), / (home still offers the location popup to a new visitor), /partners.

## Admin settings to do after deploy (owner) — optional
- Admin → Franchise page: the FAQ answer "Which businesses can I run?" has a typo ("shoppin(e-commerce)",
  "man power"). If you correct it, tell Claude so its Telugu line is updated too.
