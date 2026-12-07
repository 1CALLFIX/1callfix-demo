# Release 2026-12-07 (2) — Careers: every job application is emailed to HR

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `d30453e3` |
| Full test suite | passed 5,430 of 5,430 (2026-12-07, --parallel --processes=2); known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | no (the build is unchanged: same `app-BEv7p0fg.css` as live) |
| Version | `VERSION` 2026.12.07.2 |

## What's in it
Owner 2026-12-07: "whenever a job is applied on careers page a mail should be received on hr@1callfix.com".
- Every application on the Careers page (a job, or "any role") sends one email to hr@1callfix.com
  (`App\Notifications\Careers\JobApplicationReceived`, queued, sent by the queue worker through ZeptoMail from
  info@1callfix.com). It has the job, name, tap-to-call mobile, email, city, experience, current work, two-wheeler,
  message, the CV PDF attached, and an "Open Job applications" button. Reply goes to the applicant when they gave
  an email. A repeat application says "(applied again)" in the subject. What the applicant typed is shown as plain
  text (no links). Bots caught by the hidden field send nothing.
- A mail problem never stops the application: it is saved and the applicant sees the thanks screen.
- Admin → Job applications shows "Each new application is emailed to hr@1callfix.com". Super Admin can change the
  address there (setting `careers.hr_email`, audit-logged); other careers managers only see it.

## Step 5 — migrations that must be pending (exactly these)
- none

## Step 9 — worker restart (owner, root)
- Needed: the email is sent by the queue worker.

## Step 10 — scheduled commands that must be listed
- none new (42 as before)

## Browser checks after deploy
- Apply once on https://1callfix.com/careers from a phone (your own number, a small PDF as CV).
  Within a minute hr@1callfix.com gets "New job application: … - <name>" with the CV attached. Check spam the
  first time. Then set that test application to Rejected on Admin → Job applications.
- Admin → Job applications: the blue line shows hr@1callfix.com.
- `storage/logs/laravel.log` and `php artisan queue:failed`: nothing new.

## Admin settings to do after deploy (owner)
- none (hr@1callfix.com is the default). The mailbox hr@1callfix.com must exist and receive mail.
