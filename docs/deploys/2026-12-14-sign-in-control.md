# Release 2026-12-14: admin sign-in code control, sign-in returns to the link, property walk-through fixes

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `d468953d` |
| Full test suite | 5,558 of 5,558 passed |
| Composer | no |
| Front-end build (steps 6–7) | no (built locally: same file names as live) |
| Version | `VERSION` 2026.12.14.1 |

## What's in it
- **Why:** on 2026-12-14 the mail service refused our key, so the admin sign-in code never arrived and the owner was locked out.
- **Code on the server's screen:** type the email and password on the admin sign-in page, then on the server run
  `php artisan admin:sign-in-code <admin email>` and type the 6 digits shown. Works once, for 5 minutes, without email. The
  password is still needed. It is written in the activity log (never the code itself). Suspended and non-admin accounts get none.
- **On / Off switch:** Admin → My account → "Sign-in code (all admins)". Super Admin only, asks for the password, audit-logged.
  While it is off, a red bar shows on every admin page for Super Admin. `ADMIN_TWO_STEP=false` on the server still works too.
- The sign-in page now says when the code could not be emailed; waiting time in whole seconds.
- **Signing in goes back to the link that was opened** (every customer private page, also after "Create an account" and "Set your
  password"). Before, a property owner who tapped the agent's link landed on the home page. The sign-in page also tells that owner why.
- Property for sale: "Change price or details" and "Send the owner the link" buttons on the list; no speak box while a post is
  being checked; the settings page no longer shows the shop's words.

## Step 5 — migrations that must be pending (exactly these)
- none

Rollback count for `migrate:rollback --step=`: `0`

## Step 9 — worker restart (owner, root)
- As always after a code change.

## Step 10 — scheduled commands that must be listed
- none new

## Walk-through
1. Admin sign-in page → email + password → on the server `php artisan admin:sign-in-code <email>` → type the code → Dashboard.
2. My account → "Sign-in code (all admins)" → shows ON.
3. Signed out, open `/account/sell-property` → sign in → the same page opens, not the home page.
Test logins: no new role; the property test logins are in `2026-12-12-property-for-sale.md`.

## Admin settings to do after deploy (owner)
- Make a new SMTP password in ZeptoMail and put it in `MAIL_PASSWORD` in `.env`, then `php artisan config:cache`.
