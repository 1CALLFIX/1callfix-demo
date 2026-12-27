<?php

use App\Livewire\Auth\Login;
use App\Livewire\Badges\Manage as BadgesManage;
use App\Livewire\Dashboard;
use App\Livewire\FlashSales\Manage as FlashSalesManage;
use App\Livewire\PerformanceCampaigns\Manage as PerformanceCampaignsManage;
use App\Livewire\Kyc\SupportRequests as KycSupportRequestsManage;
use App\Livewire\Bookings\Index as BookingsIndex;
use App\Livewire\Bookings\Show as BookingsShow;
use App\Livewire\Providers\Index as ProvidersIndex;
use App\Livewire\Providers\Show as ProvidersShow;
use App\Livewire\Customers\Index as CustomersIndex;
use App\Livewire\Customers\Show as CustomersShow;
use App\Livewire\Workers\Show as WorkersShow;
use App\Livewire\AllUsers\Index as AllUsersIndex;
use App\Livewire\Partners\Index as PartnersIndex;
use App\Livewire\Franchises\Manage as FranchisesManage;
use App\Livewire\FranchisePricing\Manage as FranchisePricingManage;
use App\Livewire\Geography\Manage as GeographyManage;
use App\Livewire\Seo\CityContent as SeoCityContent;
use App\Livewire\Zones\Manage as ZonesManage;
use App\Livewire\Categories\Manage as CategoriesManage;
use App\Livewire\Subcategories\Manage as SubcategoriesManage;
use App\Livewire\Services\Manage as ServicesManage;
use App\Livewire\Banners\Manage as BannersManage;
use App\Livewire\HomeSpotlight\Manage as HomeSpotlightManage;
use App\Livewire\SearchBox\Manage as SearchBoxManage;
use App\Livewire\Settings\Manage as SettingsManage;
use App\Livewire\Cms\Manage as CmsManage;
use App\Livewire\Roles\Manage as RolesManage;
use App\Livewire\Payouts\Manage as PayoutsManage;
use App\Livewire\WalletLedger\Index as WalletLedgerIndex;
use App\Livewire\Loyalty\Index as LoyaltyIndex;
use App\Livewire\Commissions\Index as CommissionsIndex;
use App\Livewire\NotificationCenter\Manage as NotificationCenterManage;
use App\Livewire\Operations\DataClear as OperationsDataClear;
use App\Livewire\Operations\Health as OperationsHealth;
use App\Livewire\Payments\Index as PaymentsIndex;
use App\Livewire\PaymentGateways\Manage as PaymentGatewaysManage;
use App\Livewire\Plans\Manage as PlansManage;
use App\Livewire\Subscriptions\Index as SubscriptionsIndex;
use App\Livewire\Chat\Manage as ChatManage;
use App\Livewire\Modules\Manage as ModulesManage;
use App\Livewire\ParcelOrders\Manage as ParcelOrdersManage;
use App\Livewire\Properties\Manage as PropertiesManage;
use App\Livewire\PropertyReservations\Manage as PropertyReservationsManage;
use App\Livewire\Vehicles\Manage as VehiclesManage;
use App\Livewire\Equipment\Manage as EquipmentManage;
use App\Livewire\RentalReservations\Manage as RentalReservationsManage;
use App\Livewire\TaxiRides\Manage as TaxiRidesManage;
use App\Livewire\Stores\Manage as StoresManage;
use App\Livewire\MarketplaceCategories\Manage as MarketplaceCategoriesManage;
use App\Livewire\Products\Manage as ProductsManage;
use App\Livewire\AddOns\Manage as AddOnsManage;
use App\Livewire\MarketplaceOrders\Manage as MarketplaceOrdersManage;
use App\Livewire\Accommodations\Manage as AccommodationsManage;
use App\Livewire\HotelReservations\Manage as HotelReservationsManage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/admin/login', Login::class)->name('admin.login');

Route::post('/admin/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect()->route('admin.login');
})->middleware('auth')->name('admin.logout');

