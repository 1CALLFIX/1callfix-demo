# Property for sale (land, plots, houses, flats): design

Owner decisions 2026-12-12 (idea from a doctor colleague): brokers sell land without the owner knowing the final
price, and buyers do not know who the real owner is. 1CallFix lists property for sale with the owner's papers checked.

## Owner decisions
- Agents may post, always with an **Agent** badge.
- Houses and flats for sale too, not only land and plots.
- One check is enough: the franchise team **or** HQ (any holder of the permission in scope).
- A **verification fee** is charged. Amounts were left to Claude (below; all are Super Admin settings).

## Claude's decisions (owner said "u only decide")
| Setting | Value | Why |
|---|---|---|
| `propsale.owner_check_fee` | ₹199 launch price | Low enough that owners try it during the pilot |
| `propsale.owner_check_normal_fee` | ₹299, shown crossed out | Regular price after launch |
| `propsale.agent_check_fee` | ₹499 | Agents earn from the sale; owner confirmation needs extra staff work |
| `propsale.franchise_share_percent` | 50 | The franchise does the check; HQ holds the money |
| `propsale.check_valid_days` | 365 | After a year the papers are checked again (new fee) |
| `propsale.listing_days` | 90 | Property sells slowly; renew free while the check is valid |
| `propsale.max_live_owner` | 3 | A real owner rarely sells more; more is a broker sign |
| `propsale.max_live_agent` | 25 | Each one is paid and owner-confirmed |
| `propsale.min_price` / `max_price` | ₹50,000 / ₹50,00,00,000 | Catches typing mistakes |
| `propsale.min_photos` | 3 | Buyers need to see the place |
| `propsale.phone_views_per_day` | 10 | Stops brokers collecting owners' numbers |
| `propsale.reports_to_hide` | 3 | Same as people's posts |
| `propsale.enabled` | off everywhere; turn on zone by zone | Nellore pilot first |

A fee of 0 means the check is free (it still happens). Coupons and discounts never apply to the fee (it is a charge,
not a benefit). The fee is paid online (Razorpay through HQ) or from the wallet, through the existing listing fee
engine. It covers the check of that listing, including any re-checks after "Needs changes". It is **not refunded** if
the papers do not match; the payment screen says so before paying. Any refund the owner wants later is a manual money
action and must use the approval model (not built here).

## What is listed
Kinds (fixed): Farm land, House plot / site, Commercial land, Independent house, Flat / apartment.
Area units: Acres, Cents, Sq yards, Sq ft. House and flat also have bedrooms (chips 1–5+ BHK) and built-up sq ft.
Land has facing (chips) and "Main road facing". Plot also has layout approval (DTCP / AP RERA / Panchayat / Not sure).
Price is the total asking price, with a "Price can be discussed" chip.

## Who posts and how they are checked
- **Owner**: a signed-in person with a verified mobile. They upload one ownership paper (pattadar passbook, 1-B,
  Adangal, sale deed or property tax receipt; EC optional) and the survey / door number. Papers are stored privately
  and seen only by the checking team. The survey number is never public.
- **Agent**: the same, plus the owner's name and mobile (must differ from the agent's own). The owner confirms by
  opening a link the agent shares, signing in with that mobile and tapping "Yes, I allow this agent to sell at ₹X".
  Alternatively the checking team calls the owner and ticks "Owner confirmed by phone call" with a note.
  The owner sees every price the agent sets: a price change on an agent listing waits for the owner's OK before it is
  public. The owner can withdraw permission at any time, which takes the listing down at once.
- **The check** (team, `property_sales.check`): ticks "Name on the papers matches the owner" and "Checked in the
  government record" (Meebhoomi 1-B / Adangal for land; sale deed or tax receipt for houses and flats), optional
  "EC checked", plus the owner confirmation for agent listings. Outcomes: **Verified** (live), **Needs changes**
  (the poster fixes and resends, no new fee), **Refused, papers do not match** (closed for good). The checker can never
  be the poster or the listed owner.

## What buyers see
`/{city}/property-for-sale` and `/{city}/property-for-sale/{slug}` (aliases `/real-estate`, `/plots`,
`/land-for-sale` 301 to it, query kept). Badges: green **Owner ✓** or blue **Agent · owner confirmed ✓**,
**Papers checked ✓ {date}**, and **EC checked** when ticked. Fixed safety line:
"We checked the owner's name against government land records. This is not a legal title guarantee. Before you pay
any advance, get a lawyer to check the papers." Call / WhatsApp the poster (verified buyers only, daily limit, every
reveal logged). No money passes through us between buyer and seller. Report reasons: Not the real owner, Already sold,
Agent posing as owner, Wrong price or details, Other. Like and Share on every photo.

## Out of scope (later stages)
Lawyer title check / survey / registration help as paid services; Telugu words for the new screens (owner reviews
them in a batch); refunds of the fee.
