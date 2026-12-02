# Release 2026-12-02 (3) — how-to videos page at /how-to-videos

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `c1303a6a` (2026.12.02.2, how-to videos) |
| Full test suite | passed 5,360 of 5,360 (local, 2026-12-02, `paratest --processes=2`); known failures only: none; 2 new tests (`HelpVideosTest` address + search, `Seo/PublicFoldersDoNotHidePagesTest`) |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **yes** (YouTube link styles; built `app-*.css` differs from live `app-DMs2qv8C.css`) |
| Scheduled commands | none new |
| Version | `VERSION` bumped to `2026.12.02.3` |

## Why
After 2026.12.02.2, `https://1callfix.com/videos` gave 404: `public/videos/` is a real folder (the Shorts ending clips,
`ShortVideoPrompt::ENDINGS`), and the web server serves a folder before Laravel sees the address.

## What's in it (plain words)
- The page is now **`/how-to-videos`** (route name unchanged, so every link follows). `public/.htaccess` sends
  `/videos` and `/videos/` there (301); the clips at `/videos/shorts-ending-*.mp4` are untouched.
- Owner 2026-12-02: videos stay on YouTube (light, easy to share, social channels). They **play inside the app**
  (tap ▶), and each has a small "Open in YouTube ↗" link to like, subscribe or share.
- Search: the page is indexed and in the sitemap only once a video exists; each video is described to Google as a
  VideoObject (title, picture, date, YouTube link) so it can show in video results.
- Fix: adding, changing or deleting a video now refreshes the ready-made public pages (menu and Help centre links
  show at once) and the sitemap.
- Guard test: no page address may start with the name of a folder in `public/`.

## Step 5 — migrations that must be pending
- none

## Browser checks after deploy
1. `curl -sI https://1callfix.com/videos` → 301 to `/how-to-videos`; `/how-to-videos` → 200 ("Videos are coming soon.").
2. `/videos/shorts-ending-en.mp4` still 200.
3. Tail of `storage/logs/laravel.log`: no new errors.

## Admin settings to do after deploy (owner)
- Upload the four videos to YouTube and add them in Admin → Website & Pages → How-to videos (as in release 2).
