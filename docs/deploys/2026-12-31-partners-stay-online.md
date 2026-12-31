# Release 2026-12-31.2 — Partners stay online after pressing Home

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `e82b66f8` (2026.12.31.1, checked on the server 2026-12-31) |
| Full test suite | 5766/5766 passed (2026-12-31, final code) |
| Composer | no |
| Front-end build (steps 6–7) | no (no new classes, no JS change) |
| Version | `VERSION` 2026.12.31.2 |

## What's in it (owner 2026-12-31: "service providers going offline even though they just press home button")
- Cause: the page can only send the location while the app is on screen. `providers:expire-stale-online` switched the
  partner off `provider.location_stale_after_minutes` (240 on live) after Home was pressed, and dispatch stopped
  offering jobs at the same moment, although job alerts ring on a closed app. Live example: partner 93, last location
  30 Dec 04:26, switched off by the system 08:30 (UTC), no "Went offline" in the activity log.
- Now one rule, `App\Services\Providers\JobReach`, for job offers, accepting, the wake-up list, the auto-offline sweep,
  the partner's "Will you get jobs?" panel and the admin badge: an online partner whose phone can ring (Partner app or
  browser alerts) stays online with the app closed, using the last known location, until they switch off, sign out, or
  have not opened the app for `provider.closed_app_online_days` (default 7).
- A phone that cannot ring (alerts off, app removed) keeps the old rule. The partner home now warns "Job alerts are off".
- Signing out of the partner area switches the partner off (not while on a job).
- Riders are unchanged: a delivery needs their live position.

## Step 5 — migrations that must be pending (exactly these)
- none

Rollback count for `migrate:rollback --step=`: 0

## Step 9 — worker restart is REQUIRED for this release
Job offers are sent by the queue worker. Until it is restarted the switch stays on but offers still follow the old rule.

## Step 10 — scheduled commands that must be listed
- none new (`providers:expire-stale-online` changed behaviour only)

## Browser checks after deploy
- Admin → Providers → Availability & shifts: "Stay online with the app closed (days)" shows 7.
- Partner app on a phone: go online, press Home, wait more than 4 hours: still online, and a test booking rings.
- Partner app: sign out → the partner shows "Off duty" in Admin → Providers.

## Admin settings to do after deploy (owner)
- none. `provider.closed_app_online_days` = 0 brings the old behaviour back without a deploy.
