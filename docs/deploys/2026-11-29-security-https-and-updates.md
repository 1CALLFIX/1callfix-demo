# Release 2026-11-29 (2) — Security: always https, library security updates (+ Telugu Batch 1)

Use with `docs/DEPLOY_RUNBOOK.md`. This deploy also carries the undeployed Telugu Batch 1 commit
(`docs/deploys/2026-11-29-telugu-batch1.md`, 2026.11.29.1).

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `9e013e6` (2026.11.28.1) |
| Full test suite | passed 5,310 of 5,310 (local, 2026-11-29); known failures only: none |
| Composer | composer.lock changed: **YES** — run `composer install --no-dev --optimize-autoloader` (step 4) |
| Migrations | **none** |
| Front-end build (steps 6–7) | **yes** (Telugu Batch 1 changed resources/js/carousel.js) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.29.2` |

## What's in it (plain words)
Owner 2026-11-29 asked "how strong is our app against hackers". The security check found:
1. **http was not sent to https.** `http://1callfix.com/login` opened unencrypted. Now every http request on the live
   site gets a permanent redirect to the same https address (query kept); a form sent over http is refused (403)
   rather than re-sent. Built into the app (`ForceHttps`), so it does not depend on the web server; local and tests
   are untouched. HSTS was already on.
2. **30 known issues in 11 libraries** (1 critical, in a login method this app does not use). Updated within the same
   major versions only (Guzzle held on 7): Laravel 13.24 → 13.44.1, Livewire 4.3.5 → 4.4.10, league/commonmark,
   maatwebsite/excel 3.1.70, phpspreadsheet 1.30.9, Symfony 7.4.x patches, flysystem. `composer audit` now: **no
   security advisories**. One behaviour change from Livewire 4.4: opening someone else's record from a screen now
   answers "not found" (404) as a response instead of an exception; 13 tests updated to check that (still blocked,
   data untouched). Checked in a browser: sorting, the location window and picking an area work, no console errors.

## Step 4 — composer
- `composer.lock` changed: yes → `composer install --no-dev --optimize-autoloader`.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- `curl -I http://1callfix.com/login` → `301` to `https://1callfix.com/login`; same for `http://www.1callfix.com/`.
- https pages load; sign in works; a Livewire screen (e.g. /services sort) works; Razorpay test of a small online
  booking if possible.
- `composer audit --no-dev --locked` on the server → no advisories.

## Owner / root actions from the security check (not in code)
1. **Lock the control panels**: CyberPanel (port 8090) and LiteSpeed WebAdmin (port 7080) are open to the internet.
   Allow only your own IP (CyberPanel → Security → Firewall) and turn on 2-step login for CyberPanel.
2. **Hide the server version** `x-powered-by: CyberPanel-OLS/2.4.4` (OpenLiteSpeed server config; `.htaccess`
   header rules are ignored by this server).
3. **Admin → System → Security headers**: Content-Security-Policy → "Report only" (watch for a week, then
   "Enforce"); Permissions-Policy → on.
4. Optional: put the site behind Cloudflare (free) for DDoS protection; the app already trusts Cloudflare's IPs. Use
   SSL mode "Full (strict)".
5. Next code step offered: 2-step login (OTP) for Super Admin and admins.
