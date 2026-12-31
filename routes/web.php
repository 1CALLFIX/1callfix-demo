<?php

use App\Http\Controllers\Customer\CityChooserController;
use App\Http\Controllers\Customer\CityRouteController;
use App\Http\Controllers\Customer\InvoiceController;
use App\Http\Controllers\Customer\LegacyCatalogRedirectController;
use App\Http\Controllers\Customer\PageController;
use App\Livewire\Customer\Account\Addresses as CustomerAddresses;
use App\Livewire\Customer\Auth\ForgotPassword as CustomerForgotPassword;
use App\Livewire\Customer\Auth\GoogleAuth as CustomerGoogleAuth;
use App\Livewire\Customer\Auth\Login as CustomerLogin;
use App\Livewire\Customer\Auth\PasswordMigration as CustomerPasswordMigration;
use App\Livewire\Customer\Auth\Signup as CustomerSignup;
use App\Livewire\Customer\Booking\Wizard as CustomerBookingWizard;
use App\Livewire\Customer\Bundles\Show as CustomerBundleShow;
use App\Livewire\Customer\Cart\Index as CustomerCart;
use App\Livewire\Customer\Catalog\CategoryIndex as CustomerCategoryIndex;
use App\Livewire\Customer\Checkout as CustomerCheckout;
use App\Livewire\Customer\Catalog\ServiceIndex as CustomerServiceIndex;
use App\Livewire\Customer\Home as CustomerHome;
use App\Livewire\Customer\Orders\Show as CustomerOrderShow;
use App\Livewire\Customer\Orders\Index as CustomerOrders;
use App\Livewire\Customer\Search as CustomerSearch;
use App\Livewire\Customer\Earnings\Loyalty as CustomerEarningsLoyalty;
use App\Livewire\Customer\Earnings\Referrals as CustomerEarningsReferrals;
use App\Livewire\Customer\Earnings\Wallet as CustomerEarningsWallet;
use App\Livewire\Customer\Membership\Account as CustomerMembershipAccount;
use App\Livewire\Customer\Membership\Show as CustomerMembershipShow;
use App\Livewire\Provider\Activity as ProviderActivity;
use App\Livewire\Provider\Auth\Login as ProviderLogin;
use App\Livewire\Provider\Auth\Register as ProviderRegister;
use App\Livewire\Provider\Dashboard as ProviderDashboard;
use App\Livewire\Provider\Earnings as ProviderEarnings;
use App\Livewire\Provider\History as ProviderHistory;
use App\Livewire\Provider\Shifts as ProviderShifts;
use App\Livewire\Provider\Jobs\Index as ProviderJobs;
use App\Livewire\Provider\Jobs\Show as ProviderJobShow;
use App\Livewire\Provider\PaymentAccounts as ProviderPaymentAccounts;
use App\Livewire\Provider\RequestPayout as ProviderRequestPayout;
use App\Livewire\Provider\WalletDues as ProviderWalletDues;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Customer web application (Phase B — foundation & auth; Phase C — discovery)
|--------------------------------------------------------------------------
|
| The customer-facing web app. Everything here is named `customer.*` so it
| can never collide with the `admin.*` namespace in routes/admin.php, which
| is required (unchanged) at the bottom of this file.
|
| Phase B shipped the SHELL: layout, navigation, homepage foundation, OTP
| session authentication, location/zone context, PWA foundation, and the
| public/legal pages.
|
| Phase C adds DISCOVERY: the marketplace homepage, the category and
| subcategory explorer, the service catalog and detail screens with option
| configuration, search, and offers. Everything on those screens is read-only
| — nothing here creates, prices or commits a booking.
|
| The booking wizard, checkout, payment, wallet, membership and order
| tracking remain Phases D–E and are NOT routed here yet. Every navigation
| target that belongs to a later phase still points at
| `customer.coming-soon`, an honest labelled placeholder rather than a dead
| link or a fake screen. See CUSTOMER_WEBAPP_IMPLEMENTATION_PLAN.md.
|
| No route here duplicates or bypasses routes/api.php — the REST API keeps
| serving headless/mobile clients on Sanctum tokens exactly as before,
| while these routes run on the standard `web` session guard.
|
*/

Route::get('/', CustomerHome::class)->middleware('page.cache')->name('customer.home');

// Live Visitors (owner 2026-11-21): public/js/visit-ping.js on customer pages reports "page opened" and "still here".
// CSRF-checked like any form (the token comes from the page); 120 a minute per address is far above one person.
Route::post('/visit-ping', \App\Http\Controllers\VisitPingController::class)->middleware('throttle:120,1')->name('visit.ping');

