# "Congrats, you are approved" on WhatsApp + three posts a day by themselves (2026-12-29)

| | |
|---|---|
| Deploys | `main` at the commit that adds this file |
| Live before | `4d498736` |
| Full test suite | 5677 passed of 5677 |
| Composer | no |
| Front-end build (steps 6–7) | no (admin screens use the Tailwind CDN) |
| Version | `2026.12.29.3` |

## What's in it
**Approval message.** After a provider, rider, shop, restaurant, hotel, function hall or event organiser is approved, a green
box shows the "Congrats ..." words with **📲 Send on WhatsApp**: WhatsApp opens to the registered mobile with it typed, and
the person taps Send. No WhatsApp sending service is connected, so the server cannot send it alone. Missed it? The button
stays on shops, hotels, halls and organisers for 14 days, and on a provider's / rider's page. A shop or hotel owner's
documents page says to approve the business next; the message goes when the business is approved. Shops, restaurants, hotels,
halls and organisers also get an app / email alert by itself (they got none before).

**Daily posts** (`App\Services\Marketing\DailyPosts`), **off until switched on**: 9:00 one module, 13:00 one service, 18:30
one shop, for every live city. Made a day ahead by `marketing:posts-due` as normal scheduled posts (edit / skip in Social
posts). Facebook, Instagram, Google as set in "How each place posts", plus an alert in our apps (`app` platform,
`AppAlert`, listed in Notification Center). Only what can be booked: a service with an approved partner, a shop with a product
on sale, a module with something in it. Longest-ago first. The team's own post within 2 hours takes the slot. One alert per
person. With several live cities, they take turns on the shared pages; app alerts go to each city's own people.

Also changed: Notification Center campaigns now open their link when tapped and reach the Partner / Rider app when the person
has no Customer app; a city-wide "Everyone" campaign now includes that city's riders.

## Step 5 — migrations that must be pending (exactly this)
- none

## Step 10 — scheduled commands that must be listed
- none new (`marketing:posts-due` every 5 minutes does it)

## After deploy
- Restart the worker (step 9): app alerts go through the queue.
- Super Admin: Marketing → Social posts → 🔁 Three posts a day → **On**. Look at the posts in the calendar first.

## Test logins and walk-through
Super Admin: Stores → approve a waiting shop → green box → Send on WhatsApp. `test.marketing@1callfix.test`: sees the daily
posts in the calendar, not the switch.
