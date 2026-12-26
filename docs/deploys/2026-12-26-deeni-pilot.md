# Deeni services: 2-week test (2026-12-26)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `7c4d4075` (check on the server) |
| Full test suite | 5624 passed of 5624; known failures: none |
| Composer | no |
| Front-end build (steps 6–7) | no |
| Version | `2026.12.26.2` |

## What's in it
- "Learn Quran" (lady teacher / man teacher, one free trial class) and "Quran khani" as ordinary services, made by
  `deeni:pilot`, switched off. Lady teachers have their own category, so a lady-teacher request is never offered to a man.
- The two trial classes (`Service::FREE_ON_PURPOSE`) are booked at once with no payment step; any other ₹0 service is a
  forgotten price and is never confirmed unpaid; one open free booking per service per customer;
  never through the cart. Offers, coupons and memberships are not touched by this.
- Every service: the answers tapped in the booking form are now saved, and the partner's job page and the admin booking
  page show them with the customer's note. Before accepting, a partner sees the answers only, not the note.

## Step 5 — migrations that must be pending
- none

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
`test.ladyteacher@1callfix.test`, `test.manteacher@1callfix.test` (/provider/login), `test.customer@1callfix.test` (/login).
Customer books "Learn Quran with a Lady Teacher" for tomorrow → "Nothing to pay" → only the lady teacher gets the offer,
with who will learn and what → Accept → address and note show. On live, `test-accounts create` is run after
`deeni:pilot setup`, and `test-accounts disable` BEFORE families are told, or a test teacher receives real requests.

## After deploy (owner)
1. `php artisan deeni:pilot setup --khani=PRICE` (nothing shows to customers yet).
2. Admin → Users & Partners → Add a partner → Service partner: add the teachers. Tick only "Quran Lady Teacher" for a
   lady, only "Deeni Services" for a man. Check ID and the masjid / madrasa reference, then approve.
3. `php artisan deeni:pilot on` shows only the services that have an approved teacher (and a price, for khani).
   `php artisan deeni:pilot` shows teachers and bookings; `php artisan deeni:pilot off` hides everything.
