# Release 2026-12-02 — documents easy to find

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `bccf3844` (2026.12.01.1) |
| Full test suite | 5,350 of 5,351 passed (local, 2026-12-02, `paratest --processes=2`; 8 new in `tests/Feature/Partners/MyDocumentsTest.php`). The 1 error was a Windows file lock on a compiled view while the local web server ran at the same time (`RestaurantSetupTest`); re-run alone: 13 of 13 passed. Known failures: none |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **yes** (new style classes; the built `app-*.css` differs from live `app-CGMucVcO.css`) |
| Scheduled commands | none new |
| Version | `VERSION` bumped to `2026.12.02.1` |

## What's in it (plain words)
Owner 2026-12-02: a new seller (Shaik Uzair) could not find where to upload documents. The upload page ("Go live",
`/partner/join`) was reachable only from a yellow strip that hides once everything is uploaded.
- **Seller home:** the "Your shop is waiting for approval" card shows what is missing and a big **📄 Upload documents**
  button (it said "Documents: Pending" with no button).
- **My documents** in every partner app: the More screen of the seller, service partner and rider apps, and the home of
  the hotel, events and rentals apps (they have no More). Each document is ✅ Approved, ⏳ Checking, ❌ Re-upload or
  ➕ Missing; once all are approved it is one green line, still one tap away.
- **Go live** shows the same badges, including ➕ Missing for a document not uploaded yet.
- **Admin → Stores:** a waiting shop has **📄 Open documents** (the owner's documents on their Providers page) and
  **📲 Send upload link** (WhatsApp opens with the Go live link typed). "Approve documents first" carries the same
  buttons. The owner's Providers page has the WhatsApp button beside the documents.
- **Admin → Stores → New Store:** an owner whose documents are not approved yet is told "Upload your documents to go
  live" with the link, through the channels set in Notifications (email / SMS / app). Text messages of the welcome,
  shop-added and upload-again messages now carry the link. There is no WhatsApp sending provider, so WhatsApp is the
  one-tap button for the team.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
1. Admin → Stores → filter Waiting: Shaik Uzair ahmed's shop shows "📄 Open documents" (opens his documents) and
   "📲 Send upload link" (WhatsApp with the message typed; do not press Send unless you mean to).
2. Seller app with `test.seller@1callfix.test` → More: "📄 My documents" near the top.
3. `/partner/join` for the same login: each document has its badge.
4. Tail of `storage/logs/laravel.log`: no new errors.

## Admin settings to do after deploy (owner)
- none
