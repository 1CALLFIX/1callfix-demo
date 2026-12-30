# 2026-12-30: one-page sign-up from the "+ Add your ..." buttons (VERSION 2026.12.30.10)

Owner 2026-12-30: "we already have the sign-up form right? then again why" / "if it saves time and makes it easy then ok".

| | |
|---|---|
| Live before | `079da142` (2026.12.30.9) |
| Migrations | none |
| composer | no |
| Front-end build | no (no new styles or scripts) |
| New scheduled commands | none |

## What changed
- "+ Add your shop / restaurant / hotel / event", "Offer your service" and "Become a rider" open the sign-up page directly (`/provider/register?as=hotel`), kind and city filled in. The short form on /partners is skipped.
- The team still gets the lead: it is saved (and the Inbox alert sent) as soon as the mobile is verified, source `add_button`. The name is added when it is typed; finishing marks the lead converted. Someone who leaves before verifying the mobile leaves nothing.
- The contact consent wording (Admin → Partner page) is shown under "Send verification code".
- /partners itself is unchanged: header "Join Us", role cards, field associates' links and the waiting lists still use its form. Staff, who cannot join themselves, still land there from the buttons.
- If a kind stops taking sign-ups, an old link goes to its waiting list on /partners.

## Settings after deploy
None.

## Walk-through
- Signed out: Hotels → "Add your hotel" → the sign-up page says "List your hotel", address starts with Nellore, "Choose on the map" works.
- Admin → Partner leads: a sign-up stopped after the code shows with source `add_button`.
