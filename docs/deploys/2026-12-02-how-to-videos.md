# Release 2026-12-02 (2) — how-to videos

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `346e0485` (2026.12.02.1, documents easy to find) |
| Full test suite | passed 5,358 of 5,358 (local, 2026-12-02, `paratest --processes=2`; 7 new in `tests/Feature/Partners/HelpVideosTest.php`); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **1**: `2026_12_02_100000_create_help_videos_table` (new table, nothing existing changes) |
| Front-end build (steps 6–7) | **yes** (new style classes; built `app-*.css` differs from live `app-BbQ1EQBn.css`) |
| Scheduled commands | none new |
| Version | `VERSION` bumped to `2026.12.02.2` |

## What's in it (plain words)
Owner 2026-12-02: "the video will be a youtube video linked to our video section, with this the app will be lighter",
videos for customers, partners and riders on every topic.
- **Admin → Website & Pages → How-to videos:** tabs Customers / Partners / Riders; tap a topic, paste a YouTube link
  (any form, Shorts too), a title, English or Telugu. Edit, order, switch off, delete (it stays on YouTube). Logged.
- **Light:** only YouTube's small picture (about 10 KB, lazy) until someone taps ▶; then YouTube's player
  (youtube-nocookie). Nothing is stored on our server.
- **Customers:** `/videos` (tabs for customers, partners, riders; Share button), "How-to videos" in the menu and on the
  Help centre, both only once a customer video exists.
- **Partners and riders:** "🎬 How-to videos" in More (seller, service partner, rider) and on the hotel, events and
  rentals homes, opening `/partner/videos` inside their own app; "▶ Watch how" on Go live (join / documents topic).
- Topic names are Website text (group "How-to videos page"), English + Telugu.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_02_100000_create_help_videos_table`

Rollback count for `migrate:rollback --step=`: `1`

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
1. Admin → Website & Pages → How-to videos opens, three tabs, (0) each.
2. `/videos` shows "Videos are coming soon." for each tab; the site menu has no "How-to videos" yet.
3. Tail of `storage/logs/laravel.log`: no new errors.

## Admin settings to do after deploy (owner)
- Upload the four videos in `How-to videos 2026-12-02` to YouTube (Unlisted is fine) and add each in Admin → How-to
  videos → Partners: "Upload your documents" (English, Telugu), "Sell on 1CallFix" (English, Telugu).
