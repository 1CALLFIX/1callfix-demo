# Property for Sale Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Owners and badged agents list land, plots, houses and flats for sale; a paid papers check by the franchise or HQ puts each listing live with an "Owner ✓" / "Agent · owner confirmed ✓" badge.

**Architecture:** A new `PropertySale` model on the same pattern as `RentalItem` (people's posts): customer-account editor, franchise-scoped team queue, public city pages, phone reveal, reports. The check fee is a new `listing_type` (`property_sale`, kind `check`) on the existing `ListingFeeService` engine, routed from `markPaid` the way `PostPackService` is. Settings are a new `PropertySaleSettings` registry (zone → franchise → city → country cascade) with its own admin page.

**Tech Stack:** Laravel 11, Livewire 3, Blade + Tailwind, PHPUnit feature tests (`RefreshDatabase`, `Tests\Feature\Support\LiveCity`).

**Spec:** `docs/superpowers/specs/2026-12-12-property-for-sale-design.md`

## Global Constraints
- Branch `feature/property-for-sale` from `main`. Do not touch the uncommitted `composer.json` / `composer.lock` on `feature/voice-add`.
- Off by default: `propsale.enabled` = `0`; nothing public, no posting, until it is on for the zone.
- Every number is a `PropertySaleSettings` key with the default from the spec table; nothing hard-coded.
- No coupon, discount, wallet credit or referral balance ever reduces the check fee (it is a charge). Fee money goes to the HQ gateway or one wallet debit; `franchise_share` is stored on the fee row.
- Ownership papers are stored on the `local` disk (private), never `public`; served only through a permission-checked admin route.
- `survey_number` and `owner_phone` never appear in any public view, JSON, sitemap or share text.
- Ease-of-use rule: numbered coloured steps, chips instead of typing, "Use my current location", `FillsByVoice`, 44 px buttons, sticky Save bar on phones.
- Public pages get `<x-customer.item-actions :item="'propsale:'.$id" …/>` on photos; account pages go on `ShareButtonTest`'s PRIVATE list.
- Clean slugs, `-2`, `-3` only on clashes; slugs never change once public (title edits keep the slug after approval).
- Words in `App\Support\SiteText` under `propsale.*` (English; Telugu later).
- Run the suite locally with `--processes=2`.

## Review Focus
1. A broker posts as "Owner" again and again: the `max_live_owner` limit counts per account, and the queue shows "This person has N other property posts" so the checker notices.
2. An agent enters their own mobile as the owner's: refused at save ("The owner's mobile must be different from yours").
3. An agent changes the price after the owner confirmed: the public price stays the old one until the owner taps OK.
4. Two payments for the same check (double tap, wallet + webhook): only one fee turns paid; a second start is refused while one is paid or pending online for that listing.
5. Someone guesses a document URL or reads the public JSON / HTML: no paper path, survey number or owner phone is reachable without `property_sales.check`.

Each line has its test in the owning task (marked **RF1–RF5**).

---

### Task 1: Tables, model, settings, switch and permission

**Files:**
- Create: `database/migrations/2026_12_12_100000_create_property_sales_tables.php`
- Create: `database/migrations/2026_12_12_100100_property_sales_permission.php`
- Create: `app/Models/PropertySale.php`, `app/Models/PropertySaleDocument.php`, `app/Models/PropertySaleContactView.php`, `app/Models/PropertySaleReport.php`
- Create: `app/Support/PropertySaleSettings.php`
- Modify: `app/Support/Seo/CityModules.php` (LIVE_SEGMENTS + ALIAS_SEGMENTS)
- Test: `tests/Feature/PropertySales/PropertySaleModelTest.php`

**Interfaces:**
- Produces:
  - Table `property_sales`: `id, user_id, franchise_id, zone_id, posted_by ('owner'|'agent'), kind, title, slug (unique), area_value decimal(12,2), area_unit, price decimal(14,2), pending_price decimal(14,2) null, negotiable bool, bedrooms tinyint null, built_up_sqft int null, facing null, road_facing bool, layout_approval null, about text null, landmark null, lat/lng decimal(10,7) null, cover_image null, photos json null, survey_number null, owner_name null, owner_phone null, owner_user_id null, owner_confirm_token (unique) null, owner_confirmed_at null, owner_confirmed_via ('link'|'call') null, owner_withdrew_at null, status ('draft'|'in_review'|'approved'|'rejected'|'refused'), rejection_reason null, submitted_at, checked_at, checked_by, check_expires_at, check_name_ok bool, check_record_ok bool, check_ec_ok bool, check_note text null, is_active bool, is_featured bool, featured_until, expires_at, sold_at, open_reports int, hidden_for_reports_at, timestamps`.
  - `property_sale_documents (id, property_sale_id, kind, path, timestamps)`; `property_sale_contact_views (id, property_sale_id, customer_id, timestamps, unique pair)`; `property_sale_reports (id, property_sale_id, user_id, reason, note, status 'open'|'dismissed'|'upheld', timestamps, unique pair)`.
  - `PropertySale` constants: `KINDS = ['farm_land' => 'Farm land', 'plot' => 'House plot / site', 'commercial' => 'Commercial land', 'house' => 'Independent house', 'flat' => 'Flat / apartment']`, `UNITS = ['acres' => 'Acres', 'cents' => 'Cents', 'sq_yards' => 'Sq yards', 'sq_ft' => 'Sq ft']`, `LAYOUTS = ['dtcp' => 'DTCP approved', 'rera' => 'AP RERA', 'panchayat' => 'Panchayat', 'not_sure' => 'Not sure']`, `DOC_KINDS = ['passbook' => 'Pattadar passbook', 'one_b' => '1-B', 'adangal' => 'Adangal', 'sale_deed' => 'Sale deed', 'tax_receipt' => 'Property tax receipt', 'ec' => 'Encumbrance certificate (EC)', 'other' => 'Other paper']`, `STATUS_LABELS` (draft Draft, in_review Waiting for check, approved Verified, rejected Needs changes, refused Refused).
  - `PropertySale` methods: `isAgent(): bool`, `isBuilding(): bool` (house|flat), `isEditable(): bool` (draft|rejected), `isLive(): bool` (approved, active, not sold, not withdrawn, not hidden, `expires_at` and `check_expires_at` future), `ownerConfirmed(): bool` (owner listing → true; agent → `owner_confirmed_at` set and not withdrawn), `countsTowardLimit(): bool`, `scope(): array` (same shape as `RentalItem::scope()`), `static makeTitle(string $kind, float $area, string $unit, ?int $bedrooms, ?string $areaName): string`, `static uniqueSlug(string $title, ?int $ignoreId = null): string`, `static phoneKey(?string $phone): string` (digits only, last 10), `coverUrl()`, `photoUrls()`, relations `user, owner (owner_user_id), franchise, zone, documents, reports`. `$hidden` includes `survey_number, owner_phone, owner_confirm_token`.
  - `PropertySaleSettings extends MarketplaceSettings` with `REGISTRY` keys from the spec table plus `propsale.enabled` (type bool, default `0`), `propsale.banned` (text, default empty). Group names: `Property for sale · Switch`, `· Fees`, `· Limits`.
  - `CityModules::LIVE_SEGMENTS[] = 'property-for-sale'`; `ALIAS_SEGMENTS += ['real-estate' => 'property-for-sale', 'plots' => 'property-for-sale', 'land-for-sale' => 'property-for-sale']`.
  - Permission `property_sales.check`, given to Super Admin and every role that holds `rental_items.manage` (copy `2026_11_18_120100_rental_items_permission.php`).

- [ ] **Step 1: Write the failing tests** in `PropertySaleModelTest`:
  - `test_titles_read_naturally`: `makeTitle('farm_land', 2, 'acres', null, 'Kovur')` = `'2 acres farm land for sale in Kovur'`; `makeTitle('flat', 1200, 'sq_ft', 3, 'Magunta Layout')` = `'3 BHK flat for sale in Magunta Layout'`; `makeTitle('plot', 200, 'sq_yards', null, null)` = `'200 sq yards house plot for sale'`; `makeTitle('house', 150, 'sq_yards', 2, 'Kovur')` = `'2 BHK independent house for sale in Kovur'`.
  - `test_slug_gets_number_only_on_clash`: second identical title gives `…-2`.
  - `test_live_needs_valid_check_and_listing_period`: approved+active with `check_expires_at` past → `isLive()` false; with `owner_withdrew_at` set → false.
  - `test_private_fields_never_serialise` (**RF5**): `toArray()` has no `survey_number`, `owner_phone`, `owner_confirm_token`.
  - `test_switch_is_off_by_default`: `PropertySaleSettings::on('propsale.enabled', $zoneScope)` false.
  - `test_phone_key`: `phoneKey('+91 98480 12345')` = `'9848012345'`.
- [ ] **Step 2: Run** `php artisan test --filter=PropertySaleModelTest` → FAIL (class not found).
- [ ] **Step 3: Implement** the migrations, models, settings and CityModules change above.
- [ ] **Step 4: Run** the same filter → PASS; also `--filter=CityModules` → PASS (reserved-slug tests still green).
- [ ] **Step 5: Commit** `feat(property-sale): tables, model, settings and switch (off by default)`.

### Task 2: Posting rules (save, documents, limits, agent owner details)

**Files:**
- Create: `app/Services/PropertySales/PropertySaleService.php`
- Test: `tests/Feature/PropertySales/PropertySalePostingTest.php`

**Interfaces:**
- Consumes: Task 1 model and settings.
- Produces:
  - `PropertySaleService::onIn(array $scope): bool` (`propsale.enabled` for the scope).
  - `static postingZones(): Collection<Zone>` (active franchise zones with the switch on).
  - `static cannotPostReason(User $u, array $scope, string $postedBy, ?int $exceptId = null): ?string` — verified phone, active account, live count < `max_live_owner` / `max_live_agent`.
  - `save(User $poster, ?PropertySale $sale, array $fields): array{0: PropertySale, 1: bool}` — same contract as `RentalItemService::save`: `posted_by` fixed at creation; approved listing: `negotiable`, `about` change at once; `price` changes at once for an owner listing, but for an agent listing goes to `pending_price` and notifies the owner (Task 4); any other change sends it back to `in_review` (check fields kept, the team re-checks without a new fee). Agent: `owner_name` and `owner_phone` required, `phoneKey(owner_phone) !== phoneKey(poster->phone)`; a new or changed `owner_phone` clears `owner_confirmed_at` and makes a fresh 40-char `owner_confirm_token`.
  - `addDocument(User $poster, PropertySale $sale, UploadedFile $file, string $kind): PropertySaleDocument` — stores under `property-sales/{id}/` on the `local` disk, jpg/png/pdf, max 8 MB, max 6 per listing.
  - `static readyReason(PropertySale $sale): ?string` — what is still missing before paying: price within range, `min_photos` photos + cover, a zone, at least one non-EC document, `survey_number`, bedrooms for house/flat, banned word.
  - `markSold(User $poster, PropertySale $sale)`, `setAvailable(User $poster, PropertySale $sale, bool $on)`, `renew(User $poster, PropertySale $sale)` (free; refused when `check_expires_at` past: "Your papers check is over a year old. Send it for a new check.").

- [ ] **Step 1: Write the failing tests:**
  - `test_needs_verified_phone_and_switch_on`.
  - `test_owner_limit_is_three_and_agent_limit_is_twenty_five`.
  - `test_agent_cannot_give_own_number_as_owner` (**RF2**): save throws with `"The owner's mobile must be different from yours."`.
  - `test_agent_price_change_waits_for_owner` (**RF3**): approved agent listing, save price 4500000 → `price` unchanged, `pending_price` = 4500000, status still approved.
  - `test_owner_price_change_is_at_once`.
  - `test_changing_owner_phone_resets_confirmation`.
  - `test_documents_go_to_private_disk` (**RF5**): `Storage::fake('local'); Storage::fake('public')`; after `addDocument`, file exists on `local`, `public` is empty.
  - `test_ready_reason_lists_what_is_missing`: no documents → `'Please add a photo of one ownership paper.'`.
  - `test_renew_refused_after_check_expires`.
- [ ] **Step 2: Run** `php artisan test --filter=PropertySalePostingTest` → FAIL.
- [ ] **Step 3: Implement** `PropertySaleService` with the signatures above.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(property-sale): posting rules, private papers, agent owner details`.

### Task 3: The check fee

**Files:**
- Create: `app/Services/PropertySales/CheckFeeService.php`
- Modify: `app/Services/Homes/ListingFeeService.php` (`markPaid`: route `listing_type === CheckFeeService::TYPE` to `CheckFeeService::activate`, like the PostPackService branch)
- Test: `tests/Feature/PropertySales/CheckFeeTest.php`

**Interfaces:**
- Consumes: `PropertySaleService::readyReason`, `ListingFeeService::markPaid/handleCaptured`.
- Produces:
  - `CheckFeeService::TYPE = 'property_sale'`, kind `'check'`.
  - `static price(PropertySale $s): int` (owner fee or agent fee); `static normalPrice(PropertySale $s): ?int` (owner normal fee if higher, else null).
  - `static alreadyPaid(PropertySale $s): bool` — a paid `check` fee exists after the listing's last refusal/expiry (i.e. `paid_at` > `check_expires_at` of a previous check, or no previous check).
  - `submit(User $poster, PropertySale $s): PropertySale` — for an already-paid listing (resend after Needs changes) or a free fee: status `in_review`, `submitted_at` now. Throws `readyReason`.
  - `payFromWallet(User $poster, PropertySale $s): ListingFee`, `startOnline(User $poster, PropertySale $s): array` (Razorpay order) — copy `PostPackService` structure; `franchise_share` from `propsale.franchise_share_percent`; refuse when `alreadyPaid` or an online fee for it is `pending` and younger than 30 minutes (**RF4**).
  - `activate(ListingFee $fee): void` — calls `submit` logic (status `in_review`).

- [ ] **Step 1: Write the failing tests:**
  - `test_owner_pays_launch_price_and_goes_to_check`: wallet 500, `payFromWallet` → fee amount 199, franchise_share 99.50, status `in_review`, wallet 301.
  - `test_agent_pays_agent_price`: 499.
  - `test_free_check_when_fee_is_zero`: setting 0 → `submit` puts it in review, no fee row.
  - `test_webhook_activates_once_for_exact_amount`: `handleCaptured(order, pay, 19900)` → in_review; again → `already_processed`; wrong paise → `amount_mismatch`, still draft.
  - `test_second_payment_refused` (**RF4**): after a paid fee, `payFromWallet` throws `'This listing is already paid for its check.'`; with a pending online fee 5 min old, `startOnline` throws.
  - `test_resend_after_needs_changes_is_free`: rejected listing with paid fee → `submit` works, no new fee.
  - `test_no_coupon_or_referral_balance_applies`: `payFromWallet` debits the full fee; `CheckFeeService` has no discount parameter (assert the fee amount equals `price()` even when the user has a referral balance).
  - `test_not_ready_cannot_pay`: missing documents → throws the `readyReason` message, no fee row.
- [ ] **Step 2: Run** `--filter=CheckFeeTest` → FAIL.
- [ ] **Step 3: Implement** `CheckFeeService` and the `markPaid` branch.
- [ ] **Step 4: Run** `--filter='CheckFeeTest|ListingFeeTest|PostPacksTest'` → PASS.
- [ ] **Step 5: Commit** `feat(property-sale): paid papers check through the listing fee engine`.

### Task 4: Owner confirmation for agent listings

**Files:**
- Create: `app/Livewire/Customer/Account/PropertyConfirm.php` + `resources/views/livewire/customer/account/property-confirm.blade.php`
- Create: `app/Livewire/Customer/Account/PropertiesForMe.php` + view (owner's list: listings agents post for them, Withdraw, OK new price)
- Create: `app/Notifications/PropertySaleOwnerNotice.php` (database channel + the push channel `RentalReservationStatusNotification` uses)
- Modify: `app/Services/PropertySales/PropertySaleService.php`
- Modify: `routes/web.php` (auth group): `/account/property-confirm/{token}` → `customer.property-confirm`, `/account/my-property-agents` → `customer.properties-for-me`
- Test: `tests/Feature/PropertySales/OwnerConfirmTest.php`

**Interfaces:**
- Produces on `PropertySaleService`:
  - `ownerConfirm(User $owner, PropertySale $s): PropertySale` — `phoneKey($owner->phone) === phoneKey($s->owner_phone)` and phone verified, else throws `'Please sign in with the mobile number the agent gave: ending {last 4}.'`; sets `owner_user_id`, `owner_confirmed_at`, `owner_confirmed_via = 'link'`.
  - `ownerDeny(User $owner, PropertySale $s): PropertySale` — status `refused`, `rejection_reason = 'The owner said they did not allow this agent.'`, logged.
  - `ownerWithdraw(User $owner, PropertySale $s): PropertySale` — `owner_withdrew_at` now, `is_active` false; agent notified.
  - `ownerApprovePrice(User $owner, PropertySale $s): PropertySale` — `price = pending_price`, `pending_price = null`. `ownerRejectPrice` clears `pending_price`.
  - `confirmByCall(User $checker, PropertySale $s, string $note): PropertySale` — `owner_confirmed_via = 'call'`, note ≥ 10 chars, used from Task 5.
  - `static confirmLink(PropertySale $s): string` — `route('customer.property-confirm', $s->owner_confirm_token)`.

- [ ] **Step 1: Write the failing tests:**
  - `test_owner_with_matching_phone_confirms`.
  - `test_other_phone_cannot_confirm`: message ends with the last four digits only.
  - `test_owner_denies_and_listing_is_refused`.
  - `test_withdraw_takes_listing_down_at_once`: `isLive()` false, agent has a `PropertySaleOwnerNotice`.
  - `test_owner_ok_moves_pending_price`: `ownerApprovePrice` → `price` = old `pending_price`, `pending_price` null; `ownerRejectPrice` → `price` unchanged, `pending_price` null. (The public-page side of RF3 is tested in Task 6.)
  - `test_confirm_page_shows_price_and_agent_name`: GET the token route signed in as owner → sees `₹45,00,000` and agent name; never shows `survey_number`.
- [ ] **Step 2: Run** `--filter=OwnerConfirmTest` → FAIL.
- [ ] **Step 3: Implement** the service methods, the two account screens (one main button each: big green "Yes, I allow this agent", outline "No, I did not allow this"), routes and notification (sent on: price change request, listing verified, marked sold, owner withdraw → agent).
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(property-sale): owner confirms the agent and every price`.

### Task 5: Team check queue (franchise or HQ)

**Files:**
- Create: `app/Livewire/PropertySales/Manage.php` + `resources/views/livewire/property-sales/manage.blade.php`
- Create: `app/Livewire/PropertySales/Settings.php` (extends `App\Livewire\MarketplaceOrders\Settings`, `registry()` returns `PropertySaleSettings::class`)
- Create: `app/Http/Controllers/Admin/PropertySaleDocumentController.php` (streams a document after permission + scope check)
- Modify: `routes/admin.php` (`/property-for-sale` → `admin.property-sales.index`, `/property-for-sale-settings` → `admin.property-sales.settings`, `/property-for-sale/documents/{document}` → `admin.property-sales.document`)
- Modify: `app/Support/AdminNav.php` (entry after "People's posts", icon `home`, permission `property_sales.check`)
- Modify: `app/Services/PropertySales/PropertySaleService.php`
- Test: `tests/Feature/PropertySales/CheckQueueTest.php`

**Interfaces:**
- Produces on `PropertySaleService`:
  - `verify(User $checker, PropertySale $s, array $ticks, string $note): PropertySale` — `$ticks` keys `name_ok, record_ok, ec_ok, owner_called`; requires `name_ok` and `record_ok`; agent listing requires `ownerConfirmed()` or `owner_called` (then calls `confirmByCall`); refuses when `$checker->id` is `user_id` or `owner_user_id`, or `phoneKey($checker->phone)` equals the poster's or `owner_phone` ("You cannot check your own listing."). Sets `status approved, checked_at, checked_by, check_expires_at = now + check_valid_days, is_active true, expires_at = now + listing_days`, the tick columns and `check_note`. Notifies poster (and owner).
  - `sendBack(User $checker, PropertySale $s, string $reason): PropertySale` (status `rejected`, reason ≥ 5 chars, notify).
  - `refuse(User $checker, PropertySale $s, string $reason): PropertySale` (status `refused`, final, no refund, notify).
  - `report / dismissReports / upholdReports` — same rules as `RentalItemService`, threshold `propsale.reports_to_hide`.
  - `static otherPostsBy(PropertySale $s): int` — the poster's other non-draft property listings (**RF1**).
- Queue: tabs `Waiting for check`, `Reported`, `Verified`, `Needs changes`, `Refused`, `All`; row scope through `AuthorizationService::scopeQuery` with `property_sales.check` and the same COLUMNS as `RentalItems\Manage`. Detail shows photos, documents (links to the document route), survey number, owner name/phone, "Open Meebhoomi" and "Open IGRS EC" links (`https://meebhoomi.ap.gov.in`, `https://registration.ap.gov.in`), a yellow banner "This person has N other property posts" when N > 0, the tick boxes and three buttons (Verify green, Needs changes amber, Refuse red with reason).

- [ ] **Step 1: Write the failing tests:**
  - `test_franchise_team_sees_only_its_zone`; `test_hq_role_sees_all`.
  - `test_verify_needs_name_and_record_ticks`.
  - `test_agent_listing_needs_owner_confirmation_or_call`.
  - `test_checker_cannot_check_own_listing` (by user id and by phone).
  - `test_verify_sets_check_and_listing_periods`: `check_expires_at` ≈ now+365d, `expires_at` ≈ now+90d.
  - `test_refuse_is_final`: `save` on a refused listing throws.
  - `test_broker_warning_shows_other_posts` (**RF1**): poster with 2 other listings → queue detail shows `This person has 2 other property posts`.
  - `test_documents_need_permission` (**RF5**): customer GET document route → 403; team outside scope → 404; team in scope → 200.
  - `test_settings_page_saves_fee`.
- [ ] **Step 2: Run** `--filter=CheckQueueTest` → FAIL.
- [ ] **Step 3: Implement** service methods, queue, document controller, settings page, routes, nav.
- [ ] **Step 4: Run** → PASS; also `--filter=AdminNav` → PASS.
- [ ] **Step 5: Commit** `feat(property-sale): franchise / HQ papers check queue`.

### Task 6: Public pages, contact, report, share, sitemap

**Files:**
- Create: `app/Livewire/Customer/PropertySales/Home.php`, `Show.php`, `Contact.php` + views under `resources/views/livewire/customer/property-sales/`
- Modify: `routes/web.php` (public: `/{city}/property-for-sale` → `customer.propsale.home`, `/{city}/property-for-sale/{slug}` → `customer.propsale.show`, both `page.cache`; the three alias segments 301 to it keeping the query string, like the `customer.secondhand.used` route)
- Modify: `app/Http/Controllers/Customer/SitemapController.php` (live listings)
- Modify: `app/Livewire/Customer/Catalog/CityHub.php` + its view (a "Property for sale" tile when on in the city)
- Modify: `app/Support/SiteText.php` (`propsale.*` words, including `propsale.disclaimer` with the spec's exact text)
- Modify: `app/Services/PropertySales/PropertySaleService.php`
- Test: `tests/Feature/PropertySales/PropertySalePagesTest.php`

**Interfaces:**
- Produces on `PropertySaleService`: `static publicIn(City $city, bool $withSold = false)` (approved, live, zone switch on, test accounts hidden by the shop rule, as `RentalItemService::publicIn`); `static phoneAccess(User $buyer, PropertySale $s): string` ('ok'|'limit'); `revealPhone(User $buyer, PropertySale $s): string` (the poster's phone; agent listing → agent's phone; logs `PropertySaleContactView`).
- Home: kind chips, price range chips (Under ₹25 lakh, ₹25–50 lakh, ₹50 lakh–1 crore, Above ₹1 crore), Owner only / All chip, Featured first.
- Show: photos with `<x-customer.item-actions :item="'propsale:'.$s->id" :title="$s->title" :image="$s->coverUrl()" />`, badges (green "Owner ✓" or blue "Agent · owner confirmed ✓", "Papers checked ✓ {j M Y}", "EC checked"), facts grid, disclaimer box, Call / WhatsApp (sign-in → reveal), Report (reasons from the spec), sold page stays up saying "Sold".

- [ ] **Step 1: Write the failing tests:**
  - `test_404_while_switch_off`; `test_lists_only_live_listings_of_the_city`.
  - `test_aliases_redirect_with_query` : `/nellore/plots?utm_source=x` → 301 `/nellore/property-for-sale?utm_source=x`.
  - `test_badges`: owner listing shows `Owner ✓`; agent listing shows `Agent · owner confirmed ✓`, never `Owner ✓`.
  - `test_disclaimer_shown`: page contains `This is not a legal title guarantee.`
  - `test_private_details_never_on_public_page` (**RF5**): page HTML and sitemap contain neither `survey_number` value nor `owner_phone` nor `property-sales/` document path.
  - `test_pending_price_not_public_until_owner_ok` (**RF3**, moved from Task 4).
  - `test_phone_reveal_limit_and_log`; `test_agent_listing_reveals_agent_phone_not_owner`.
  - `test_reports_hide_after_three`.
  - Add both public routes to `tests/Feature/CustomerWeb/ShareButtonTest.php` coverage (it fails for public pages without Share) and run it.
- [ ] **Step 2: Run** `--filter='PropertySalePagesTest|ShareButtonTest|Sitemap'` → FAIL.
- [ ] **Step 3: Implement** pages, routes, sitemap, hub tile, words.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(property-sale): public city pages with verified badges`.

### Task 7: Account screens (post, pay, manage)

**Files:**
- Create: `app/Livewire/Customer/Account/PropertySales.php` (my listings) + `PropertySaleEditor.php` + views under `resources/views/livewire/customer/account/`
- Modify: `routes/web.php` (auth: `/account/sell-property` → `customer.property-sales`, `/new` → `.create`, `/{sale}` → `.edit`)
- Modify: `resources/views/customer/account.blade.php` (tile "Sell land or a house" with its own colour and icon)
- Modify: `tests/Feature/CustomerWeb/ShareButtonTest.php` (PRIVATE list: the account routes above and the two Task 4 routes)
- Test: `tests/Feature/PropertySales/PropertySaleAccountTest.php`

**Interfaces:**
- Consumes: `PropertySaleService::save/addDocument/readyReason/markSold/setAvailable/renew/confirmLink`, `CheckFeeService::price/normalPrice/payFromWallet/startOnline/submit`.
- Editor: first tap "I am the owner" / "I am an agent" (locked after save). Numbered coloured steps: ① Photos ② What it is (kind chips; units chips; BHK chips for house/flat; facing / road / layout chips for land) ③ Price (+ "Price can be discussed") ④ Where (zone, landmark, "Use my current location") ⑤ Papers (document kind chips + upload, survey / door number; agent: owner's name and mobile) ⑥ Pay for the check (₹199 with ₹299 crossed out, or ₹499 for agents; "The fee pays for checking your papers. It is not returned if the papers do not match."; Pay online / Pay from wallet). Sticky Save bar. `use FillsByVoice`. Agent listings show the owner link with a WhatsApp share button ("Please confirm my listing of your property: {link}").
- List: status badges in colour, Renew, Mark as sold, Not available now, pending-price note "Waiting for the owner's OK".

- [ ] **Step 1: Write the failing tests:**
  - `test_owner_posts_and_pays_from_wallet` (Livewire: fill steps, upload `UploadedFile::fake()->image()`, `payFromWallet` → status `in_review`).
  - `test_agent_sees_owner_link_after_save`.
  - `test_role_choice_locked_after_save`.
  - `test_fee_text_says_not_returned`.
  - `test_mark_sold_keeps_page_up`.
  - `ShareButtonTest` passes with the new PRIVATE entries.
- [ ] **Step 2: Run** `--filter='PropertySaleAccountTest|ShareButtonTest'` → FAIL.
- [ ] **Step 3: Implement** screens, routes, account tile.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(property-sale): post, pay and manage from the account`.

### Task 8: Daily tidy, test logins, release note

**Files:**
- Modify: `app/Console/Commands/HomesTidy.php` (end lapsed Featured; switch off listings whose `check_expires_at` passed and notify the poster)
- Modify: `app/Console/Commands/TestAccountsCommand.php` (accounts `propertyseller` 'Test Property Seller' customer `6000000122` with one verified farm-land listing; `propertyagent` 'Test Property Agent' customer `6000000123` with one verified flat whose owner is test.propertyseller, confirmed by link; `propsale.enabled` on for the test zone; `disable` covers both)
- Create: `docs/deploys/2026-12-12-property-for-sale.md` (copy `TEMPLATE.md`: 2 migrations, build yes, no new scheduled command, post-deploy: turn on `propsale.enabled` for Nellore zones only when the owner says, give `property_sales.check` to the franchise roles, walk-through below)
- Test: `tests/Feature/PropertySales/PropertySaleTidyTest.php`, extend the existing test-accounts test

- [ ] **Step 1: Write the failing tests:** `test_tidy_switches_off_expired_checks`; test-accounts: both accounts sign in, own an approved listing, and `test-accounts disable` switches them off.
- [ ] **Step 2: Run** `--filter='PropertySaleTidyTest|TestAccounts'` → FAIL.
- [ ] **Step 3: Implement.** Release-note walk-through: agent signs in → posts a flat → pays from wallet → shares owner link; seller opens link → confirms; franchise operator checks papers → Verify; customer opens `/nellore/property-for-sale`, sees both badges and the disclaimer, reveals the agent's phone; agent changes price → seller OKs → new price shows.
- [ ] **Step 4: Run** the full suite `php artisan test --processes=2` → only the known failures listed in docs/ remain.
- [ ] **Step 5: Commit** `feat(property-sale): daily tidy, test logins and release note - VERSION 2026.12.12.1` (bump VERSION as the project does).
