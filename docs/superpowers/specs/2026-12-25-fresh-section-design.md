# Fresh section: design (2026-12-25)

**Why.** Siraj Mutton Stall asked to join. The owner wants one "Fresh" place for vegetables, fruits, meat, fish and
eggs, "without disturbing the current page", attractive and not crowded, and "everything is controlled by superadmin,
on/off all the fresh section". The owner left the rest to us ("you better decide, go ahead").

**Goals.** A customer finds today's fresh items in two taps; a shop owner adds an item by typing a name and one price;
more shops and cities need no code. **Not goals:** weigh-and-bill (weights and prices are fixed), own riders, cold
storage, subscriptions. **Must not happen:** any change customers can see while Fresh is off; meat among general products.

**Approaches.** (1) Only a category inside Shop: least work, but no door, no daily "fresh" sign, meat mixed with
clothes. (2) A new module with its own cart and riders: doubles everything. (3) **Chosen:** a section over Shop, with the
same seller app, cart, payments and riders, and its own page, door, tabs and rules.

**How it works**
- Super Admin → Shop → Fresh Settings (`FreshSettings`): main switch (off), shops can join (off), one switch per tab,
  Home card, "wait for a fruit or vegetable shop before showing on Home", FSSAI needed, minutes to report a problem.
  All but "shops can join" can be set for everyone, one franchise or one zone.
- Main switch off: no door, card or page, and shops of the two fresh kinds are hidden everywhere (shop pages, search,
  API) and cannot take orders. One gate does this: `Fresh::gate()` inside `Store::scopeSellable()`.
- Kinds of shop: `meat` (Meat, chicken & fish) and `produce` (Fruits & vegetables).
- Categories: `marketplace_categories.fresh_tab` marks the five tabs' categories. Meat and Fish only for `meat` shops.
- Adding an item: name, tab, weights or pieces, one price for 1 kg (or 1 piece). The price of each pack is worked out,
  again whenever that one price changes (`Fresh::reprice()`), because fresh prices change daily.
- "Fresh today" is a tap on the seller's home (`stores.fresh_on`), gone when the shop closes or the day ends.
- `stores.is_halal` is the shop's own word and is shown as such.
- A problem with a fresh order is reported within minutes, not days; nothing is sent back; the refund still goes
  through the manual money approval model. The shop is paid after that window.
- Benefits, cash and referral rules are the shop's own, unchanged.

**Left to the builder:** layout details inside the approved screenshots.
