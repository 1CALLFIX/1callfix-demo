# 2026-12-30: map at partner sign-up and for the shop pin (VERSION 2026.12.30.8)

Owner 2026-12-30: "it's necessary so that it will be easy to quick signups".

| | |
|---|---|
| Live before | `263895e9` |
| Migrations | none |
| composer | no |
| Front-end build | YES (`resources/js/place-picker.js`) |
| New scheduled commands | none |

## What changed
- Partner sign-up (every kind, also when a field associate adds someone): "Choose on the map" beside "Use my current location". Either one fills the address box when it is empty; typed words are never replaced. Typing the address alone still works.
- Seller app → Shop: "Choose on the map" for the pin riders use. A changed pin is still checked by 1CallFix first.

## Walk-through
- /partner/register: verify a mobile, then pick the place on the map; the address fills in.
- `test.seller@1callfix.test`: Shop → Where riders collect orders → Choose on the map → Save.
