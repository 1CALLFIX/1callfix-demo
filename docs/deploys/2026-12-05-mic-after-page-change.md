# Release 2026-12-05 (3) — The mic stays after a page change

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `e6db7fd0` |
| Full test suite | run before push (step 1) |
| Composer | composer.lock changed: no |
| Front-end build (steps 6–7) | **yes** (`resources/js/search-bar.js`) |
| Version | `VERSION` file bumped to `2026.12.05.3` |

## What's in it
Found 2026-12-05 while filming the shop's "Add your products" video. The big 🎤 on every add-item form, and the voice-search
mic, showed only when the page was opened fresh. After moving with the partner bottom bar (or any `wire:navigate` link)
Livewire copies the new page's `<html>` attributes over ours, which removed `cf-voice`, so every mic hid and only
"No mic here? Type it instead" was left until a full reload. `search-bar.js` now sets `cf-voice` again after each page
change (`livewire:navigated`). `tests/Feature/CustomerWeb/VoiceSearchTest.php` checks it.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- test.seller on a phone: open the partner app Home, tap **Products** in the bottom bar, then **+ Add a product** →
  the round white 🎤 shows in the purple card (before: only "No mic here? Type it instead").
- Same from Products → **Add many** → the 🎤 shows.
- Customer site: tap a link to another page, then the search box still has its mic.

## Admin settings to do after deploy (owner)
- None.