// Digital Marketing (owner 2026-11-21): stop app invitation emails. The link shows a button; the button records it.
Route::get('/unsubscribe/{token}', [\App\Http\Controllers\MarketingUnsubscribeController::class, 'show'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:30,1')->name('marketing.unsubscribe');
Route::post('/unsubscribe/{token}', [\App\Http\Controllers\MarketingUnsubscribeController::class, 'store'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:30,1')->name('marketing.unsubscribe.store');

// The top-bar English / Telugu switch (shown only when the Super Admin has switched Telugu on).
Route::post('/language/{locale}', \App\Http\Controllers\Customer\LanguageController::class)->name('customer.language');

/*
 | Discovery & catalog (Phase C). All public and unauthenticated, matching
 | every other browse-first surface in this application: `GET /api/categories`,
 | `/api/subcategories` and `/api/services` are public routes for the same
 | reason — a customer browses before deciding to sign in.
 |
 | Route-model binding here resolves the ROW only. It knows nothing about
 | `is_active` or which vertical a category belongs to, so each component's
 | own mount() applies the catalog visibility rule and 404s otherwise —
 | see CategoryShow::mount() and ServiceShow::mount().
 |
 | Categories bind on `slug`, which carries a real unique index
 | (create_service_categories_table). Services bind on the primary key
 | instead: `services.slug` has NO unique constraint, so slug binding there
 | could silently resolve to whichever duplicate the database returned first.
 | Recorded as a schema gap in the Phase C report rather than papered over
 | with a "first match wins" lookup.
 */
Route::get('/search', CustomerSearch::class)->name('customer.search');
// City URL architecture: the city-less category list is the city's services page now (/{city}/services), so this
// address sends the visitor there (or to the city chooser) instead of being a second copy of the same page.
Route::get('/categories', fn (\Illuminate\Http\Request $request) => redirect()->to(
    \App\Support\Seo\PublicUrl::keepingQueryOf(\App\Support\Seo\PublicUrl::services(), $request), 302,
))->name('customer.categories.index');
// F3: the city-less catalog URLs are permanent 301s to /{city}/{slug} (query string kept). The public pages
// themselves live at the city-prefixed wildcards at the bottom of this file. Names kept for the shims.
Route::get('/categories/{slug}', [LegacyCatalogRedirectController::class, 'category'])->name('customer.categories.show');
Route::get('/services', CustomerServiceIndex::class)->middleware('page.cache')->name('customer.services.index');
// Same component, narrowed to services carrying a live flash sale — see
// ServiceIndex::mount(), which reads this route's name.
Route::get('/offers', CustomerServiceIndex::class)->name('customer.offers');
Route::get('/services/{service}', [LegacyCatalogRedirectController::class, 'service'])->name('customer.services.show');
Route::get('/choose-city', CityChooserController::class)->name('customer.city.choose');

// Membership details + purchase (public — browse first, log in to buy). Binds on
// the plan's unique slug; Show::mount() 404s anything that is not a live
// customer membership, so a draft or provider plan is never reachable here.
Route::get('/membership/{plan:slug}', CustomerMembershipShow::class)->name('customer.membership.show');

/*
 | Auth (rebuild): password-first login, plus the one-time verification
 | flows — signup, forgot-password, the Google mandatory-mobile step, and
 | the migration path for pre-rebuild OTP-only accounts. All `guest`-only;
 | each screen redirects an already-authenticated customer home. OTP is no
 | longer a login route — see docs/auth-otp-consumer-audit.md.
 */
Route::middleware('guest')->group(function () {
    Route::get('/login', CustomerLogin::class)->name('customer.login');
    Route::get('/signup', CustomerSignup::class)->name('customer.signup');
    Route::get('/forgot-password', CustomerForgotPassword::class)->name('customer.password.forgot');
    Route::get('/auth/set-password', CustomerPasswordMigration::class)->name('customer.auth.migrate');
    Route::get('/auth/google', CustomerGoogleAuth::class)->name('customer.auth.google');
});

/*
 | Session logout. POST-only + CSRF (a GET logout is CSRF-forgeable and
 | can be triggered by any third-party <img>/prefetch), and the full
 | invalidate + regenerateToken pair — the exact same shape as the
 | existing admin.logout route in routes/admin.php.
 */
Route::post('/logout', function () {
    Auth::guard('web')->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('customer.home');
})->middleware('auth')->name('customer.logout');

/*
 | Transactional customer web (Phase E6). Everything here needs a logged-in
 | customer session and is the completion of what routes/web.php's own
 | header comment called "Phases D–E ... NOT routed here yet": the booking
 | wizard, order history + live tracking, saved addresses, and the wallet.
 |
 | None of these components re-implement a booking, a price, a payment, a
 | cancellation, an OTP check, an invoice or a review — each one calls the
 | SAME Action/Service the existing REST API controllers already call
 | (CreateBookingAction, AdminCancelBookingAction, WalletService,
 | ReviewService, DocumentService, the PaymentGateway contract). The server
 | stays authoritative for every number and every state transition.
 */
// Shop Phase A 2026-11-02 (Amazon / Flipkart / Meesho): the cart page is open to visitors. Their shop items live in the
// session (GuestShopCart) and join their own cart at sign-in; services and every checkout still need sign-in.
Route::get('/cart', CustomerCart::class)->middleware(\App\Http\Middleware\EnsureAccountNotSuspended::class)->name('customer.cart');

Route::middleware(['auth', \App\Http\Middleware\EnsureAccountNotSuspended::class])->group(function () {
    Route::view('/account', 'customer.account')->name('customer.account');

    // Booking wizard — configure -> address -> schedule -> pay. Attaches to
    // the "Book now" button on a service's own Phase C detail page.
    Route::get('/book/{service}', CustomerBookingWizard::class)->name('customer.book');

    // Services cart -> checkout -> one BookingBundle. The cart groups its
    // lines into "visits" by subcategory; checkout hands the whole set to
    // CreateBookingBundleAction (no price ever from the client).
    // Shop Phase A 2026-11-02: /cart is open to visitors (their shop cart lives in the session); declared below.
    Route::get('/checkout', CustomerCheckout::class)->name('customer.checkout');
    Route::get('/bundles/{bundle}', CustomerBundleShow::class)->name('customer.bundles.show');

    // Order history + one order's live status / OTPs / invoice / review / rebook.
    Route::get('/orders', CustomerOrders::class)->name('customer.orders.index');
    Route::get('/orders/{booking}', CustomerOrderShow::class)->name('customer.orders.show');
    Route::get('/orders/{booking}/invoice', [InvoiceController::class, 'show'])->name('customer.orders.invoice');
    Route::get('/orders/{booking}/cancellation-invoice', [InvoiceController::class, 'cancellationInvoice'])->name('customer.orders.cancellation-invoice');
    Route::get('/orders/{booking}/credit-note', [InvoiceController::class, 'creditNote'])->name('customer.orders.credit-note');

    // Saved addresses (the same CRUD + delete-guard rules AddressController enforces).
    Route::get('/account/addresses', CustomerAddresses::class)->name('customer.addresses');

    // ♡ Like / Save (owner 2026-11-07): the heart beside Share, and the list on Account → Saved.
    Route::get('/account/saved', \App\Livewire\Customer\Account\Saved::class)->name('customer.saved');
    // Field associates (owner 2026-11-23): an associate's own shops, progress bars, rewards and QR. Private page.
    Route::get('/account/field-work', \App\Livewire\Customer\Account\FieldWork::class)->name('customer.field-work');
    Route::get('/account/field-work/add/{kind}', \App\Http\Controllers\FieldAssociateAssistController::class)
        ->whereIn('kind', ['shop', 'restaurant'])->middleware('throttle:30,1')->name('customer.field-work.add');
    // Rent anything (owner decision 2026-11-18): a person's own posted items; private pages (no Share).
    Route::get('/account/rent-out', \App\Livewire\Customer\Account\RentItems::class)->name('customer.rent-items');
    // Property, function hall or vehicle for rent (owner 2026-12-30): one tap on the area, then the Rental portal's add form.
    Route::get('/account/rent-out/start/{kind}', \App\Livewire\Customer\Account\RentOutStart::class)->whereIn('kind', ['properties', 'vehicles', 'halls'])->name('customer.rent-out.start');
    Route::get('/account/rent-out/new', \App\Livewire\Customer\Account\RentItemEditor::class)->name('customer.rent-items.create');
    Route::get('/account/rent-out/{item}', \App\Livewire\Customer\Account\RentItemEditor::class)->whereNumber('item')->name('customer.rent-items.edit');
    // Second-hand (owner 2026-11-19): a person's own used things posted for sale; private pages (no Share).
    Route::get('/account/second-hand', \App\Livewire\Customer\Account\SecondHandItems::class)->name('customer.secondhand-items');
    Route::get('/account/second-hand/new', \App\Livewire\Customer\Account\SecondHandEditor::class)->name('customer.secondhand-items.create');
    Route::get('/account/second-hand/{item}', \App\Livewire\Customer\Account\SecondHandEditor::class)->whereNumber('item')->name('customer.secondhand-items.edit');
    // Property for sale (owner 2026-12-12): a person's own property posts; private pages (no Share).
    Route::get('/account/sell-property', \App\Livewire\Customer\Account\PropertySales::class)->name('customer.property-sales');
    Route::get('/account/sell-property/new', \App\Livewire\Customer\Account\PropertySaleEditor::class)->name('customer.property-sales.create');
    Route::get('/account/sell-property/{sale}', \App\Livewire\Customer\Account\PropertySaleEditor::class)->whereNumber('sale')->name('customer.property-sales.edit');
    // Property for sale (owner 2026-12-12): the real owner says yes or no to an agent, and OKs every price. Private pages.
    Route::get('/account/property-confirm/{token}', \App\Livewire\Customer\Account\PropertyConfirm::class)->middleware('throttle:30,1')->name('customer.property-confirm');
    Route::get('/account/my-property-agents', \App\Livewire\Customer\Account\PropertiesForMe::class)->name('customer.properties-for-me');
    Route::post('/saved/toggle', [\App\Http\Controllers\Customer\SavedItemController::class, 'toggle'])->name('customer.saved.toggle');

    // REF 1CF-PROMPT-20260925-EARN3 — Earnings: Wallet / Loyalty / Referrals.
    // Each tab 404s unless earnings.enabled AND its own tab switch are ON for
    // the customer's scope (checked inside the component, every request).
    Route::get('/earnings/wallet', CustomerEarningsWallet::class)->name('customer.earnings.wallet');
    Route::get('/earnings/loyalty', CustomerEarningsLoyalty::class)->name('customer.earnings.loyalty');
    Route::get('/earnings/referrals', CustomerEarningsReferrals::class)->name('customer.earnings.referrals');

    // The Phase E6 wallet screen now lives at Earnings → Wallet.
    Route::redirect('/wallet', '/earnings/wallet')->name('customer.wallet');

    // The customer's own memberships: status, remaining benefits, usage, renew/cancel.
    Route::get('/account/membership', CustomerMembershipAccount::class)->name('customer.membership.account');

    // Parcel delivery (2026-10-23). The send page 404s while parcel is off everywhere (Modules screen);
    // a customer's own parcels stay reachable regardless.
    Route::get('/parcel', \App\Livewire\Customer\Parcel\Create::class)->name('customer.parcels.create');
    Route::get('/parcels', \App\Livewire\Customer\Parcel\Index::class)->name('customer.parcels.index');
    Route::get('/parcel/packs', \App\Livewire\Customer\Parcel\Packs::class)->name('customer.parcels.packs');
    Route::get('/parcels/{parcelOrder}', \App\Livewire\Customer\Parcel\Show::class)->name('customer.parcels.show');

    // Hotels H2b (2026-11-12): book a room (guest details + pay) and the customer's own hotel bookings.
    Route::get('/hotels/book', \App\Livewire\Customer\Hotels\Book::class)->name('customer.hotels.book');
    Route::get('/hotels/bookings/{code}', \App\Livewire\Customer\Hotels\Booking::class)->where('code', '[A-Za-z0-9-]+')->name('customer.hotels.booking');
    // Hotels step 2: booking voucher (from confirmation) and tax invoice (after check-out), printable / save as PDF.
    Route::get('/hotels/bookings/{code}/voucher', [\App\Http\Controllers\Customer\HotelDocumentController::class, 'voucher'])->where('code', '[A-Za-z0-9-]+')->name('customer.hotels.voucher');
    Route::get('/hotels/bookings/{code}/invoice', [\App\Http\Controllers\Customer\HotelDocumentController::class, 'invoice'])->where('code', '[A-Za-z0-9-]+')->name('customer.hotels.invoice');

    // Events E2 (2026-11-13): buy tickets (bill + pay), the customer's tickets with their QR codes.
    Route::get('/events/book', \App\Livewire\Customer\Events\Book::class)->name('customer.events.book');
    Route::get('/events/tickets', \App\Livewire\Customer\Events\Tickets::class)->name('customer.events.tickets');
    Route::get('/events/orders/{code}', \App\Livewire\Customer\Events\Order::class)->where('code', '[A-Za-z0-9-]+')->name('customer.events.order');
    // Function halls R2 (2026-11-13): book a hall, the booking page, My hall bookings.
    Route::get('/halls/book', \App\Livewire\Customer\Halls\Book::class)->name('customer.halls.book');
    Route::get('/halls/bookings', \App\Livewire\Customer\Halls\Bookings::class)->name('customer.halls.bookings');
    // Property for rent (2026-11-14): My home visits.
    Route::get('/property/visits', \App\Livewire\Customer\Homes\Visits::class)->name('customer.homes.visits');
    Route::get('/halls/bookings/{code}', \App\Livewire\Customer\Halls\Booking::class)->where('code', '[A-Za-z0-9-]+')->name('customer.halls.booking');

    // E-commerce Phase 2: the shop bag, checkout (one shop per order) and the customer's shop orders. Browsing is
    // public under /{city}/shop; a customer's own orders stay reachable even if Commerce is switched off later.
    // One cart (owner 2026-10-30): the shop bag lives in /cart now; the old link moves there for good, query kept.
    Route::get('/shop/bag', fn (\Illuminate\Http\Request $request) => redirect()->to(
        route('customer.cart').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301
    ))->name('customer.shop.cart');
    Route::get('/shop/checkout/{store}', \App\Livewire\Customer\Shop\Checkout::class)->name('customer.shop.checkout');
    Route::get('/shop/orders', \App\Livewire\Customer\Shop\Orders::class)->name('customer.shop.orders');
    Route::get('/shop/orders/{order}', \App\Livewire\Customer\Shop\OrderShow::class)->name('customer.shop.orders.show');
    // E-commerce Phase 5: the seller's tax invoice (customer, the shop's seller, or an admin with marketplace_orders.view).
    Route::get('/shop/orders/{order}/invoice', [\App\Http\Controllers\Customer\ShopInvoiceController::class, 'show'])->name('customer.shop.orders.invoice');
});

/*
 | Phase 2 push notifications — web FCM token registration. One endpoint for
 | all three web surfaces (customer, provider, admin) since they all run on
 | the `web` guard. The browser counterpart of POST /api/auth/device
 | (native app). The admin-only `push_ops_alerts` toggle lives under the
 | admin middleware group in routes/admin.php.
 */
Route::middleware(['auth', \App\Http\Middleware\EnsureAccountNotSuspended::class])->group(function () {
    Route::post('/push/token', [\App\Http\Controllers\PushTokenController::class, 'store'])->name('push.token.store');
    Route::delete('/push/token', [\App\Http\Controllers\PushTokenController::class, 'destroy'])->name('push.token.destroy');
});

/*
 | Provider web (Phase PW1). A lightweight authenticated partner surface —
 | online/offline toggle, job offers, accept/decline, the start/completion
 | OTP flow, earnings, history and an activity feed. Shares the customer
 | `web` session (a person can be both); `/provider/*` is gated only on
 | "has a providers row" via EnsureIsProvider. Every state-changing call
 | reuses an existing engine — SetProviderOnlineStatusAction is the sole
 | new Action; accept/start/complete go straight to AcceptBookingAction /
 | StartBookingAction / CompleteBookingAction. See
 | PHASE_PW1_PROVIDER_WEB_P1_PLAN.md.
 */
Route::middleware('guest')->group(function () {
    Route::get('/provider/login', ProviderLogin::class)->name('provider.login');
});
// PHASE PSR — public provider self-registration. Not guest-only since 2026-10-27: a signed-in customer or partner adds
// a partner role with the same account (the component sends anyone who cannot apply to their own home).
Route::get('/provider/register', ProviderRegister::class)->name('provider.register');
// Join in 2 minutes (owner 2026-11-12): "Finish joining" — the one checklist (documents, set-up, approval) for every partner.
Route::get('/partner/join', \App\Livewire\Partner\Join::class)->middleware(['auth', \App\Http\Middleware\EnsureAccountNotSuspended::class])->name('partner.join');
// The same videos inside the partner and rider apps, in the partner's own app frame.
Route::get('/partner/videos', [\App\Http\Controllers\HelpVideoController::class, 'partner'])->middleware(['auth', \App\Http\Middleware\EnsureAccountNotSuspended::class])->name('partner.videos');
// Owner 2026-11-26: what a 1CallFix ID card's QR opens — a live check, Active or Not active (public, never indexed).
Route::get('/verify/{token}', [\App\Http\Controllers\Partner\IdCardController::class, 'verify'])->where('token', '[A-Za-z0-9]{1,64}')->middleware('throttle:60,1')->name('partner.verify');

Route::post('/provider/logout', function () {
    // A closed app stays online (owner 2026-12-31), a signed-out one does not. A job in hand keeps them online.
    $partner = Auth::user()->providerProfile;
    if ($partner?->is_online && ! \App\Actions\SetProviderOnlineStatusAction::onTheWayOrWorking($partner)) {
        app(\App\Actions\SetProviderOnlineStatusAction::class)->execute($partner, false);
    }
    Auth::guard('web')->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('provider.login');
})->middleware('auth')->name('provider.logout');

Route::middleware(['auth', \App\Http\Middleware\EnsureIsProvider::class, \App\Http\Middleware\EnsureAccountNotSuspended::class])
    ->prefix('provider')
    ->group(function () {
        Route::get('/', ProviderDashboard::class)->name('provider.dashboard');
        Route::get('/jobs', ProviderJobs::class)->name('provider.jobs.index');
        Route::get('/jobs/{booking}', ProviderJobShow::class)->name('provider.jobs.show');
        Route::get('/earnings', ProviderEarnings::class)->name('provider.earnings');
        Route::get('/payment-accounts', ProviderPaymentAccounts::class)->name('provider.payment-accounts');
        Route::get('/request-payout', ProviderRequestPayout::class)->name('provider.request-payout');
        Route::get('/wallet', ProviderWalletDues::class)->name('provider.wallet');
        Route::get('/history', ProviderHistory::class)->name('provider.history');
        Route::get('/activity', ProviderActivity::class)->name('provider.activity');
        Route::get('/shifts', ProviderShifts::class)->name('provider.shifts');
        // Owner 2026-11-26: the 1CallFix ID card (App\Services\Partners\IdCardService).
        Route::get('/id-card', \App\Livewire\Provider\IdCard::class)->name('provider.id-card');
        Route::get('/id-card/print', [\App\Http\Controllers\Partner\IdCardController::class, 'pdf'])->defaults('type', 'provider')->name('provider.id-card.print');
        Route::view('/more', 'partner.more.provider')->name('provider.more'); // Partner apps 2026-11-04: the More tab
    });

/*
 | Rider web (parcel delivery, owner decision 2026-10-23). FieldWorkers holding the `parcel_rider`
 | capability: online switch, offers, pickup / delivery OTP, history, earnings and cash dues. Same shared
 | `web` session as the customer and partner areas; every write goes through the parcel Actions.
 */
Route::middleware('guest')->get('/rider/login', \App\Livewire\Rider\Auth\Login::class)->name('rider.login');

Route::post('/rider/logout', function () {
    Auth::guard('web')->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('rider.login');
})->middleware('auth')->name('rider.logout');

Route::middleware(['auth', \App\Http\Middleware\EnsureIsParcelRider::class, \App\Http\Middleware\EnsureAccountNotSuspended::class])
    ->prefix('rider')
    ->group(function () {
        Route::get('/', \App\Livewire\Rider\Dashboard::class)->name('rider.dashboard');
        Route::get('/history', \App\Livewire\Rider\History::class)->name('rider.history');
        // E-commerce Phase 3: shop deliveries on the same rider web.
        Route::get('/shop', \App\Livewire\Rider\ShopDeliveries::class)->name('rider.shop');
        Route::get('/earnings', \App\Livewire\Rider\Earnings::class)->name('rider.earnings');
        Route::get('/payment-accounts', \App\Livewire\Rider\PaymentAccounts::class)->name('rider.payment-accounts');
        Route::get('/request-payout', \App\Livewire\Rider\RequestPayout::class)->name('rider.request-payout');
        // Owner 2026-11-26: the 1CallFix ID card (App\Services\Partners\IdCardService).
        Route::get('/id-card', \App\Livewire\Rider\IdCard::class)->name('rider.id-card');
        Route::get('/id-card/print', [\App\Http\Controllers\Partner\IdCardController::class, 'pdf'])->defaults('type', 'rider')->name('rider.id-card.print');
        Route::view('/more', 'partner.more.rider')->name('rider.more'); // Partner apps 2026-11-04: the More tab
    });

/*
 | Hotel portal (Hotels H1, owner 2026-11-12). A hotel is a provider account that owns an Accommodation; it joins on
 | /partners ("Hotel or stay host") → the one partner sign-up, signs in at the partner sign-in, and waits for approval
 | in Admin → Accommodations. Hotel details and photos, rooms and prices, and the room calendar.
 */
Route::middleware(['auth', \App\Http\Middleware\FillInForPartner::class, \App\Http\Middleware\EnsureIsHotel::class, \App\Http\Middleware\EnsureAccountNotSuspended::class])
    ->prefix('hotel')
    ->group(function () {
        Route::get('/', \App\Livewire\Hotel\Dashboard::class)->name('hotel.dashboard');
        Route::get('/bookings', \App\Livewire\Hotel\Bookings::class)->name('hotel.bookings');
        Route::get('/rooms', \App\Livewire\Hotel\Rooms::class)->name('hotel.rooms');
        Route::get('/calendar', \App\Livewire\Hotel\Calendar::class)->name('hotel.calendar');
        // Owner 2026-11-26: the Verified 1CallFix Partner certificate (App\Services\Partners\CertificateService).
        Route::get('/certificate', \App\Livewire\Hotel\Certificate::class)->name('hotel.certificate');
        Route::get('/certificate/{business}/print', [\App\Http\Controllers\Partner\CertificateController::class, 'pdf'])->whereNumber('business')->defaults('app', 'hotel')->name('hotel.certificate.print');
        Route::get('/details', \App\Livewire\Hotel\Details::class)->name('hotel.details');
    });

/*
 | Organiser portal (Events E1, owner 2026-11-13). An event organiser is a provider account that owns an
 | EventOrganiser; it joins on /partners ("Event organiser") → the one partner sign-up, signs in at the partner
 | sign-in, and waits for approval in Admin → Events. It builds events with ticket types and sends each for review.
 */
Route::middleware(['auth', \App\Http\Middleware\FillInForPartner::class, \App\Http\Middleware\EnsureIsOrganiser::class, \App\Http\Middleware\EnsureAccountNotSuspended::class])
    ->prefix('organiser')
    ->group(function () {
        Route::get('/', \App\Livewire\Organiser\Dashboard::class)->name('organiser.dashboard');
        Route::get('/events', \App\Livewire\Organiser\Events::class)->name('organiser.events');
        Route::get('/events/new', \App\Livewire\Organiser\EventEditor::class)->name('organiser.events.create');
        Route::get('/events/{eventId}', \App\Livewire\Organiser\EventEditor::class)->whereNumber('eventId')->name('organiser.events.edit');
        // Events E3: the gate scanner (camera or typed code).
        Route::get('/events/{eventId}/gate', \App\Livewire\Organiser\Gate::class)->whereNumber('eventId')->name('organiser.events.gate');
        // Owner 2026-11-26: the Verified 1CallFix Partner certificate (App\Services\Partners\CertificateService).
        Route::get('/certificate', \App\Livewire\Organiser\Certificate::class)->name('organiser.certificate');
        Route::get('/certificate/{business}/print', [\App\Http\Controllers\Partner\CertificateController::class, 'pdf'])->whereNumber('business')->defaults('app', 'organiser')->name('organiser.certificate.print');
        Route::get('/details', \App\Livewire\Organiser\Details::class)->name('organiser.details');
    });

/*
 | Hall portal (Function halls R1, owner 2026-11-13). A hall owner is a provider account that owns a Hall; it joins on
 | /partners ("Function hall owner") → the one partner sign-up, signs in at the partner sign-in, finishes its hall
 | (slots, prices, photos) and sends it for review in Admin → Function halls.
 */
Route::middleware(['auth', \App\Http\Middleware\FillInForPartner::class, \App\Http\Middleware\EnsureIsHallOwner::class, \App\Http\Middleware\EnsureAccountNotSuspended::class])
    ->prefix('venue')
    ->group(function () {
        Route::get('/', \App\Livewire\Venue\Dashboard::class)->name('venue.dashboard');
        Route::get('/halls/new', \App\Livewire\Venue\HallEditor::class)->name('venue.halls.create');
        Route::get('/halls/{hallId}', \App\Livewire\Venue\HallEditor::class)->whereNumber('hallId')->name('venue.halls.edit');
        Route::get('/dates', \App\Livewire\Venue\Dates::class)->name('venue.dates');
        Route::get('/bookings', \App\Livewire\Venue\Bookings::class)->name('venue.bookings');
        // Property for rent (2026-11-14): the same Rental portal.
        Route::get('/homes/new', \App\Livewire\Venue\HomeEditor::class)->name('venue.homes.create');
        Route::get('/homes/{listingId}', \App\Livewire\Venue\HomeEditor::class)->whereNumber('listingId')->name('venue.homes.edit');
        // Owner 2026-11-26: the Verified 1CallFix Partner certificate (App\Services\Partners\CertificateService).
        Route::get('/certificate', \App\Livewire\Venue\Certificate::class)->name('venue.certificate');
        Route::get('/certificate/{business}/print', [\App\Http\Controllers\Partner\CertificateController::class, 'pdf'])->whereNumber('business')->defaults('app', 'venue')->name('venue.certificate.print');
        Route::get('/vehicle-certificate/{business}/print', [\App\Http\Controllers\Partner\CertificateController::class, 'pdf'])->whereNumber('business')->defaults('app', 'vehicle')->name('venue.vehicle-certificate.print');
        Route::get('/visits', \App\Livewire\Venue\Visits::class)->name('venue.visits');
        // Vehicles for rent (2026-11-18, OLX-style): the same Rental portal.
        Route::get('/vehicles/new', \App\Livewire\Venue\VehicleEditor::class)->name('venue.vehicles.create');
        Route::get('/vehicles/{listingId}', \App\Livewire\Venue\VehicleEditor::class)->whereNumber('listingId')->name('venue.vehicles.edit');
    });

/*
 | Seller portal (E-commerce Phase 1). A seller is a provider account that owns a shop (Store::provider_id); they
 | join on /partners ("Seller or shop") → the one partner sign-up, and the shop waits for approval in Admin → Stores.
 | Products, orders (accept → packing → ready, pickup hand-over by collection code), shop details and earnings.
 */
Route::middleware('guest')->get('/seller/login', \App\Livewire\Seller\Auth\Login::class)->name('seller.login');

Route::post('/seller/logout', function () {
    Auth::guard('web')->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('seller.login');
})->middleware('auth')->name('seller.logout');

Route::middleware(['auth', \App\Http\Middleware\FillInForPartner::class, \App\Http\Middleware\EnsureIsSeller::class, \App\Http\Middleware\EnsureAccountNotSuspended::class])
    ->prefix('seller')
    ->group(function () {
        Route::get('/', \App\Livewire\Seller\Dashboard::class)->name('seller.dashboard');
        Route::get('/orders', \App\Livewire\Seller\Orders::class)->name('seller.orders');
        // No billing software (owner 2026-11-12): the printable kitchen slip for one order.
        Route::get('/orders/{order}/slip', [\App\Http\Controllers\Seller\KitchenSlipController::class, 'show'])->name('seller.orders.slip');
        Route::get('/products', \App\Livewire\Seller\Products::class)->name('seller.products');
        Route::get('/products/add-many', \App\Livewire\Seller\AddProducts::class)->name('seller.products.add-many');
        Route::get('/products/{product}/choices', \App\Livewire\Seller\ProductChoices::class)->whereNumber('product')->name('seller.products.choices');
        Route::get('/add-ons', \App\Livewire\Seller\AddOns::class)->name('seller.add-ons'); // Food F1: restaurants only
        Route::get('/shop', \App\Livewire\Seller\Shop::class)->name('seller.shop');
        Route::get('/earnings', \App\Livewire\Seller\Earnings::class)->name('seller.earnings');
        Route::get('/payment-accounts', \App\Livewire\Seller\PaymentAccounts::class)->name('seller.payment-accounts');
        Route::get('/request-payout', \App\Livewire\Seller\RequestPayout::class)->name('seller.request-payout');
        // Owner 2026-11-26: the Verified 1CallFix Partner certificate (App\Services\Partners\CertificateService).
        Route::get('/certificate', \App\Livewire\Seller\Certificate::class)->name('seller.certificate');
        Route::get('/certificate/{business}/print', [\App\Http\Controllers\Partner\CertificateController::class, 'pdf'])->whereNumber('business')->defaults('app', 'seller')->name('seller.certificate.print');
        Route::view('/more', 'partner.more.seller')->name('seller.more'); // Partner apps 2026-11-04: the More tab
    });

// Public content. `page` renders real seeded `content_pages` rows — the
// legal text itself is never authored or altered here (see
// database/seeders/LegalContentSeeder.php's own docblock).
Route::get('/help', [PageController::class, 'help'])->name('customer.help');
// How-to videos (owner 2026-12-02): YouTube links from Admin → Website & Pages → How-to videos; ?for=partner / rider.
// Not /videos: public/videos/ is a real folder (the Shorts ending clips), which the web server serves before Laravel;
// public/.htaccess sends /videos here instead.
Route::get('/how-to-videos', [\App\Http\Controllers\HelpVideoController::class, 'index'])->name('customer.videos');
Route::get('/how-it-works', [PageController::class, 'howItWorks'])->name('customer.how-it-works');
// Owner 2026-11-08: "Get the app" page + the printable link in the QR code (/app?go=1 → Play Store on Android).
Route::get('/app', \App\Livewire\Customer\GetApp::class)->middleware('page.cache')->name('customer.get-app');
Route::get('/privacy', [PageController::class, 'privacy'])->name('customer.privacy');
Route::get('/terms', [PageController::class, 'terms'])->name('customer.terms');
// Owner 2026-11-07: Contact and Franchise pages, every word and detail Super Admin controlled (Admin → Website & Pages).
Route::get('/contact', [PageController::class, 'contact'])->name('customer.contact');
Route::get('/franchise', [PageController::class, 'franchise'])->middleware('page.cache')->name('customer.franchise');
Route::permanentRedirect('/contact-us', '/contact');
Route::permanentRedirect('/franchise-enquiry', '/franchise');
// Careers page (owner 2026-11-21): open jobs, one page per job with its application form. /jobs 301s here.
Route::get('/careers', [\App\Http\Controllers\Customer\CareersController::class, 'index'])->middleware('page.cache')->name('customer.careers');
Route::get('/careers/{slug}', [\App\Http\Controllers\Customer\CareersController::class, 'show'])->where('slug', '[a-z0-9-]+')->middleware('page.cache')->name('customer.careers.show');
Route::get('/jobs/{slug?}', [\App\Http\Controllers\Customer\CareersController::class, 'moved'])->where('slug', '[a-z0-9-]+');
Route::get('/sitemap.xml', [\App\Http\Controllers\Customer\SitemapController::class, 'index'])->name('customer.sitemap');
Route::get('/sitemap-static.xml', [\App\Http\Controllers\Customer\SitemapController::class, 'static'])->name('customer.sitemap.static');
Route::get('/sitemap-{city}.xml', [\App\Http\Controllers\Customer\SitemapController::class, 'city'])->where('city', '[a-z0-9-]+')->name('customer.sitemap.city');
// Conventional long-form URLs (what payment gateways and app-store listings usually ask for).
Route::get('/privacy-policy', [PageController::class, 'privacy']);
Route::get('/terms-and-conditions', [PageController::class, 'terms']);
// Google Play account deletion (owner 2026-11-05): one public page with the steps for every app; signed in, the button.
Route::get('/delete-account', [\App\Http\Controllers\AccountDeletionController::class, 'show'])->name('account.delete');
Route::post('/delete-account', [\App\Http\Controllers\AccountDeletionController::class, 'destroy'])
    ->middleware(['auth', \App\Http\Middleware\EnsureAccountNotSuspended::class, 'throttle:6,1'])->name('account.delete.submit');
Route::permanentRedirect('/account/delete', '/delete-account');

// REF 1CF-PARTNER-PAGE-001: the public partner page lives at /partners. The older and alternative addresses
// (/coming-soon/partners, /join, /become-a-partner, /work-with-us) permanently 301 to it, query string kept (UTM
// survives). Code-only redirects: declared BEFORE the {feature} wildcard and the /{city} routes below so no city or
// CMS slug can ever shadow them; ReservedSlugs reads the live route list, so none of these words can become a city,
// category or service slug.
Route::get('/partners', [PageController::class, 'partners'])->middleware('page.cache')->name('customer.partners');
// Field associates (owner 2026-11-23): an associate's link / QR. Signs out whoever is signed in, remembers the associate,
// opens /partners with "Seller or shop" picked; the shop that signs up next is credited to them.
Route::get('/fa/{code}', \App\Http\Controllers\FieldAssociateLinkController::class)->middleware('throttle:30,1')->name('field-associate.start');
// Start page of the 1CallFix Partner Android app (mobile/): signed-in partner → own app, else sign-in choices.
Route::get('/app/partner', \App\Http\Controllers\Partner\PartnerAppStartController::class)->name('partner.app.start');
foreach (['/coming-soon/partners', '/join', '/become-a-partner', '/work-with-us'] as $legacyPartnerPath) {
    Route::get($legacyPartnerPath, [PageController::class, 'partnersMoved']);
}

// Honest placeholder for every destination whose real screen lands in a
// later phase. Whitelisted to known feature keys so it can never render an
// arbitrary attacker-supplied label.
Route::get('/coming-soon/{feature}', [PageController::class, 'comingSoon'])
    ->whereIn('feature', PageController::COMING_SOON_FEATURES)
    ->name('customer.coming-soon');

require __DIR__.'/admin.php';

// F3: public city catalog. /{city} and /{city}/{slug}. MUST stay after every fixed route above and before the
// fallback: anything that is not a city/catalog slug is handed on to the CMS fallback by the controller itself.
// First segments that are never a city (JSON API, admin/provider areas, framework + asset paths) are excluded
// up front, so those requests never even touch the cities table.
$cityPattern = '(?!(?:api|admin|provider|rider|seller|hotel|organiser|venue|shop|livewire|storage|build|vendor|push)(?![A-Za-z0-9_-]))[A-Za-z0-9_-]+';

// E-commerce Phase 2: the shop, city-prefixed like every public catalog page (/{city}/shop, /{city}/shop/{shop},
// /{city}/shop/{shop}/{product}). Declared before /{city}/{slug} so "shop" is never read as a catalog slug — and it
// is reserved anyway by the /shop/... routes below. 404 while Commerce is off for that city.
Route::get('/{city}/shop', \App\Livewire\Customer\Shop\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.shop.home');
Route::get('/{city}/shop/{storeSlug}', \App\Livewire\Customer\Shop\StoreShow::class)->where(['city' => $cityPattern, 'storeSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.shop.store');
Route::get('/{city}/shop/{storeSlug}/{productSlug}', \App\Livewire\Customer\Shop\ProductShow::class)->where(['city' => $cityPattern, 'storeSlug' => '[A-Za-z0-9_-]+', 'productSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.shop.product');

// Fresh section (2026-12-25): /{city}/fresh, vegetables, fruits, meat, fish and eggs from the city's shops. An item's own page is
// the shop's (/{city}/shop/{shop}/{product}). 404 unless Super Admin has Fresh on in some zone of the city (Fresh Settings).
Route::get('/{city}/fresh', \App\Livewire\Customer\Fresh\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.fresh.home');

// Food F3: restaurants, city-prefixed like the shop (/{city}/food, /{city}/food/{restaurant}). 404 while Food is off for
// that city (Admin → Modules). The cart, checkout and orders are the shop's (/cart, /shop/checkout, /shop/orders).
Route::get('/{city}/food', \App\Livewire\Customer\Food\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.food.home');
Route::get('/{city}/food/{restaurantSlug}', \App\Livewire\Customer\Food\RestaurantShow::class)->where(['city' => $cityPattern, 'restaurantSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.food.restaurant');

// Hotels H2 (2026-11-12): /{city}/hotels and /{city}/hotels/{hotel}, like Food. 404 while Hotels is off for that city.
Route::get('/{city}/hotels', \App\Livewire\Customer\Hotels\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.hotels.home');
Route::get('/{city}/hotels/{hotelSlug}', \App\Livewire\Customer\Hotels\Show::class)->where(['city' => $cityPattern, 'hotelSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.hotels.show');
// Events E2 (2026-11-13): /{city}/events and /{city}/events/{event}. 404 while Events is off for that city.
Route::get('/{city}/events', \App\Livewire\Customer\Events\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.events.home');
Route::get('/{city}/events/{eventSlug}', \App\Livewire\Customer\Events\Show::class)->where(['city' => $cityPattern, 'eventSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.events.show');
// One Rental (2026-11-14): /{city}/rentals, every kind of rental live in the city (Rental Settings).
Route::get('/{city}/rentals', \App\Livewire\Customer\Rentals\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.rentals.home');
// Property for rent (2026-11-14): /{city}/homes and /{city}/homes/{home}. 404 while Rental or "Property for rent" is off there.
Route::get('/{city}/property', \App\Livewire\Customer\Homes\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.homes.home');
Route::get('/{city}/property/{homeSlug}', \App\Livewire\Customer\Homes\Show::class)->where(['city' => $cityPattern, 'homeSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.homes.show');
// Vehicles for rent (2026-11-18, OLX-style): /{city}/vehicles and /{city}/vehicles/{vehicle}. 404 while Rental or "Vehicles" is off there.
Route::get('/{city}/vehicles', \App\Livewire\Customer\Vehicles\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.vehicles.home');
Route::get('/{city}/vehicles/{vehicleSlug}', \App\Livewire\Customer\Vehicles\Show::class)->where(['city' => $cityPattern, 'vehicleSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.vehicles.show');
// Rent anything (owner decision 2026-11-18, OLX-style): /{city}/rent and /{city}/rent/{item}. 404 unless on in some zone of the city.
Route::get('/{city}/rent', \App\Livewire\Customer\RentItems\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.rent.home');
Route::get('/{city}/rent/{itemSlug}', \App\Livewire\Customer\RentItems\Show::class)->where(['city' => $cityPattern, 'itemSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.rent.show');
// Second-hand (owner 2026-11-19): /{city}/second-hand and /{city}/second-hand/{item}, used things people near you sell.
// 404 unless Second-hand is on in some zone of the city. /{city}/used(/...) 301s here with the query string kept.
Route::get('/{city}/second-hand', \App\Livewire\Customer\SecondHand\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.secondhand.home');
Route::get('/{city}/second-hand/{itemSlug}', \App\Livewire\Customer\SecondHand\Show::class)->where(['city' => $cityPattern, 'itemSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.secondhand.show');
Route::get('/{city}/used/{itemSlug?}', function (\Illuminate\Http\Request $request, string $city, ?string $itemSlug = null) {
    $query = $request->getQueryString();

    return redirect()->to(url('/'.$city.'/second-hand'.($itemSlug ? '/'.$itemSlug : '')).($query ? '?'.$query : ''), 301);
})->where(['city' => $cityPattern, 'itemSlug' => '[A-Za-z0-9_-]+'])->name('customer.secondhand.used');
// Property for sale (owner 2026-12-12): /{city}/property-for-sale and /{city}/property-for-sale/{property}: land, plots, houses,
// flats with the owner's papers checked. 404 unless on in some zone of the city. /real-estate, /plots and /land-for-sale 301 here.
Route::get('/{city}/property-for-sale', \App\Livewire\Customer\PropertySales\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.propsale.home');
Route::get('/{city}/property-for-sale/{saleSlug}', \App\Livewire\Customer\PropertySales\Show::class)->where(['city' => $cityPattern, 'saleSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.propsale.show');
Route::get('/{city}/{alias}/{saleSlug?}', function (\Illuminate\Http\Request $request, string $city, string $alias, ?string $saleSlug = null) {
    $query = $request->getQueryString();

    return redirect()->to(url('/'.$city.'/property-for-sale'.($saleSlug ? '/'.$saleSlug : '')).($query ? '?'.$query : ''), 301);
})->where(['city' => $cityPattern, 'alias' => 'real-estate|plots|land-for-sale', 'saleSlug' => '[A-Za-z0-9_-]+'])->name('customer.propsale.alias');
// Function halls R2 (2026-11-13): /{city}/halls and /{city}/halls/{hall}. 404 while Function Halls is off for that city.
Route::get('/{city}/halls', \App\Livewire\Customer\Halls\Home::class)->where('city', $cityPattern)->middleware('page.cache')->name('customer.halls.home');
Route::get('/{city}/halls/{hallSlug}', \App\Livewire\Customer\Halls\Show::class)->where(['city' => $cityPattern, 'hallSlug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.halls.show');

// City URL architecture (2026-11-01): /{city} is the hub, each business has its own word after the city. The older
// /{city}/{slug} catalog URL permanently 301s to /{city}/services/{slug}. Future words (food, grocery, pharmacy,
// taxi, hotels, rentals) are reserved in App\Support\Seo\CityModules and 404 until they get a page.
Route::get('/{city}/services', [CityRouteController::class, 'services'])->where('city', $cityPattern)->middleware('page.cache')->name('customer.city.services');
Route::get('/{city}/services/{slug}', [CityRouteController::class, 'item'])->where(['city' => $cityPattern, 'slug' => '[A-Za-z0-9_-]+'])->middleware('page.cache')->name('customer.city.item');
Route::get('/{city}/parcel', [CityRouteController::class, 'parcel'])->where('city', $cityPattern)->middleware('page.cache')->name('customer.city.parcel');
Route::get('/{city}', [CityRouteController::class, 'city'])->where('city', $cityPattern)->middleware('page.cache')->name('customer.city.show');
Route::get('/{city}/{slug}', [CityRouteController::class, 'legacyItem'])->where(['city' => $cityPattern, 'slug' => '[A-Za-z0-9_-]+'])->name('customer.city.legacy');

// REF 1CF-CMS-ROOT-PAGES-001 - CMS pages at the site root (1callfix.com/franchise). Fallback = only
// when no other route matches, so it can never shadow a real page.
Route::fallback([PageController::class, 'cms']);
