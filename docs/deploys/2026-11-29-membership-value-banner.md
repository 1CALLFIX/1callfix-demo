# Release 2026-11-29 (4) — Membership value banner, Appliance and Home Service worth ₹500

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `a73e1ed` (2026.11.29.2). This deploy also ships `cc4ea66` (2026.11.29.3, admin sign-in code, see `2026-11-29-admin-two-step.md`): owner 2026-11-29 "Deploy both" |
| Full test suite | passed 5,323 of 5,323 (local, 2026-11-29); known failures only: none |
| Composer | composer.lock changed: **no** |
| Migrations | **1** (data only) |
| Front-end build (steps 6–7) | **yes** (new banner colours) |
| Scheduled commands | none new |
| Version | `VERSION` file bumped to `2026.11.29.4` |

## What's in it (plain words)
Owner 2026-11-29: "on membership we can only see ₹3000 of value but the appliance service ₹500 ... electrical/plumbing/
carpenter ₹500 ... and 5 no visiting charges 5x₹199 is also not considered, these should be highlighted".
- The membership page opens with a green banner: **Worth up to ₹4,995 · You pay only ₹1,999 · You save ₹2,996**, then
  every benefit with its icon and value (2 × AC ₹3,000, Appliance ₹500, Home Service ₹500, 5 free visits 5 × ₹199 =
  ₹995 with "₹149 now, launch offer", Priority: Included). Each benefit card also gets a green "₹500 value" badge.
- The homepage membership chip uses the same total ("Benefits worth up to ₹4,995").
- "Up to", because the free visits only save money when a visit is cancelled with no work done (small print says so).
- Words are Website text, group "Membership page" (English + Telugu).
- **Appliance General Service and Home Service Credit are each worth ₹500 and take at most ₹500 off** (owner chose
  "₹500 is also the limit"): a ₹600 service costs the member ₹100. This applies to existing Prime members too.
  The migration sets ₹500 only where no value is saved; a value an admin already typed is kept.

## Step 5 — migrations that must be pending (exactly these)
- `2026_11_29_100000_prime_silver_service_values`

Rollback count for `migrate:rollback --step=`: `1`

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- /membership page of Prime Silver: green banner, five lines, total, "You save".
- Homepage membership card chip: "Benefits worth up to ₹…".
- TE language: the banner is Telugu.

## Admin settings to do after deploy (owner)
- Cancellation policy → Charges → "Visit & inspection charge — regular price (launch display)" = **199**, so the free
  visits count at 5 × ₹199 (blank = they count at the ₹149 charged now, total ₹4,745).

## Test login / walk-through
No new app or role. Walk-through: open the Prime Silver membership page signed out and signed in (any test customer
from `php artisan test-accounts`), check the banner, switch to TE.
