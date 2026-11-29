# Release 2026-11-29 (3) — Admin sign-in code (two-step), same code by email and SMS

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `a73e1ed` (2026.11.29.2) |
| Full test suite | passed 5,318 of 5,318 (local, 2026-11-29); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **none** (otps.purpose is a free string; new purpose `admin_login`) |
| Front-end build (steps 6–7) | **yes** (new code box style on the admin sign-in page) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.29.3` |

## What's in it (plain words)
Owner 2026-11-29: "Login otp same code on mobile & email". The admin panel now needs the password **and** a 6-digit
code: after the right password the admin is not signed in yet; ONE code (5 minutes, 5 tries, new code every 30 s,
stored only hashed) goes to their **email** and, once an SMS provider is live, by **SMS to their mobile** too.
- Anyone already signed in through the customer pages who can use the admin panel is sent to the code step first.
- Test admin logins (@1callfix.test) get their code at the **Super Admins' email** (they have no real inbox).
- **SMS today: off.** Live `SMS_DRIVER=log` only writes messages to a file, so the code goes by email only (it is never
  written to the log). The mobile part switches on by itself when a real SMS provider is set (MSG91 adapter exists:
  `SMS_DRIVER=msg91`, `MSG91_AUTH_KEY`, `MSG91_SENDER_ID`, DLT-registered OTP template; then `config:cache`).
- Break-glass (if email ever fails and nobody can get in): on the server set `ADMIN_TWO_STEP=false` in `.env`, then
  `php artisan config:cache`. Set it back (remove the line) and `config:cache` again afterwards.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Walk-through (owner, after deploy)
1. Sign out of the admin panel, sign in at /admin/login with your password.
2. "Enter your sign-in code": the email "123456 is your 1CallFix admin sign-in code" arrives at your @1callfix.com inbox.
3. Type it → Dashboard. Wrong code → "That code is not right"; 5 wrong → back to the password.
Every admin already signed in will be asked for a code on their next click in the panel (expected).
