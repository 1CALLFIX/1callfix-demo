# Release 2026-11-30 (2) — no email to addresses that cannot receive mail

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `cc7d2aaa` (2026.11.30.1) |
| Full test suite | passed 5,337 of 5,337 (local, 2026-11-30, 4 new in `tests/Feature/Mail/UndeliverableEmailTest.php`); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **no** |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.30.2` |

## What's in it (plain words)
Zoho CPaaS weekly summary 23–29 Nov 2026: 188 sent, 86 delivered, **101 hard bounced (53%)**, "exceeded the 5% limit
... to avoid account block". Cause, read from production: the Daily Digest goes every morning to 9 admins, and 7 of
them are test logins (`test.*@1callfix.test`) plus the Super Admin login with the placeholder `you@1callfix.com`;
the same placeholder also got ~22 alerts that week.
- Every outgoing email (digest, alerts, sign-in codes, invites, anything) now skips addresses on domains that can
  never receive mail (`.test`, `.example`, `.invalid`, `.localhost`, `.local`, `example.com/.net/.org`). A message
  left with nobody to send to is not sent; the skip is written to laravel.log as an INFO line.
- Not fixed by code: `you@1callfix.com` is a real-looking address on our own domain. The owner changes that login's
  email to a real mailbox (or the login is removed) — see below.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## After deploy
- Next morning's digest: laravel.log shows "Email not sent to an address that cannot receive mail" for the test
  logins, and only real admins get the digest.
- Zoho's next weekly summary: hard bounces near 0.
- Owner: Super Admin login #3 (`you@1callfix.com`) — give it a real email or remove it.
