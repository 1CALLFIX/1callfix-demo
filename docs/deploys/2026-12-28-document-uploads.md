# Document uploads and wrong documents (2026-12-28)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `66bbcc95` (check on the server) |
| Full test suite | 5648 of 5650 on the full run; the 2 failures were tests of the old 10 MB limit and the old photo card file, updated and passed on rerun |
| Composer | no |
| Front-end build (steps 6–7) | **yes** (`resources/js/photo-shrink.js`) |
| Version | `2026.12.28.1` |

## What was wrong (seen on live, 27 Dec)
- Photos of 11.9 and 12.4 MB were sent in full and then refused by the 10 MB limit, several times in a row.
- One photo was accepted as ID, address and bank proof; nobody was warned.
- After approval no document could be asked for again; a rejected partner who sent everything again never came back to
  Needs review; riders were not told about a rejected document.

## What's in it
- The phone makes a big photo small before sending it (16 MB to about 0.8 MB). Limit 20 MB, 20 minutes for slow internet.
- Go live: "Take photo" and "Choose file", what each document is in plain words, "Change" until it is approved, clear errors.
- The same photo is refused for a different document (ID and address may share one Aadhaar photo).
- Admin (partners and riders): "Same photo as ..." warning, one-tap reasons, "Ask them to upload again" also after approval,
  "Tell them on WhatsApp". The partner stays approved meanwhile and sees a red line on their home screen.
- A turned-down application: "Tell them on WhatsApp" (with the franchise link when that is the reason). Partner messages ring
  on the main app when the person has no Partner app.
- A rejected partner who sends everything again returns to Needs review.

## Step 5 — migrations that must be pending (exactly this)
- none

## Step 10 — scheduled commands that must be listed
- none new

## Test logins and walk-through
No new app or role. `test.provider@1callfix.test`: Go live, upload a large photo. Admin → Partners → that partner → Submitted Documents.

## After deploy (owner)
- Open the partners who joined on 27 Dec and ask again for any document that is not the right one.
