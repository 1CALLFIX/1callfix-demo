# Release 2026-12-25 — job pictures that show the job

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `42eb7cb4` |
| Full test suite | see the commit message; known failures only: none |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | no (only classes already in the live build; `public/js/job-poster.js` is a plain file) |
| Version | `VERSION` 2026.12.25.5 |

## What's in it
- Sales & Partners and Operations get pictures that show the work itself (field executive signing up a shop owner;
  manager leading the team). Made with Canva AI, nobody in them is a real person.
- A replaced team photo gives new posters, share pictures and browser copies by itself (`?v=` from the file).

## Step 5 — migrations that must be pending (exactly these)
- none

Rollback count for `migrate:rollback --step=`: `0`

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- Open Admin → Careers page once: six posters appear by themselves (3 jobs × 2 languages).
- /careers (photos on the cards), a job page (photo, posters, Share, Save picture), the same page in Telugu.

## Test login
- No new app or role; the admin test login covers it.

## Admin settings to do after deploy (owner)
- Optional: replace the stock photos with photos of the real team.
