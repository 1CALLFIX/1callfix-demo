# Release 2026-11-30 (1) — Admin Inbox: every request and alert in one place

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `4e1b953e` (2026.11.29.5) |
| Full test suite | passed 5,333 of 5,333 (local, 2026-11-30, 10 new in `tests/Feature/Admin/AdminInboxTest.php`); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **1**: `2026_11_30_100000_create_admin_inbox_table` (new table, nothing else touched) |
| Front-end build (steps 6–7) | **no** (admin pages use the Tailwind CDN; no customer page changed) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.30.1` |

## What's in it (plain words)
Owner 2026-11-30: "booked for a franchise in agra but i haven't found the response anywhere ... every notification
should be shown there". A new lead told nobody: it only sat in Partner leads.
- **Admin → Messages & Alerts → Inbox 🔔** (first item): everything that comes in, newest first, each kind with its
  own colour and icon, a big **Open →** button to the page where you act, chips to filter, "New only", "Mark all as
  read". Each admin sees only their own items, written for everyone allowed to open that page (same permission and
  area as the page itself):
  - 🏢 franchise enquiries, 🤝 partner leads (Partner page), 📞 "Help me join" call requests → Partner leads
  - 📄 a partner sent all documents → Partners (Needs review), area-scoped
  - 🛡️ KYC support requests → KYC Support Requests (deciders of that franchise's area)
  - 💼 job applications → Job applications
  - ⚠️ / ✅ critical alerts (payment mismatch, refund failed, escalations, parcel refused, dispatch failure, backup
    failing / working again) — even when that alert's email is switched off
- **Red counts in the menu**: on Inbox, on the page the items belong to (e.g. "Partner leads 2"), and on the group
  heading. Opening the page counts as seeing them.
- **New franchise enquiry → email + phone push to the Super Admins** at once. Switch: Admin → Alert Emails → "New
  franchise enquiry" (on unless switched off). Push only for Super Admins who turned on order alerts.
- "Notification Center" is renamed **Send notifications** (it sends messages; incoming ones are in Inbox).
- `docs/DISASTER_RECOVERY.md` (commit `226d25ab`): off-site backups use our own Google sign-in key since 2026-11-30.

## Step 5 — migrations that must be pending (exactly these)
- `2026_11_30_100000_create_admin_inbox_table`

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- Admin menu: Messages & Alerts → **Inbox** first, **Send notifications** instead of Notification Center.
- Partner page (/partners): apply as **Franchise owner** with a test name and your city → Inbox shows 🏢 "New franchise
  enquiry", red counts on Inbox and Partner leads, and the Super Admin email "[1CallFix Admin] New franchise
  enquiry" arrives (worker must be running). Open → lands on Partner leads; the counts clear.
- Set that test lead's status to rejected afterwards.
