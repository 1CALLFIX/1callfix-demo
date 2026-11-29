# Release 2026-11-29 (5) — "5 × 5" fix in the membership banner; backups on their own Google account

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `018ce9a9` (2026.11.29.4) |
| Full test suite | passed 5,323 of 5,323 (local, 2026-11-29); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **no** (one Blade line, no new styles) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.29.5` |

## What's in it (plain words)
- Chrome walk-through on live: the membership value banner said "5 × 5 Free Cancellations" (the name already starts
  with 5). The count is now left out when the name starts with it; "2 × Premium AC Jet Pump Service" is unchanged.
- `docs/DISASTER_RECOVERY.md`: off-site backups moved on 2026-11-29 (server config only, done before this deploy)
  from the POS Google account, whose Drive was full ("Off-site backup is failing" since 25 Nov), to a backups-only
  Google account (`app-gdrive:`), same encryption. Hourly and daily backups ran OK on the new Drive.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- Prime Silver membership page: "5 Free Cancellations …" without "5 × 5".
