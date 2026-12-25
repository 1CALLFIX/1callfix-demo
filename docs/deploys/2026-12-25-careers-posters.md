# Release 2026-12-25 — careers photos and job posters

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `65f7a716` |
| Full test suite | see the commit message; known failures only: none |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | no (only classes already in the live build; `public/js/job-poster.js` is a plain file) |
| Version | `VERSION` 2026.12.25.4 |

## What's in it
- Every job on /careers and its own page shows a real photo about that job: its own (Admin → Careers page → Edit →
  Photo of the job), else its team's (`public/images/careers/photos`, Pixabay, credits in `credits.json`). The shared
  link's picture uses the same photo.
- A detailed poster of each open job in English and in Telugu (1080 × 1350). The server cannot join Telugu letters, so
  Admin → Careers page draws the missing ones in the browser by itself (when it opens and after Save) and the server
  keeps them. A changed job never shows an old poster.
- The job page has "Share the poster": Share and Save picture for each language. Admin has the downloads.
- Optional Telugu words per job; the Telugu page and the social post idea use them. The three launch jobs are filled in.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_25_400000_job_openings_photo_and_telugu`

Rollback count for `migrate:rollback --step=`: `1`

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- Open Admin → Careers page once: six posters appear by themselves (3 jobs × 2 languages).
- /careers (photos on the cards), a job page (photo, posters, Share, Save picture), the same page in Telugu.

## Test login
- No new app or role; the admin test login covers it.

## Admin settings to do after deploy (owner)
- Have a Telugu speaker read the Telugu words of the three jobs once.
- Optional: replace the stock photos with photos of the real team.
