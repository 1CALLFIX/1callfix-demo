# Release 2026-12-07 — Careers: a drawing for each job and a picture for shared job links

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `7e633fe6` |
| Full test suite | passed 5,421 of 5,421 (2026-12-07, --parallel --processes=2); known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | yes (new classes on the careers pages) |
| Version | `VERSION` 2026.12.07.1 |

## What's in it
Owner 2026-12-07: "on careers page create relevant images to match the job and if we share the job link then they
can easily know the job details".
- Each team has its own drawing (`public/images/careers/*.png`, source `resources/images/careers/*.svg`):
  Sales & Partners = field executive with scooter at a shop, Customer Support = headset with Telugu / English
  bubbles, Operations = city map with pins and a checklist, Marketing, Technology, Finance, and a briefcase for any
  other team. Shown on each job card on /careers and at the top of each job page.
- A shared job link (WhatsApp, Facebook, LinkedIn, X) shows a 1200 × 630 picture: team colours and drawing, job
  title, place, type, team, openings, two-wheeler needed, pay (if set) and "Apply now" with the link.
  /careers shares "We're hiring in Nellore" with the open jobs.
- Made by the server (`App\Services\Careers\JobShareImage`, GD + Open Sans in `resources/fonts`, Apache 2.0) on the
  first visit, saved on the public disk as `storage/app/public/careers/share/…-{hash}.jpg`. An edited job gets a new
  file name, so WhatsApp shows the new details. A closed job makes no picture.
- Admin → Careers: a "🖼 Share picture" link next to each open job, to see what people will get.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new (42 as before)

## Browser checks after deploy
- Open https://1callfix.com/careers on a phone: each job card shows its drawing.
- Open a job page: the drawing at the top right.
- Admin → Careers → "🖼 Share picture" next to a job: the picture opens (it is made on this first open).
- Share a job link on WhatsApp (to yourself): the preview shows the picture with the job's details.
  WhatsApp keeps an old preview for a link it has seen before; a new chat or the next job edit shows the new one.

## Admin settings to do after deploy (owner)
- none. Pay is blank on all three live jobs, so the pictures show no pay line; adding pay on Admin → Careers adds it.