Route::middleware(['auth', \Illuminate\Session\Middleware\AuthenticateSession::class, \App\Http\Middleware\EnsureHasAdminAccess::class])
    ->prefix('admin')
    ->group(function () {
        Route::get('/dashboard', Dashboard::class)->name('admin.dashboard');

        // Admin Inbox (owner 2026-11-30): every admin sees only their own items, so no permission slug.
        Route::get('/inbox', \App\Livewire\Inbox\Index::class)->name('admin.inbox');

        // My account — every admin edits only their OWN login details (no permission slug: it only ever touches auth()->user()).
        Route::get('/account', \App\Livewire\Account\MyAccount::class)->name('admin.account');

        // Phase 2 push — admin "Enable order alerts" opt-in toggle
        // (users.push_ops_alerts). Token registration itself is the shared
        // POST /push/token in routes/web.php.
        Route::post('/push/ops-alerts', [\App\Http\Controllers\PushTokenController::class, 'opsAlerts'])->name('admin.push.ops-alerts');

        Route::get('/bookings', BookingsIndex::class)->name('admin.bookings.index');
        Route::get('/bookings/{bookingId}', BookingsShow::class)->name('admin.bookings.show');
        Route::get('/providers', ProvidersIndex::class)->name('admin.providers.index');
        Route::get('/providers/{providerId}', ProvidersShow::class)->name('admin.providers.show');
        Route::get('/customers', CustomersIndex::class)->name('admin.customers.index');
        Route::get('/customers/{customerId}', CustomersShow::class)->name('admin.customers.show');
        // Admin → Partners (2026-10-26): People (field workers) and Businesses (providers) on one page. The old
        // Workers and Drivers lists redirect to the People tab, query string kept, so bookmarks keep working.
        Route::get('/partners', PartnersIndex::class)->name('admin.partners.index');
        // Add a partner and fill in for them (owner 2026-12-25). Permission partners.fill_details, checked in the component.
        // Change services (owner 2026-12-27): tap each partner's trades. Permission providers.review_kyc, checked in the component.
        Route::get('/partner-services', \App\Livewire\Partners\ChangeServices::class)->name('admin.partner-services');
        Route::get('/partner-setup', \App\Livewire\Partners\Setup::class)->name('admin.partner-setup');
        Route::get('/workers', fn (\Illuminate\Http\Request $request) => redirect()->route('admin.partners.index', ['tab' => 'people'] + $request->query(), 301))->name('admin.workers.index');
        Route::get('/workers/{workerId}', WorkersShow::class)->name('admin.workers.show');
        Route::get('/all-users', AllUsersIndex::class)->name('admin.all-users.index');
        // Google Play account deletion (2026-11-05): partner requests + closed accounts. Super Admin only, checked in the component.
        Route::get('/account-deletions', \App\Livewire\AccountDeletions\Index::class)->name('admin.account-deletions');
        Route::get('/drivers', fn (\Illuminate\Http\Request $request) => redirect()->route('admin.partners.index', ['tab' => 'people', 'typeFilter' => 'taxi_driver'] + $request->query(), 301))->name('admin.drivers.index');
        Route::get('/geography', GeographyManage::class)->name('admin.geography.index');
        Route::get('/seo/city-content', SeoCityContent::class)->name('admin.seo.city-content');
        // Global SEO (site name template, home, modules, business details, verification): Super Admin only, checked in the component.
        Route::get('/seo/settings', \App\Livewire\Seo\Settings::class)->name('admin.seo.settings');
        // HTTP security response headers: Super Admin only, checked in the component.
        // Google Business reviews on the home page: Super Admin only, checked in the component.
        // Provider availability + Swiggy-style shifts: Super Admin only, checked in the component.
        Route::get('/provider-availability', \App\Livewire\Providers\Availability::class)->name('admin.providers.availability');
        Route::get('/reviews/google', \App\Livewire\Reviews\GoogleSettings::class)->name('admin.reviews.google');
        Route::get('/security/headers', \App\Livewire\Security\Headers::class)->name('admin.security.headers');
        // REF 1CF-PARTNER-PAGE-001: the public /partners page's words and lists. Permission partner_page.manage, checked in the component.
        Route::get('/partner-leads', \App\Livewire\PartnerPage\Leads::class)->name('admin.partner-leads.index');
        // Field associates (owner 2026-11-23): who signed up which shop, progress bars, monthly rewards sheet.
        Route::get('/field-associates', \App\Livewire\FieldAssociates\Manage::class)->name('admin.field-associates.index');
        Route::get('/partner-page', \App\Livewire\PartnerPage\Settings::class)->name('admin.partner-page.settings');
        // Owner 2026-11-07: Super Admin only, checked against the role in each component.
        Route::get('/franchise-page', \App\Livewire\InfoPages\FranchiseSettings::class)->name('admin.franchise-page');
        Route::get('/contact-page', \App\Livewire\InfoPages\ContactSettings::class)->name('admin.contact-page');
        // Digital Marketing (owner 2026-11-21): social posts and contacts / app invites. marketing.posts.manage and
        // marketing.contacts.manage, checked in each component.
        Route::get('/marketing/posts', \App\Livewire\Marketing\SocialPosts::class)->name('admin.marketing.posts');
        Route::get('/marketing/contacts', \App\Livewire\Marketing\Contacts::class)->name('admin.marketing.contacts');
        // Automatic Facebook / Instagram posting (2026-11-22): the Super Admin approves once on Facebook.
        Route::get('/marketing/meta/connect', [\App\Http\Controllers\Admin\MetaConnectController::class, 'connect'])->name('admin.marketing.meta.connect');
        Route::get('/marketing/meta/callback', [\App\Http\Controllers\Admin\MetaConnectController::class, 'callback'])->name('admin.marketing.meta.callback');
        // Live Visitors (owner 2026-11-21): who is online, what they view and start to book. visitors.view, checked in the component.
        Route::get('/live-visitors', \App\Livewire\Insights\LiveVisitors::class)->name('admin.live-visitors');
        // Careers page (owner 2026-11-21): the jobs and the applications. Permission careers.manage, checked in each.
        Route::get('/careers', \App\Livewire\Careers\Openings::class)->name('admin.careers.openings');
        Route::get('/job-applications', \App\Livewire\Careers\Applications::class)->name('admin.careers.applications');
        Route::get('/job-applications/{application}/cv', [\App\Http\Controllers\Admin\JobApplicationCvController::class, 'show'])->name('admin.careers.cv');
        Route::get('/franchises', FranchisesManage::class)->name('admin.franchises.index');
        Route::get('/franchises/{franchiseId}/pricing', FranchisePricingManage::class)->name('admin.franchises.pricing');
        Route::get('/zones', ZonesManage::class)->name('admin.zones.index');
        Route::get('/categories', CategoriesManage::class)->name('admin.categories.index');
        Route::get('/subcategories', SubcategoriesManage::class)->name('admin.subcategories.index');
        Route::get('/services', ServicesManage::class)->name('admin.services.index');
        Route::get('/banners', BannersManage::class)->name('admin.banners.index');
        Route::get('/home-spotlight', HomeSpotlightManage::class)->name('admin.home-spotlight.index');
        // REF 1CF-HOME-CATEGORY-HERO-001: homepage opener, pictures, partner sign-up services step + limits. Super Admin only, checked in the component.
        Route::get('/homepage-signup', \App\Livewire\SiteControls\Manage::class)->name('admin.site-controls');
        // Partners part B (2026-11-12): the documents each kind of business uploads. Super Admin only, checked in the component.
        Route::get('/partner-documents', \App\Livewire\PartnerDocuments\Manage::class)->name('admin.partner-documents');
        // How-to videos (owner 2026-12-02): YouTube links for customers, partners and riders. site_controls.manage, checked in the component.
        Route::get('/help-videos', \App\Livewire\HelpVideos\Manage::class)->name('admin.help-videos');
        // Owner rule 2026-10-31: every customer-facing word, English + Telugu. Super Admin only, checked in the component.
        Route::get('/homepage-sections', \App\Livewire\HomeSections\Manage::class)->name('admin.home-sections');
        Route::get('/website-text', \App\Livewire\SiteText\Manage::class)->name('admin.site-text');
        // Owner 2026-11-07: add / switch on website languages (Tamil, Urdu, Arabic ...) without code. Super Admin only, checked in the component.
        Route::get('/languages', \App\Livewire\Languages\Manage::class)->name('admin.languages');
        Route::get('/search-box', SearchBoxManage::class)->name('admin.search-box.index');
        Route::get('/badges', BadgesManage::class)->name('admin.badges.index');
        Route::get('/flash-sales', FlashSalesManage::class)->name('admin.flash-sales.index');
        // Coupon engine C2: HQ-scope permissions coupons.view/manage/approve, re-checked in the component on every action.
        Route::get('/coupons', \App\Livewire\Coupons\Manage::class)->name('admin.coupons.index');
        Route::get('/performance-campaigns', PerformanceCampaignsManage::class)->name('admin.performance-campaigns.index');
        Route::get('/settings', SettingsManage::class)->name('admin.settings.index');
        Route::get('/cms', CmsManage::class)->name('admin.cms.index');
        Route::get('/roles', RolesManage::class)->name('admin.roles.index');
        Route::get('/payouts', PayoutsManage::class)->name('admin.payouts.index');
        Route::get('/wallet-ledger', WalletLedgerIndex::class)->name('admin.wallet-ledger.index');
        // REF 1CF-PROMPT-20260925-EARN3 — Super Admin only (enforced in the component, every action).
        Route::get('/earnings-control', \App\Livewire\EarningsControl\Manage::class)->name('admin.earnings-control.index');
        // REF 1CF-CANCEL-POLICY-001 — Super Admin only (enforced in the component, every action).
        Route::get('/cancellation-policy', \App\Livewire\CancellationPolicy\Manage::class)->name('admin.cancellation-policy.index');
        Route::get('/loyalty', LoyaltyIndex::class)->name('admin.loyalty.index');
        Route::get('/commissions', CommissionsIndex::class)->name('admin.commissions.index');
        Route::get('/franchise-earnings', \App\Livewire\Franchises\Earnings::class)->name('admin.franchise-earnings.index');
        Route::get('/franchise-insights', \App\Livewire\Franchises\Insights::class)->name('admin.franchise-insights.index');
        Route::get('/payments', PaymentsIndex::class)->name('admin.payments.index');
        // MANUAL MONEY ACTIONS — mismatch refund queue (permission payments.refund_mismatch, scoped in the component) and
        // its Super Admin-only controls (limits, thresholds, notice copy).
        Route::get('/mismatch-refunds', \App\Livewire\MismatchRefunds\Index::class)->name('admin.mismatch-refunds.index');
        // A2 — post-payment pricing disputes (permission bookings.refund_dispute, scoped in the component).
        Route::get('/booking-disputes', \App\Livewire\BookingDisputes\Index::class)->name('admin.booking-disputes.index');
        // E-commerce Phase 3b: shop returns and their refunds (approval model).
        Route::get('/shop-returns', \App\Livewire\MarketplaceReturns\Index::class)->name('admin.shop-returns.index');
        // Parcel Stage 2: protection claims and their payouts (approval model).
        Route::get('/parcel-claims', \App\Livewire\ParcelClaims\Index::class)->name('admin.parcel-claims.index');
        Route::get('/parcel-claims/{claimId}/photos/{index}', [\App\Http\Controllers\Admin\ParcelClaimPhotoController::class, 'show'])->whereNumber(['claimId', 'index'])->name('admin.parcel-claims.photo');
        Route::get('/refund-controls', \App\Livewire\RefundControls\Manage::class)->name('admin.refund-controls.index');
        Route::get('/charge-waivers', \App\Livewire\ChargeWaivers\Index::class)->name('admin.charge-waivers.index');
        // 0d — Super Admin on/off for the critical-alert emails.
        Route::get('/alert-emails', \App\Livewire\AlertEmails\Manage::class)->name('admin.alert-emails.index');
        Route::get('/payment-gateways', PaymentGatewaysManage::class)->name('admin.payment-gateways.index');
        Route::get('/notifications', NotificationCenterManage::class)->name('admin.notifications.index');
        Route::get('/plans', PlansManage::class)->name('admin.plans.index');
        Route::get('/subscriptions', SubscriptionsIndex::class)->name('admin.subscriptions.index');
        Route::get('/operations', OperationsHealth::class)->name('admin.operations.index');
        Route::get('/operations/clear-data', OperationsDataClear::class)->name('admin.operations.data-clear');
        // REF 1CF-BACKUP-RESTORE-001 — backup status, Deleted items, Restore one (permission backups.restore).
        Route::get('/operations/backup-restore', \App\Livewire\Operations\BackupRestore::class)->name('admin.operations.backup-restore');
        Route::get('/modules', ModulesManage::class)->name('admin.modules.index');
        Route::get('/parcel-orders', ParcelOrdersManage::class)->name('admin.parcel-orders.index');
        Route::get('/parcel-dashboard', \App\Livewire\ParcelOrders\Dashboard::class)->name('admin.parcel-orders.dashboard');
        Route::get('/parcel-settings', \App\Livewire\ParcelOrders\Settings::class)->name('admin.parcel-orders.settings');
        Route::get('/parcel-packs', \App\Livewire\ParcelPacks\Manage::class)->name('admin.parcel-packs.index');
        Route::get('/taxi-rides', TaxiRidesManage::class)->name('admin.taxi-rides.index');
        Route::get('/properties', PropertiesManage::class)->name('admin.properties.index');
        Route::get('/property-reservations', PropertyReservationsManage::class)->name('admin.property-reservations.index');
        Route::get('/vehicles', VehiclesManage::class)->name('admin.vehicles.index');
        Route::get('/equipment', EquipmentManage::class)->name('admin.equipment.index');
        Route::get('/rental-reservations', RentalReservationsManage::class)->name('admin.rental-reservations.index');
        Route::get('/accommodations', AccommodationsManage::class)->name('admin.accommodations.index');
        Route::get('/hotel-reservations', HotelReservationsManage::class)->name('admin.hotel-reservations.index');
        Route::get('/hotel-settings', \App\Livewire\Hotels\Settings::class)->name('admin.hotel.settings');
        // Events E1 (owner 2026-11-13): approve organisers and events; Event Settings (Super Admin only).
        Route::get('/events', \App\Livewire\Events\Manage::class)->name('admin.events.index');
        Route::get('/event-settings', \App\Livewire\Events\Settings::class)->name('admin.events.settings');
        // Function halls R1 (owner 2026-11-13): approve halls and their changes; Hall Settings (Super Admin only).
        Route::get('/halls', \App\Livewire\Halls\Manage::class)->name('admin.halls.index');
        Route::get('/hall-settings', \App\Livewire\Halls\Settings::class)->name('admin.halls.settings');
        // Property for rent (2026-11-14): approve homes and their changes; visit requests.
        Route::get('/houses-for-rent', \App\Livewire\Homes\Manage::class)->name('admin.homes.index');
        // Vehicles for rent (2026-11-18, OLX-style): approve owner vehicles and their changes.
        Route::get('/vehicles-for-rent', \App\Livewire\VehicleListings\Manage::class)->name('admin.vehicle-listings.index');
        // Rent anything (owner decision 2026-11-18, OLX-style): approve posted items, handle reports.
        Route::get('/rent-anything', \App\Livewire\RentalItems\Manage::class)->name('admin.rental-items.index');
        // Property for sale (owner 2026-12-12): check the ownership papers, handle reports; private papers; settings (Super Admin only).
        Route::get('/property-for-sale', \App\Livewire\PropertySales\Manage::class)->name('admin.property-sales.index');
        Route::get('/property-for-sale-settings', \App\Livewire\PropertySales\Settings::class)->name('admin.property-sales.settings');
        Route::get('/property-for-sale/documents/{document}', \App\Http\Controllers\Admin\PropertySaleDocumentController::class)->whereNumber('document')->name('admin.property-sales.document');
        Route::get('/hall-bookings', \App\Livewire\HallBookings\Index::class)->name('admin.hall-bookings.index');
        Route::get('/hall-damage-claims', \App\Livewire\Halls\DamageClaims::class)->name('admin.hall-damage-claims.index');
        Route::get('/stores', StoresManage::class)->name('admin.stores.index');
        // Shop ease report (owner 2026-12-06): one product in 5 min, ten in 15 min, 90% without help.
        Route::get('/shop-ease', \App\Livewire\Stores\ShopEase::class)->name('admin.shop-ease');
        Route::get('/marketplace-categories', MarketplaceCategoriesManage::class)->name('admin.marketplace-categories.index');
        Route::get('/products', ProductsManage::class)->name('admin.products.index');
        // Photos and every option of one product, for Super Admin and the franchise (owner 2026-12-24).
        Route::get('/products/{product}/edit', \App\Livewire\Products\Edit::class)->whereNumber('product')->name('admin.products.edit');
        Route::get('/change-approvals', \App\Livewire\MarketplaceOrders\ChangeApprovals::class)->name('admin.change-approvals.index');
        Route::get('/add-ons', AddOnsManage::class)->name('admin.add-ons.index');
        Route::get('/marketplace-orders', MarketplaceOrdersManage::class)->name('admin.marketplace-orders.index');
        Route::get('/shop-settings', \App\Livewire\MarketplaceOrders\Settings::class)->name('admin.marketplace-orders.settings');
        Route::get('/fresh-settings', \App\Livewire\Fresh\Settings::class)->name('admin.fresh.settings');
        Route::get('/food-settings', \App\Livewire\FoodOrders\Settings::class)->name('admin.food.settings');
        Route::get('/food-dashboard', \App\Livewire\FoodOrders\Dashboard::class)->name('admin.food.dashboard');
        Route::get('/shop-commission', \App\Livewire\MarketplaceCommission\Manage::class)->name('admin.shop-commission.index');
        Route::get('/shop-tax-report', \App\Livewire\MarketplaceOrders\TaxReport::class)->name('admin.shop-tax-report');
        Route::get('/chat', ChatManage::class)->name('admin.chat.index');
        Route::get('/chat/attachments/{messageId}', [\App\Http\Controllers\Admin\ChatAttachmentController::class, 'show'])->whereNumber('messageId')->name('admin.chat.attachments.show');
        Route::get('/kyc/support-requests', KycSupportRequestsManage::class)->name('admin.kyc.support-requests.index');
        Route::get('/kyc/documents/provider/{documentId}', [\App\Http\Controllers\Admin\KycDocumentController::class, 'providerDocument'])->whereNumber('documentId')->name('admin.kyc.documents.provider');
        Route::get('/kyc/documents/field-worker/{documentId}', [\App\Http\Controllers\Admin\KycDocumentController::class, 'fieldWorkerDocument'])->whereNumber('documentId')->name('admin.kyc.documents.field-worker');
        Route::get('/parcel-orders/safety-photos/{photoId}', [\App\Http\Controllers\Admin\ParcelSafetyPhotoController::class, 'show'])->whereNumber('photoId')->name('admin.parcel-orders.safety-photos.show');
        Route::get('/kyc/videos/{videoId}', [\App\Http\Controllers\Admin\KycDocumentController::class, 'verificationVideo'])->whereNumber('videoId')->name('admin.kyc.videos.show');
        Route::get('/documents/payments/{paymentId}', [\App\Http\Controllers\Admin\DocumentController::class, 'paymentDocument'])->name('admin.documents.payments.show');
        Route::get('/documents/bookings/{bookingId}/{kind}', [\App\Http\Controllers\Admin\DocumentController::class, 'cancellationDocument'])->name('admin.documents.bookings.cancellation');
    });
