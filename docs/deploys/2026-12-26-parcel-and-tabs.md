# Release 2026-12-26 — Parcel shows with the other modules, header tabs stay right

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `43796f25` |
| Full test suite | see the commit message; known failures only: none |
| Composer | composer.lock changed: no (the local laravel/boost change is not part of this release) |
| Front-end build (steps 6–7) | no (styled and scripted inline) |
| Version | `VERSION` 2026.12.26.1 |

## What's in it
- Homepage: a visitor with no location yet sees Parcel together with the other modules (same city rule for all).
- Header tabs: always right after a quick scroll and on reload, on phones and computers.
- `CLAUDE.md`: thumb rule "All modules follow the location the same way".

## Step 5 — migrations that must be pending (exactly these)
- none

Rollback count for `migrate:rollback --step=`: `0`

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- 1callfix.com in a private window (no location): Parcel is there beside Services at once.
- Phone and computer: scroll down and up quickly, the tabs show only while the pictures are under the top bar; reload while scrolled down.

## Test login
- No new app or role.

## Admin settings to do after deploy (owner)
- none
