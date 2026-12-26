# Deeni test: staff can tick the hidden categories (2026-12-26)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `b411e3fd` (check on the server) |
| Full test suite | 5625 passed of 5625; known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | no |
| Version | `2026.12.26.3` |

## What's in it
- Follow-up to `2026-12-26-deeni-pilot.md`. "Add a partner" and the partner's own admin page listed only the categories
  customers can already see, but Deeni stays hidden until a teacher is approved, so the first teacher could not be added.
  Staff now see "Deeni Services" and "Quran Lady Teacher" there while they are hidden (`ServiceCategory::STAFF_FIRST`).
  Customers still see nothing.

## Step 5 — migrations that must be pending
- none

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
As in `2026-12-26-deeni-pilot.md`. Admin → Users & Partners → Add a partner → Service partner: both names are listed.
