# Release 2026-12-25 (3) — Add a partner and fill in for them

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | expected `39b8e95a` |
| Full test suite | 5600 passed / 0 failed of 5600 (2026-12-25) |
| Composer | no change in this release |
| Front-end build (steps 6–7) | no (no new styles; checked against the current build's CSS) |
| Version | `2026.12.25.3` |

## What's in it
- Owner 2026-12-25: partners send their details on WhatsApp; the team and franchises fill them in; the owner signs in later from
  their own mobile. Admin → Users & Partners → **Add a partner**: shop, restaurant, hotel, function hall, house, vehicle, event
  organiser, service partner.
- **Fill in details** opens the partner's own screens (items, menu, rooms, halls, photos ...). Staff stay signed in as themselves
  and the activity log names them. Orders, bookings, earnings, bank accounts and payouts stay closed.
- **Address & mobile**: address, map pin (paste a location or tap the map), owner's name and mobile. The mobile can be changed only
  until the owner has signed in with a code.
- Each person reaches only their own area. A partner with a business outside that area, and any team member's account, is refused.
- New businesses wait for documents and approval as before.

## Step 5 — migrations that must be pending (exactly these)
- `2026_12_25_300000_partners_fill_details_permission` (given to Super Admin, country / city / zone admin, franchise owner)

Rollback count for `migrate:rollback --step=`: `1`

## Step 10 — scheduled commands that must be listed
- none new

## Test login and walk-through
- `test.franchise@1callfix.test` → Add a partner → add a hotel → fill in → Done → Address & mobile.

## Admin settings to do after deploy (owner)
- The switch is at the top of the "Add a partner" page (on by default). Who may do it: Roles & Permissions →
  "Add a partner and fill in their details for them".
