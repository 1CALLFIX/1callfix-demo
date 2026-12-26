<?php

namespace App\Console\Commands;

use App\Models\Accommodation;
use App\Models\AccommodationType;
use App\Models\AddOn;
use App\Models\AddOnGroup;
use App\Models\FieldWorker;
use App\Models\FieldWorkerCapability;
use App\Models\HotelRatePlan;
use App\Models\HotelRoomType;
use App\Models\Franchise;
use App\Models\MarketplaceCategory;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\ServiceCategory;
use App\Models\Store;
use App\Models\User;
use App\Models\Zone;
use App\Services\AuthorizationService;
use App\Support\Modules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Owner request 2026-10-21: one test login per account type, all sharing one password, so every panel can be
 * tried out. The password is passed on the command line and never stored in git.
 *
 * Owner thumb rule 2026-10-26: every module or partner app gets its test login while it is being built, so it can
 * be walked through for real. The parcel rider (test.rider, approved, /rider/login, also takes shop deliveries) and
 * the seller (test.seller, /seller/login, an approved open "Test Shop" with one product per shop option, TEST_SHOP_PRODUCTS) and the
 * restaurant (test.restaurant, /seller/login, an approved open "Test Restaurant" with TEST_RESTAURANT_DISHES) are here; add each new
 * module's account (taxi driver, hotel, rental, grocery, ...) to ACCOUNTS the same way.
 *
 *   php artisan test-accounts create --password=... [--franchise=ID]
 *   php artisan test-accounts list
 *   php artisan test-accounts disable      (before launch: suspends them and removes their roles)
 *
 * Every test account uses an @1callfix.test email (that domain can never receive mail), which is also how list and
 * disable find them. Re-running create resets the password and roles; nothing is duplicated. No test Super Admin is
 * made on purpose: the owner already has one, and a second full-power login with a shared password only adds risk.
 */
class TestAccountsCommand extends Command
{
    public const DOMAIN = '@1callfix.test';

    protected $signature = 'test-accounts {action=list : create|list|disable} {--password= : the one password for every test account (min 8)} {--franchise= : franchise id (default: first active franchise)}';

    protected $description = 'Create, list or disable one test login per account type (customer, provider, staff roles)';

    /** key => [name, users.role, role slug or null, scope type or null, phone] */
    private const ACCOUNTS = [
        'country-admin' => ['Test Country Admin', 'country_admin', 'country_admin', 'country', '6000000101'],
        'city-admin' => ['Test City Admin', 'city_admin', 'city_admin', 'city', '6000000102'],
        'zone-admin' => ['Test Zone Admin', 'zone_manager', 'zone_admin', 'zone', '6000000103'],
        'franchise' => ['Test Franchise Owner', 'franchise_owner', 'franchise_owner', 'franchise', '6000000104'],
        'operator' => ['Test Operator', 'operator', 'operator', 'franchise', '6000000105'],
        'support' => ['Test Support', 'support', 'support', 'franchise', '6000000106'],
        'customer' => ['Test Customer', 'customer', null, null, '6000000107'],
        'provider' => ['Test Provider', 'provider', null, null, '6000000108'],
        // users.role stays 'provider' for riders (CreateParcelRiderAction); the rider is a field worker + parcel_rider.
        'rider' => ['Test Rider', 'provider', null, null, '6000000109'],
        // E-commerce Phase 1: a seller is a provider account that owns an approved, open shop (/seller/login).
        'seller' => ['Test Seller', 'provider', null, null, '6000000110'],
        // Food delivery F1 (2026-11-03): a restaurant is a seller whose store is module 'food' (/seller/login too).
        'restaurant' => ['Test Restaurant', 'provider', null, null, '6000000111'],
        // Hotels H1 (2026-11-12): a hotel is a provider account that owns an approved Accommodation (partner sign-in → /hotel).
        'hotel' => ['Test Hotel', 'provider', null, null, '6000000112'],
        // Events E1 (2026-11-13): an organiser is a provider account that owns an approved EventOrganiser (partner sign-in → /organiser).
        'organiser' => ['Test Organiser', 'provider', null, null, '6000000113'],
        // Function halls R1 (2026-11-13): a hall owner is a provider account that owns an approved Hall (partner sign-in → /venue).
        'hall' => ['Test Hall Owner', 'provider', null, null, '6000000114'],
        // Property for rent (2026-11-14): a property owner is a provider account that owns approved HouseListings (→ /venue Rental portal).
        'homeowner' => ['Test Property Owner', 'provider', null, null, '6000000115'],
        // Vehicles for rent (2026-11-18, OLX-style): a vehicle owner is a provider account that owns approved VehicleListings (→ /venue Rental portal).
        'vehicleowner' => ['Test Vehicle Owner', 'provider', null, null, '6000000116'],
        // Rent anything (2026-11-19, OLX-style): anyone with a verified mobile posts, so the renter is a plain customer
        // who owns approved RentalItems (Account → Rent out your things); test.customer browses and calls them.
        'renter' => ['Test Renter', 'customer', null, null, '6000000117'],
        // Second-hand (2026-11-19): a plain customer who posts used things for sale (Account → Second-hand).
        'secondhand' => ['Test Second-hand Owner', 'customer', null, null, '6000000118'],
        // Digital Marketing (2026-11-21): the Marketing role for the city (Social posts, Contacts & app invites, Banners,
        // Live Visitors), the access the City Operations & Marketing hire gets.
        'marketing' => ['Test Marketing', 'support', 'marketing', 'city', '6000000119'],
        // Parcel Stage 3 (goods vehicles, 2026-11-23): a mini truck driver, a rider whose vehicle is a mini truck
        // (/rider/login), so a truck booking has someone to offer it to once Super Admin prices the mini truck.
        'truckdriver' => ['Test Truck Driver', 'provider', null, null, '6000000120'],
        // Field associates (owner 2026-11-23): signs up shops; the Test Shop and Test Restaurant are credited to it, so
        // Account → My field work shows progress bars and rewards straight away (/login, then Account).
        'associate' => ['Test Field Associate', 'customer', null, null, '6000000121'],
        // Property for sale (2026-12-12): an owner with one verified farm land post, and an agent with one verified flat
        // post that this same owner said yes to (both /login, then Account → Sell land or a house).
        'propertyseller' => ['Test Property Seller', 'customer', null, null, '6000000122'],
        'propertyagent' => ['Test Property Agent', 'customer', null, null, '6000000123'],
        // Fresh section (2026-12-25): a meat and fish shop owner (/seller/login). Never switches Fresh on.
        'freshseller' => ['Test Fresh Seller', 'provider', null, null, '6000000124'],
        // Deeni services test (2026-12-26): a lady and a man Quran teacher, service partners (/provider/login) with only
        // their own Deeni category, so the walk-through shows who is offered what. Needs "deeni:pilot setup" first.
        'ladyteacher' => ['Test Lady Teacher', 'provider', null, null, '6000000125'],
        'manteacher' => ['Test Man Teacher', 'provider', null, null, '6000000126'],
    ];

    /**
     * Second-hand test posts: name => [kind, condition, price, price can be discussed, bill, can deliver, photos]. Two,
     * so the owner still has free slots under the default 5 to try posting (the phone shows "Bill available").
     */
    private const TEST_SECONDHAND_ITEMS = [
        'Test sofa set' => ['Furniture', 'Good', 6500, true, false, true, ['photo-1555041469-a586c61ea9bc', 'photo-1538688525198-9b88f6f53126', 'photo-1493663284031-b7e3aefcae8e']],
        'Test Redmi phone' => ['Mobiles and tablets', 'Like new', 7000, false, true, false, ['photo-1511707171634-5f897ff02aa9', 'photo-1598327105666-5b89351aff97', 'photo-1592899677977-9c10ca588bbd']],
    ];

    /**
     * Rent anything test items: name => [kind, condition, price, per, deposit, can deliver, photos]. Two, so the renter
     * still has one free slot under the default "3 items up at a time" to try posting a new one.
     */
    private const TEST_RENT_ITEMS = [
        'Test Sony camera' => ['Electronics and cameras', 'Like new', 800, 'Day', 5000, false, ['photo-1516035069371-29a1b244cc32', 'photo-1502920917128-1aa500764cbd', 'photo-1492691527719-9d1e07e534b4']],
        'Test party lights set' => ['Sound and lights', 'Good', 1500, 'Event', null, true, ['photo-1514525253161-7a46d19cd819', 'photo-1492684223066-81342ee5ff30', 'photo-1470229722913-7c0e2dbbafd3']],
    ];

    /** A placeholder FSSAI number for the test restaurant only (hidden from the public like every test shop). */
    public const TEST_RESTAURANT_FSSAI = '10000000000001';

    /**
     * The test restaurant's menu, one dish per thing to try (name => [what it tests, column values, add-on group]).
     * The restaurant has a ₹99 minimum order and ₹30 delivery fee, no opening hours (open whenever switched on).
     */
    private const TEST_RESTAURANT_DISHES = [
        'Test Veg Meals' => ['Veg mark, ₹120, no choices.', ['price' => 120, 'food_type' => 'veg'], null],
        'Test Masala Dosa' => ['Must pick 1 chutney (required choice).', ['price' => 80, 'food_type' => 'veg'], 'Test Choose chutney'],
        'Test Chicken Biryani' => ['Non-veg mark, ₹220, optional extras up to 2.', ['price' => 220, 'food_type' => 'non_veg'], 'Test Extras'],
        'Test Egg Fried Rice' => ['Egg mark, 10% off: paid online only.', ['price' => 150, 'food_type' => 'egg', 'discount_percent' => 10], null],
        'Test Sold Out Dish' => ['Marked sold out for today: cannot be ordered until tomorrow.', ['price' => 90, 'food_type' => 'veg', 'sold_out' => true], null],
        'Test Hidden Dish' => ['Switched off by the restaurant: seen on its menu page, never by customers.', ['price' => 100, 'food_type' => 'veg', 'is_active' => false], null],
    ];

    /** group name => [min, max, [option => price]] */
    private const TEST_RESTAURANT_GROUPS = [
        'Test Choose chutney' => [1, 1, ['Coconut chutney' => 0, 'Tomato chutney' => 0, 'Peanut chutney' => 5]],
        'Test Extras' => [0, 2, ['Extra raita' => 20, 'Boiled egg' => 15, 'Extra gravy' => 25]],
    ];

    /**
     * The test shop's products, one per option to try (name => [what it tests, column values]). The shop itself has a
     * ₹99 minimum order, ₹30 delivery fee and free delivery above ₹499 (online payment only).
     */
    private const TEST_SHOP_PRODUCTS = [
        'Test Product' => ['Plain item, ₹100.', []],
        'Test Discount Item' => ['20% off. A discount is a benefit, so a bag with this item can be paid online or from the wallet only, never cash.', ['price' => 500, 'discount_percent' => 20]],
        'Test Low Stock Item' => ['Only 3 in stock: the page says "Only 3 left" and the bag stops at 3.', ['price' => 150, 'stock' => 3]],
        'Test Out of Stock Item' => ['Stock 0: shows "Out of stock" and cannot be added to the bag.', ['price' => 200, 'stock' => 0]],
        'Test Limit 2 Item' => ['At most 2 per order. ₹80, so one alone is below the ₹99 minimum order.', ['price' => 80, 'maximum_cart_quantity' => 2]],
        'Test 18% GST Item' => ['18% GST on the invoice. ₹1000, above the free-delivery amount.', ['price' => 1000, 'tax_percent' => 18, 'stock' => 20]],
        'Test Hidden Item' => ['Switched off by the seller: seen in the seller portal, never in the shop.', ['price' => 120, 'is_active' => false]],
        'Test Awaiting Approval Item' => ['Not approved yet: waits in Admin → Products and is not in the shop.', ['price' => 130, 'is_approved' => false]],
        'Test T-Shirt' => ['Pick a size and a colour. XL costs more; M / Blue is sold out.', ['price' => 300, 'unit_value' => 1, 'unit' => 'piece', 'option_names' => ['Size', 'Colour']]],
        'Test Rice' => ['Sold by weight: 1 kg, or a 5 kg bag at its own price. 10% off (online only) on both.', ['price' => 70, 'discount_percent' => 10, 'option_names' => ['Weight']]],
    ];

    /** Product choices 2026-11-02: product name => [[options, price or null, stock], ...] for the Test Shop. */
    private const TEST_SHOP_CHOICES = [
        'Test T-Shirt' => [
            [['Size' => 'M', 'Colour' => 'Red'], null, 10], [['Size' => 'M', 'Colour' => 'Blue'], null, 0],
            [['Size' => 'L', 'Colour' => 'Red'], null, 10], [['Size' => 'L', 'Colour' => 'Blue'], null, 10],
            [['Size' => 'XL', 'Colour' => 'Red'], 350, 5], [['Size' => 'XL', 'Colour' => 'Blue'], 350, 5],
        ],
        'Test Rice' => [
            [['Weight' => '1 kg'], null, 40], [['Weight' => '5 kg'], 330, 10],
        ],
    ];

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'create' => $this->create(),
            'disable' => $this->disable(),
            'list' => $this->list(),
            default => $this->fail('Action must be create, list or disable.'),
        };
    }

    private function create(): int
    {
        $password = (string) $this->option('password');
        if (strlen($password) < 8) {
            $this->error('Pass --password=... (at least 8 characters). It is the one password for every test account.');

            return self::FAILURE;
        }

        $franchise = $this->option('franchise')
            ? Franchise::find($this->option('franchise'))
            : Franchise::where('status', 'active')->orderBy('id')->first();
        $zone = $franchise ? Zone::where('franchise_id', $franchise->id)->orderBy('id')->first() : null;
        if (! $franchise || ! $zone) {
            $this->error('No franchise with a zone found. Pass --franchise=ID of a franchise that has at least one zone.');

            return self::FAILURE;
        }

        if (app()->environment('production')) {
            $this->warn('PRODUCTION: these logins open the admin panel for '.$franchise->name.'. Use a password nobody can guess, and run "test-accounts disable" before launch.');
        }

        $scopeIds = [
            'country' => $franchise->country_id,
            'city' => $franchise->city_id,
            'zone' => $zone->id,
            'franchise' => $franchise->id,
        ];

        $rows = [];
        foreach (self::ACCOUNTS as $key => [$name, $userRole, $roleSlug, $scopeType, $phone]) {
            $email = "test.{$key}".self::DOMAIN;

            $phoneOwner = User::where('phone', $phone)->first();
            if ($phoneOwner && $phoneOwner->email !== $email) {
                $rows[] = [$key, $email, 'SKIPPED: phone '.$phone.' belongs to another user'];

                continue;
            }

            $rows[] = DB::transaction(function () use ($key, $name, $userRole, $roleSlug, $scopeType, $phone, $email, $password, $franchise, $zone, $scopeIds) {
                $user = User::firstOrNew(['email' => $email]);
                $user->forceFill([
                    'uuid' => $user->uuid ?: (string) Str::uuid(),
                    'name' => $name,
                    'phone' => $phone,
                    'password' => bcrypt($password),
                    'role' => $userRole,
                    'status' => 'active',
                    'franchise_id' => in_array($scopeType, ['zone', 'franchise', null], true) ? $franchise->id : null,
                    'zone_id' => $scopeType === 'zone' || $userRole === 'provider' ? $zone->id : null,
                    'phone_verified_at' => $user->phone_verified_at ?? now(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                if ($roleSlug) {
                    $role = Role::with('permissions')->where('slug', $roleSlug)->first();
                    if (! $role) {
                        return [$key, $email, "SKIPPED: role {$roleSlug} does not exist"];
                    }
                    if ($bad = app(AuthorizationService::class)->disallowedRestrictedPermission($role, $scopeType)) {
                        return [$key, $email, "SKIPPED: {$roleSlug} cannot be granted at {$scopeType} scope ({$bad})"];
                    }
                    RoleAssignment::where('user_id', $user->id)->delete();
                    RoleAssignment::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => $scopeType, 'scope_id' => $scopeIds[$scopeType]]);
                }

                if ($key === 'truckdriver') {
                    // Approved goods-vehicle driver: only mini truck bookings are offered to it (DispatchService).
                    $worker = FieldWorker::updateOrCreate(['user_id' => $user->id], [
                        'franchise_id' => $franchise->id,
                        'zone_id' => $zone->id,
                        'vehicle_type' => 'mini_truck',
                        'vehicle_number' => 'AP 26 TT 0001',
                        'kyc_status' => 'approved',
                        'is_active' => true,
                        'is_online' => false,
                    ]);
                    FieldWorkerCapability::firstOrCreate(['field_worker_id' => $worker->id, 'capability_type' => 'parcel_rider']);
                } elseif ($key === 'rider') {
                    // Approved, so it counts as a ready rider and Admin → Modules can switch Parcel on.
                    $worker = FieldWorker::updateOrCreate(['user_id' => $user->id], [
                        'franchise_id' => $franchise->id,
                        'zone_id' => $zone->id,
                        'kyc_status' => 'approved',
                        'is_active' => true,
                        'is_online' => false,
                    ]);
                    FieldWorkerCapability::firstOrCreate(['field_worker_id' => $worker->id, 'capability_type' => 'parcel_rider']);
                    // ...and shop deliveries, so the e-commerce walk-through has a rider.
                    FieldWorkerCapability::firstOrCreate(['field_worker_id' => $worker->id, 'capability_type' => 'commerce_delivery_rider']);
                } elseif ($key === 'seller') {
                    $this->makeTestShop($user, $franchise, $zone);
                } elseif ($key === 'freshseller') {
                    $this->makeTestFreshShop($user, $franchise, $zone);
                } elseif ($key === 'restaurant') {
                    $this->makeTestRestaurant($user, $franchise, $zone);
                } elseif ($key === 'hotel') {
                    $this->makeTestHotel($user, $franchise, $zone);
                } elseif ($key === 'organiser') {
                    $this->makeTestOrganiser($user, $franchise, $zone);
                } elseif ($key === 'hall') {
                    $this->makeTestHall($user, $franchise, $zone);
                } elseif ($key === 'homeowner') {
                    $this->makeTestHomes($user, $franchise, $zone);
                } elseif ($key === 'vehicleowner') {
                    $this->makeTestVehicles($user, $franchise, $zone);
                } elseif ($key === 'renter') {
                    $this->makeTestRentItems($user, $franchise, $zone);
                } elseif ($key === 'secondhand') {
                    $this->makeTestSecondHand($user, $franchise, $zone);
                } elseif (in_array($key, ['propertyseller', 'propertyagent'], true)) {
                    $this->makeTestPropertySale($user, $franchise, $zone, $key === 'propertyagent');
                } elseif ($key === 'associate') {
                    $this->makeTestAssociate($user, $franchise);
                } elseif ($userRole === 'provider') {
                    Provider::updateOrCreate(['user_id' => $user->id], [
                        'franchise_id' => $franchise->id,
                        'zone_id' => $zone->id,
                        'provider_type' => 'independent',
                        'kyc_status' => 'approved',
                        'is_active' => true,
                        'is_online' => false, // goes online from the provider panel, which also sends its location
                        // The general test provider never takes Deeni work: a family asking for a lady teacher must get one.
                        'skills' => match ($key) {
                            'ladyteacher' => ServiceCategory::where('external_id', 'deeni-pilot-lady')->pluck('id')->all(),
                            'manteacher' => ServiceCategory::where('external_id', 'deeni-pilot')->pluck('id')->all(),
                            default => ServiceCategory::where('is_active', true)->where(fn ($q) => $q->whereNull('external_id')->orWhereNotIn('external_id', array_keys(DeeniPilotCommand::CATEGORIES)))->pluck('id')->all(),
                        },
                    ]);
                }

                // Owner 2026-11-26: an approved ID card photo, so My ID card can be walked through at once.
                if (in_array($key, ['provider', 'rider', 'truckdriver'], true)) {
                    $this->giveTestIdCardPhoto($user);
                }

                return [$key, $email, $roleSlug ? "{$roleSlug} @ {$scopeType} #{$scopeIds[$scopeType]}" : ($key === 'rider' ? 'parcel + shop rider (approved)' : ($key === 'truckdriver' ? 'mini truck driver (approved, AP 26 TT 0001)' : ($key === 'freshseller' ? 'fresh shop (meat, fish, eggs), approved' : ($key === 'seller' ? 'seller, shop approved' : ($key === 'restaurant' ? 'restaurant, approved' : ($key === 'hotel' ? 'hotel, approved' : ($key === 'organiser' ? 'event organiser, approved, 1 event in review' : ($key === 'hall' ? 'one approved test hall of every kind' : ($key === 'homeowner' ? 'one approved test property of every kind for rent' : ($key === 'vehicleowner' ? 'one approved test vehicle of every kind for rent' : ($key === 'renter' ? 'customer with '.count(self::TEST_RENT_ITEMS).' approved Rent anything items' : ($key === 'secondhand' ? 'customer with '.count(self::TEST_SECONDHAND_ITEMS).' approved Second-hand posts' : ($key === 'associate' ? 'field associate, credited with the test shop and restaurant' : ($key === 'propertyseller' ? 'customer with 1 verified farm land for sale' : ($key === 'propertyagent' ? 'customer (agent) with 1 verified flat for sale' : $userRole)))))))))))))))];
            });
        }

        $this->info("Test accounts for franchise #{$franchise->id} {$franchise->name}, zone #{$zone->id} {$zone->name}:");
        $this->table(['Account', 'Login email', 'Access'], $rows);
        $this->line('Staff log in at /admin/login, the provider at /provider/login, the rider and the truck driver at /rider/login, the seller and the fresh seller at /seller/login, the hotel at /provider/login (opens /hotel), the organiser at /provider/login (opens /organiser), the customer, the field associate (Account → My field work), the property seller and the property agent (Account → Sell land or a house) at /login.');

        return self::SUCCESS;
    }

    /**
     * Owner 2026-11-26: a plain placeholder face photo on the app colour, approved, as the test partner's ID card photo
     * (App\Services\Partners\IdCardService::PHOTO), and sample back-of-card details (O +ve, a dummy family number), so
     * My ID card shows the card at once. Kept if already there.
     */
    private function giveTestIdCardPhoto(User $user): void
    {
        $holder = $user->fieldWorkerProfile()->first() ?? $user->providerProfile()->first();
        if (! $holder) {
            return;
        }
        if (! $holder->currentDocuments()->where('type', \App\Services\Partners\IdCardService::PHOTO)->exists()) {
            $this->makeTestIdCardPhoto($user, $holder);
        }
        $cards = app(\App\Services\Partners\IdCardService::class);
        $card = $cards->cardFor($user, $holder);
        if (! $cards->detailsComplete($card)) {
            $cards->saveDetails($card, 'O+', [['relation' => 'Brother', 'phone' => '9000000001']]);
        }
    }

    private function makeTestIdCardPhoto(User $user, Provider|FieldWorker $holder): void
    {
        $isRider = $holder instanceof FieldWorker;
        $image = imagecreatetruecolor(480, 600);
        imagefill($image, 0, 0, $isRider ? imagecolorallocate($image, 249, 115, 22) : imagecolorallocate($image, 37, 99, 235));
        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledellipse($image, 240, 230, 220, 240, $white);
        imagefilledellipse($image, 240, 560, 400, 300, $white);
        ob_start();
        imagejpeg($image, null, 85);
        $path = 'kyc/'.($isRider ? 'field-workers' : 'providers')."/{$holder->id}/".\App\Services\Partners\IdCardService::PHOTO.'/test-photo.jpg';
        \Illuminate\Support\Facades\Storage::disk('local')->put($path, (string) ob_get_clean());

        $holder->documents()->create([
            'type' => \App\Services\Partners\IdCardService::PHOTO, 'disk_path' => $path, 'original_filename' => 'test-photo.jpg',
            'mime_type' => 'image/jpeg', 'size_bytes' => \Illuminate\Support\Facades\Storage::disk('local')->size($path),
            'status' => 'approved', 'is_current' => true, 'uploaded_by' => $user->id, 'upload_source' => 'admin',
            'reviewed_at' => now(),
        ]);
    }

    /** Field associates: the test associate, active, with the Test Shop and Test Restaurant credited to it. */
    private function makeTestAssociate(User $user, Franchise $franchise): void
    {
        $associate = \App\Models\FieldAssociate::firstOrNew(['user_id' => $user->id]);
        $associate->fill(['franchise_id' => $franchise->id, 'is_active' => true, 'code' => $associate->code ?: 'FA-'.Str::random(8)])->save();
        if (str_starts_with($associate->code, 'FA-')) {
            $associate->update(['code' => \App\Models\FieldAssociate::codeFor($associate->id)]);
        }

        $owners = User::whereIn('email', ['test.seller'.self::DOMAIN, 'test.restaurant'.self::DOMAIN])->pluck('id');
        Store::whereIn('provider_id', Provider::whereIn('user_id', $owners)->select('id'))
            ->update(['field_associate_id' => $associate->id]);
    }

    /** Fresh section (2026-12-25): items by weight and by the piece. Price is for 1 kg / 1 piece. */
    private const TEST_FRESH_ITEMS = [
        'Test Mutton Curry Cut' => ['meat', 'With bone', 'weight', 900],
        'Test Mutton Boneless' => ['meat', 'Without bone', 'weight', 1100],
        'Test Mutton Keema' => ['meat', 'Fine mince', 'weight', 1000],
        'Test Paya' => ['meat', 'Cleaned', 'piece', 150],
        'Test Rohu Fish' => ['fish', 'Whole, cleaned', 'weight', 220],
        'Test Prawns' => ['fish', 'With shell', 'weight', 500],
        'Test Eggs' => ['eggs', 'Farm eggs', 'piece', 7],
    ];

    private function makeTestFreshShop(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'provider_type' => 'independent',
            'kyc_status' => 'approved', 'is_active' => true, 'is_online' => false, 'skills' => null,
        ]);
        $store = Store::withTrashed()->firstOrNew(['provider_id' => $provider->id]);
        $store->fill([
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'module' => Modules::COMMERCE, 'shop_type' => 'meat',
            'name' => $store->name ?: 'Test Fresh Shop', 'address_line' => $store->address_line ?: 'Test address, '.$zone->name,
            'lat' => $store->lat ?? $zone->center_lat ?? 0, 'lng' => $store->lng ?? $zone->center_lng ?? 0,
            'phone' => $user->phone, 'is_active' => true, 'is_open' => true, 'fssai_number' => '10000000000000', 'is_halal' => true,
            'approval_status' => 'approved', 'approved_at' => $store->approved_at ?? now(),
        ])->save();
        if ($store->trashed()) {
            $store->restore();
        }
        $store->forceFill(['fresh_on' => $store->localNow()->format('Y-m-d'), 'delivery_fee_flat' => 30])->save();
        foreach (self::TEST_FRESH_ITEMS as $name => [$tab, $description, $by, $price]) {
            $pack = \App\Support\Fresh::PACKS[$by];
            $product = Product::updateOrCreate(['store_id' => $store->id, 'name' => $name], [
                'description' => $description, 'marketplace_category_id' => MarketplaceCategory::where('fresh_tab', $tab)->value('id'),
                'price' => $price, 'tax_percent' => 0, 'stock' => 50, 'is_active' => true, 'is_approved' => true, 'option_names' => [$pack['name']],
            ]);
            foreach ($by === 'piece' ? ($tab === 'eggs' ? ['6 pieces', '12 pieces', '30 pieces'] : ['2 pieces', '4 pieces']) : $pack['start'] as $size) {
                $product->variants()->updateOrCreate(['name' => $size], [
                    'options' => [$pack['name'] => $size], 'price_override' => \App\Support\Fresh::packPrice($by, $size, $price), 'stock' => 50, 'is_active' => true,
                ]);
            }
            $product->syncStockFromChoices();
        }
    }

    /** The test seller's shop: approved, active and open, with the TEST_SHOP_PRODUCTS, so real orders can be placed. */
    private function makeTestShop(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id,
            'zone_id' => $zone->id,
            'provider_type' => 'independent',
            'kyc_status' => 'approved',
            'is_active' => true,
            'is_online' => false,
            'skills' => null,
        ]);
        $store = Store::withTrashed()->firstOrNew(['provider_id' => $provider->id]);
        $store->fill([
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'module' => Modules::COMMERCE,
            'name' => $store->name ?: 'Test Shop', 'address_line' => $store->address_line ?: 'Test address, '.$zone->name,
            'lat' => $store->lat ?? $zone->center_lat ?? 0, 'lng' => $store->lng ?? $zone->center_lng ?? 0,
            'phone' => $user->phone, 'is_active' => true, 'is_open' => true,
            'approval_status' => 'approved', 'approved_at' => $store->approved_at ?? now(),
        ])->save();
        if ($store->trashed()) {
            $store->restore();
        }
        // Owner request 2026-10-30: one shop that shows every option, for field testing. Re-running create resets the
        // shop's delivery rules and these products (stock refilled after test orders); other products are left alone.
        $store->forceFill(['minimum_order_amount' => 99, 'delivery_fee_flat' => 30, 'free_delivery_above_amount' => 499])->save();
        $categoryId = MarketplaceCategory::where('module', Modules::COMMERCE)->where('is_active', true)->orderBy('position')->value('id');
        foreach (self::TEST_SHOP_PRODUCTS as $name => [$description, $attributes]) {
            Product::updateOrCreate(['store_id' => $store->id, 'name' => $name], $attributes + [
                'description' => $description, 'marketplace_category_id' => $categoryId,
                'price' => 100, 'tax_percent' => 0, 'discount_percent' => null, 'stock' => 50,
                'maximum_cart_quantity' => null, 'is_active' => true, 'is_approved' => true,
                'option_names' => null, 'unit_value' => null, 'unit' => null,
            ]);
        }
        foreach (self::TEST_SHOP_CHOICES as $name => $rows) {
            $product = Product::where('store_id', $store->id)->where('name', $name)->first();
            foreach ($rows as [$options, $price, $stock]) {
                $product?->variants()->updateOrCreate(['name' => implode(' / ', $options)], [
                    'options' => $options, 'price_override' => $price, 'stock' => $stock, 'is_active' => true,
                ]);
            }
            $product?->syncStockFromChoices();
        }
    }

    /**
     * Food F1: the test restaurant — approved, active and open, FSSAI filled, with the TEST_RESTAURANT_DISHES and their
     * choice groups. Re-running create resets these dishes and groups; anything else on the menu is left alone.
     */
    private function makeTestRestaurant(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'provider_type' => 'independent',
            'kyc_status' => 'approved', 'is_active' => true, 'is_online' => false, 'skills' => null,
        ]);
        $store = Store::withTrashed()->firstOrNew(['provider_id' => $provider->id, 'module' => Modules::FOOD]);
        $store->fill([
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id,
            'name' => $store->name ?: 'Test Restaurant', 'address_line' => $store->address_line ?: 'Test address, '.$zone->name,
            'lat' => $store->lat ?? $zone->center_lat ?? 0, 'lng' => $store->lng ?? $zone->center_lng ?? 0,
            'phone' => $user->phone, 'is_active' => true, 'is_open' => true,
            'approval_status' => 'approved', 'approved_at' => $store->approved_at ?? now(),
        ])->save();
        if ($store->trashed()) {
            $store->restore();
        }
        $store->forceFill([
            'minimum_order_amount' => 99, 'delivery_fee_flat' => 30, 'free_delivery_above_amount' => null,
            'fssai_number' => self::TEST_RESTAURANT_FSSAI, 'cuisines' => 'South Indian, Biryani', 'cost_for_two' => 300,
            'prep_minutes' => 20, 'busy_until' => null, 'busy_extra_minutes' => null,
        ])->save();

        $groups = [];
        foreach (self::TEST_RESTAURANT_GROUPS as $groupName => [$min, $max, $options]) {
            $group = AddOnGroup::withTrashed()->firstOrNew(['store_id' => $store->id, 'name' => $groupName]);
            $group->fill(['min_select' => $min, 'max_select' => $max, 'is_active' => true])->save();
            if ($group->trashed()) {
                $group->restore();
            }
            foreach ($options as $optionName => $price) {
                $addOn = AddOn::withTrashed()->firstOrNew(['store_id' => $store->id, 'add_on_group_id' => $group->id, 'name' => $optionName]);
                $addOn->fill(['price' => $price, 'is_active' => true])->save();
                if ($addOn->trashed()) {
                    $addOn->restore();
                }
            }
            $groups[$groupName] = $group->id;
        }

        $categoryId = MarketplaceCategory::where('module', Modules::FOOD)->where('is_active', true)->orderBy('position')->value('id');
        foreach (self::TEST_RESTAURANT_DISHES as $name => [$description, $attributes, $groupName]) {
            $soldOut = (bool) ($attributes['sold_out'] ?? false);
            unset($attributes['sold_out']);
            $dish = Product::updateOrCreate(['store_id' => $store->id, 'name' => $name], $attributes + [
                'description' => $description, 'marketplace_category_id' => $categoryId,
                'tax_percent' => 0, 'discount_percent' => null, 'stock' => \App\Livewire\Seller\Products::RESTAURANT_STOCK,
                'maximum_cart_quantity' => null, 'is_active' => true, 'is_approved' => true,
                'out_of_stock_until' => $soldOut ? $store->localNow()->endOfDay()->utc() : null,
            ]);
            $dish->addOnGroups()->sync($groupName ? [$groups[$groupName] => ['position' => 0]] : []);
        }
    }

    /** Free-to-use hotel photos (Unsplash licence; their CDN is meant to be linked directly). */
    private const UNSPLASH = 'https://images.unsplash.com/';

    private const PHOTO = '?w=1600&q=80&auto=format&fit=crop';

    /**
     * The test hotel's rooms, one per option to try (name => [what it tests, rooms of this kind, adults, children,
     * beds, normal price, weekend price, meal plan, photos]).
     */
    private const TEST_HOTEL_ROOMS = [
        'Test Standard Non-AC' => ['Room only, ₹999 (0% GST band), ₹1,249 on weekend nights. One night closed on the calendar 14 days ahead.', 3, 2, 1, '1 queen bed', 999, 1249, 'room_only', ['photo-1582719478250-c89cae4dc85b', 'photo-1618773928121-c32242e63f39']],
        'Test Deluxe AC' => ['Breakfast included, ₹1,799 (5% GST), ₹2,249 on weekends, festival price ₹2,499 seven days ahead.', 2, 3, 1, '1 king bed', 1799, 2249, 'breakfast', ['photo-1631049307264-da0ec9d70304', 'photo-1611892440504-42a792e24d32']],
        'Test Family Suite' => ['All meals, 4 adults + 2 children, ₹3,499 (5% GST), ₹3,949 on weekends. Only 1 such room: "Only 1 left".', 1, 4, 2, '1 king + 2 single beds', 3499, 3949, 'full_board', ['photo-1590490360182-c33d57733427', 'photo-1578683010236-d716f9a3f461']],
    ];

    /**
     * Hotels H1/H4: the test hotel with every option filled in (owner 2026-11-12: "a test hotel with all options and
     * beautiful pics") — approved, featured, photos, facilities, house rules, GST number, three rooms (room only /
     * breakfast / all meals) with weekend prices, a festival price and a closed night. Re-running create resets all of
     * this; bookings are left alone.
     */
    private function makeTestHotel(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'provider_type' => 'independent',
            'kyc_status' => 'approved', 'is_active' => true, 'is_online' => false, 'skills' => null,
        ]);
        $hotel = Accommodation::withTrashed()->firstOrNew(['provider_id' => $provider->id]);
        $hotel->fill([
            'accommodation_type_id' => $hotel->accommodation_type_id ?: AccommodationType::where('slug', 'hotel')->value('id') ?? AccommodationType::orderBy('id')->value('id'),
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id,
            'name' => 'Test Hotel', 'address_line' => $hotel->address_line ?: 'Test address, '.$zone->name,
            'description' => "Test hotel for walk-throughs, with every option filled in.\nPool, AC rooms with hot water, Wi-Fi and a 24-hour front desk. Five minutes from the railway station.",
            'policies' => "Photo ID needed at check-in for every adult.\nNo smoking in rooms. Pets on request.",
            // Its own pin a little off the zone centre, so "location pinned" is ticked like a real hotel's.
            'lat' => (float) ($zone->center_lat ?? 0) + 0.002, 'lng' => (float) ($zone->center_lng ?? 0) + 0.002,
            'contact_phone' => $user->phone, 'contact_email' => $user->email, 'gst_number' => '37AAAAA0000A1Z5',
            'check_in_time_start' => '12:00:00', 'check_out_time' => '11:00:00',
            'cover_image' => self::UNSPLASH.'photo-1564501049412-61c2a3083791'.self::PHOTO,
            'photos' => array_map(fn ($id) => self::UNSPLASH.$id.self::PHOTO, ['photo-1542314831-068cd1dbfeeb', 'photo-1571896349842-33c89424de2d', 'photo-1551882547-ff40c63fe5fa', 'photo-1584132967334-10e028bd69f7']),
            'facilities' => \App\Support\HotelSettings::lines('hotel.amenities'),
            'is_featured' => true, 'needs_acceptance' => null, 'is_active' => true,
            'approval_status' => 'approved', 'approved_at' => $hotel->approved_at ?? now(), 'rejection_reason' => null,
        ])->save();
        if ($hotel->trashed()) {
            $hotel->restore();
        }
        foreach (self::TEST_HOTEL_ROOMS as $name => [$about, $inventory, $adults, $children, $beds, $price, $weekend, $meal, $photos]) {
            $urls = array_map(fn ($id) => self::UNSPLASH.$id.self::PHOTO, $photos);
            $room = HotelRoomType::updateOrCreate(['accommodation_id' => $hotel->id, 'name' => $name], [
                'description' => $about, 'max_adults' => $adults, 'max_children' => $children, 'bed_configuration' => $beds,
                'total_inventory' => $inventory, 'cover_image' => $urls[0], 'photos' => $urls, 'is_active' => true,
            ]);
            HotelRatePlan::updateOrCreate(['hotel_room_type_id' => $room->id, 'name' => 'Standard'], [
                'nightly_rate' => $price, 'weekend_rate' => $weekend, 'meal_plan' => $meal, 'is_active' => true,
            ]);
            // Calendar options to try: a festival price on the Deluxe room, a closed night on the Standard room.
            if ($name === 'Test Deluxe AC') {
                \App\Models\HotelRoomAvailability::updateOrCreate(['hotel_room_type_id' => $room->id, 'date' => now()->addDays(7)->toDateString()], ['price_override' => 2499]);
            }
            if ($name === 'Test Standard Non-AC') {
                \App\Models\HotelRoomAvailability::updateOrCreate(['hotel_room_type_id' => $room->id, 'date' => now()->addDays(14)->toDateString()], ['is_available' => false, 'reason' => 'blocked']);
            }
        }
    }

    /**
     * Events E1: the test organiser, approved, with one test event ("Test Year End Bash") in review and three ticket
     * types (Early Bird / Regular / Couple), so the admin approval and the portal can be walked through at once.
     * Re-running create resets the organiser and that event; other events are left alone.
     */
    private function makeTestOrganiser(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'provider_type' => 'independent',
            'kyc_status' => 'approved', 'is_active' => true, 'is_online' => false, 'skills' => null,
        ]);
        $organiser = \App\Models\EventOrganiser::updateOrCreate(['provider_id' => $provider->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'name' => 'Test Organiser',
            'about' => 'Test organiser for walk-throughs. Not a real event company.',
            'contact_phone' => $user->phone, 'address_line' => 'Test address, '.$zone->name,
            'approval_status' => 'approved', 'approved_at' => now(), 'rejection_reason' => null, 'is_active' => true,
        ]);

        $tz = app(\App\Services\TimezoneResolver::class)->platformTimezone();
        $start = now($tz)->addDays(30)->setTime(20, 0);
        $event = \App\Models\Event::firstOrNew(['event_organiser_id' => $organiser->id, 'title' => 'Test Year End Bash']);
        $event->fill([
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id,
            'slug' => $event->slug ?: \App\Models\Event::uniqueSlug('Test Year End Bash'),
            'category' => 'New Year', 'description' => "Test event for walk-throughs. DJ night with food stalls.\nNot a real event.",
            'cover_image' => self::UNSPLASH.'photo-1492684223066-81342ee5ff30?w=1600&q=80',
            'venue_name' => 'Test Venue', 'venue_address' => 'Test address, '.$zone->name,
            'starts_at' => $start->copy()->utc(), 'ends_at' => $start->copy()->addHours(5)->utc(),
            'min_age' => 18, 'terms' => 'Carry a photo ID. Test event only.',
            'status' => 'in_review', 'submitted_at' => now(), 'approved_at' => null, 'rejection_reason' => null,
        ])->save();
        foreach ([['Early Bird', 499, 50, 1, 10], ['Regular', 799, 200, 1, 0], ['Couple', 1399, 50, 2, 0]] as $i => [$name, $price, $qty, $admits, $earlyDays]) {
            \App\Models\EventTicketType::updateOrCreate(['event_id' => $event->id, 'name' => $name], [
                'price' => $price, 'quantity' => $qty, 'admits' => $admits, 'max_per_order' => 10, 'sort_order' => $i, 'is_active' => true,
                'sale_ends_at' => $earlyDays ? now($tz)->addDays($earlyDays)->endOfDay()->utc() : null,
            ]);
        }
    }

    /**
     * Function halls: the test hall owner with one approved, switched-on test hall of every kind (owner 2026-11-13: "a test
     * rental property in each category"), each with its own photos, capacity, slots and prices, so every kind can be
     * walked through. Re-running create resets these halls; other halls are left alone.
     */
    public const TEST_HALLS = [
        // name, kind, seats, standing, AC, parking, rooms, deposit, [slot => price], cover, photos
        ['Test Function Hall', 'Function hall', 400, 700, true, 40, 2, 10000, ['Full day' => 60000, 'Morning' => 35000, 'Evening' => 40000],
            'photo-1519167758481-83f550bb49b3', ['photo-1464366400600-7168b8af9bc3', 'photo-1511795409834-ef04bbd61622', 'photo-1505236858219-8359eb29e329']],
        ['Test Banquet Hall', 'Banquet hall', 250, 400, true, 25, 1, 8000, ['Lunch' => 30000, 'Dinner' => 38000],
            'photo-1519225421980-715cb0215aed', ['photo-1478146896981-b80fe463b330', 'photo-1464366400600-7168b8af9bc3', 'photo-1505236858219-8359eb29e329']],
        ['Test Convention Centre', 'Convention centre', 1500, 2500, true, 200, 6, 50000, ['Full day' => 250000, 'Morning' => 140000, 'Evening' => 160000],
            'photo-1540541338287-41700207dee6', ['photo-1505236858219-8359eb29e329', 'photo-1511795409834-ef04bbd61622', 'photo-1519167758481-83f550bb49b3']],
        ['Test Garden Lawn', 'Open lawn / garden', 600, 1000, false, 60, 0, 15000, ['Evening' => 45000, 'Full day' => 70000],
            'photo-1469371670807-013ccf25f16a', ['photo-1519225421980-715cb0215aed', 'photo-1478146896981-b80fe463b330', 'photo-1464366400600-7168b8af9bc3']],
        ['Test Party Hall', 'Party hall', 80, 120, true, 10, 0, 3000, ['Afternoon' => 8000, 'Evening' => 12000],
            'photo-1530103862676-de8c9debad1d', ['photo-1533174072545-7a4b6ad7a6c3', 'photo-1511795409834-ef04bbd61622', 'photo-1478146896981-b80fe463b330']],
        ['Test Community Hall', 'Community hall', 300, 450, false, 20, 1, 5000, ['Full day' => 18000, 'Morning' => 10000, 'Evening' => 12000],
            'photo-1497366216548-37526070297c', ['photo-1505236858219-8359eb29e329', 'photo-1464366400600-7168b8af9bc3', 'photo-1519167758481-83f550bb49b3']],
        ['Test Farmhouse Resort', 'Resort / farmhouse', 200, 350, true, 50, 8, 25000, ['Full day' => 90000, 'Evening' => 55000],
            'photo-1587271407850-8d438ca9fdf2', ['photo-1469371670807-013ccf25f16a', 'photo-1519225421980-715cb0215aed', 'photo-1530103862676-de8c9debad1d']],
    ];

    private const SLOT_TIMES = [
        'Full day' => ['06:00:00', '23:00:00'], 'Morning' => ['06:00:00', '14:00:00'], 'Afternoon' => ['12:00:00', '17:00:00'],
        'Evening' => ['17:00:00', '23:00:00'], 'Lunch' => ['10:00:00', '16:00:00'], 'Dinner' => ['18:00:00', '23:30:00'],
    ];

    private function makeTestHall(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'provider_type' => 'independent',
            'kyc_status' => 'approved', 'is_active' => true, 'is_online' => false, 'skills' => null,
        ]);
        $photo = fn (string $id) => self::UNSPLASH.$id.'?w=1600&q=80';
        foreach (self::TEST_HALLS as [$name, $kind, $seats, $standing, $ac, $parking, $rooms, $deposit, $slots, $cover, $photos]) {
            $hall = \App\Models\Hall::firstOrNew(['provider_id' => $provider->id, 'name' => $name]);
            $hall->fill([
                'franchise_id' => $franchise->id, 'zone_id' => $zone->id,
                'slug' => $hall->slug ?: \App\Models\Hall::uniqueSlug($name),
                'hall_type' => $kind, 'about' => "Test {$kind} for walk-throughs. Seats {$seats}.\nNot a real hall.",
                'address_line' => 'Test address, '.$zone->name, 'contact_phone' => $user->phone,
                'seating_capacity' => $seats, 'floating_capacity' => $standing, 'is_ac' => $ac, 'parking_cars' => $parking, 'rooms' => $rooms,
                // Owner 2026-11-14: facilities in their sections (one paid), what may come from outside, tapped rules.
                'amenities' => ['Car parking', 'VIP cars can drive up to the entrance', "Bride's room", "Groom's room", 'Grand entry for the bride and groom',
                    'Stage', 'Dining hall', 'Kitchen', 'Generator / power backup', 'Fire extinguishers', 'First aid kit', 'Lift'],
                'facility_charges' => ['Generator / power backup' => 1500],
                'outside_policy' => ['Outside food' => 'yes', 'Outside caterers / cooks' => 'yes', 'Vessels and utensils from outside' => 'fee', 'Outside decorators' => 'no'],
                'rule_list' => ['Music and loudspeakers till 10 PM', 'No fireworks inside the hall', 'No smoking inside'],
                'cover_image' => $photo($cover), 'photos' => array_map($photo, $photos),
                'rules' => 'Test hall only.', 'deposit_amount' => $deposit,
                'status' => 'approved', 'submitted_at' => now(), 'approved_at' => now(), 'rejection_reason' => null,
                'is_active' => true, 'pending_changes' => null, 'pending_requested_at' => null, 'pending_rejection' => null,
            ])->save();
            $i = 0;
            foreach ($slots as $slot => $price) {
                [$from, $to] = self::SLOT_TIMES[$slot];
                \App\Models\HallSlot::updateOrCreate(['hall_id' => $hall->id, 'name' => $slot], ['start_time' => $from, 'end_time' => $to, 'price' => $price, 'is_active' => true, 'sort_order' => $i++]);
            }
        }
    }

    /**
     * Property for rent: the test property owner with one approved, live test property of EVERY kind in Rental Settings
     * (owner 2026-11-14: "a test property in each category with all the options filled"): every kind to live in and every
     * kind for business, each with size, floor area, floor, facing, furnishing, who it is for, rent, deposit,
     * maintenance, move-in date, landmark, address, map pin, facilities from every section that fits, rules, a
     * description and its own photos. A kind the Super Admin adds later gets one too (with general details). Re-running
     * create resets them; other listings are left alone.
     */
    public const TEST_PROPERTIES = [
        // kind => [size, area, floor, furnishing, tenants, rent, deposit months, maintenance, cover, photos]
        'Flat / apartment' => ['2 BHK', 1050, '2nd floor', 'Semi-furnished', ['Family', 'Working professionals'], 12000, 2, 1500,
            'photo-1502672260266-1c1ef2d93688', ['photo-1505691938895-1758d7feb511', 'photo-1556909114-f6e7ad7d3136', 'photo-1552321554-5fefe8c9ef14']],
        'Independent house' => ['3 BHK', 1600, 'Whole building', 'Unfurnished', ['Family'], 20000, 3, 0,
            'photo-1568605114967-8130f3a36994', ['photo-1484154218962-a197022b5858', 'photo-1556911220-bff31c812dba', 'photo-1584622650111-993a426fbf0a']],
        'Villa' => ['4 BHK', 2800, 'Whole building', 'Fully furnished', ['Family', 'Company lease'], 45000, 6, 3000,
            'photo-1613490493576-7fde63acd811', ['photo-1600566752355-35792bedcfea', 'photo-1556911220-bff31c812dba', 'photo-1552321554-5fefe8c9ef14']],
        'Portion of a house' => ['1 BHK', 600, '1st floor', 'Semi-furnished', ['Family', 'Working professionals'], 7000, 2, 0,
            'photo-1484154218962-a197022b5858', ['photo-1505691938895-1758d7feb511', 'photo-1556912173-3bb406ef7e77', 'photo-1584622781564-1d987f7333c1']],
        'Single room' => ['1 RK', 180, '1st floor', 'Fully furnished', ['Bachelor men', 'Students'], 4500, 1, 0,
            'photo-1522708323590-d24dbb6b0267', ['photo-1505693416388-ac5ce068fe85', 'photo-1556912173-3bb406ef7e77', 'photo-1584622781564-1d987f7333c1']],
        'PG / hostel' => ['1 BHK', 300, '3rd floor', 'Fully furnished', ['Bachelor women', 'Working professionals', 'Students'], 6500, 1, 0,
            'photo-1555854877-bab0e564b8d5', ['photo-1540518614846-7eded433c457', 'photo-1556909172-54557c7e4fb7', 'photo-1600566752355-35792bedcfea']],
        'Farmhouse' => ['3 BHK', 4500, 'Ground floor', 'Semi-furnished', ['Family', 'Company lease'], 30000, 3, 0,
            'photo-1587271407850-8d438ca9fdf2', ['photo-1600566752355-35792bedcfea', 'photo-1484154218962-a197022b5858', 'photo-1556911220-bff31c812dba']],
        'Shop' => [null, 350, 'Ground floor', 'Unfurnished', ['Retail shop', 'Any business'], 25000, 3, 1000,
            'photo-1441986300917-64674bd600d8', ['photo-1604719312566-8912e9227c6a', 'photo-1556740758-90de374c12ad', 'photo-1534452203293-494d7ddbf7e0']],
        'Office space' => [null, 1200, '2nd floor', 'Fully furnished', ['Office', 'Any business'], 40000, 6, 2500,
            'photo-1497366216548-37526070297c', ['photo-1534452203293-494d7ddbf7e0', 'photo-1556740758-90de374c12ad', 'photo-1604719312566-8912e9227c6a']],
        'Showroom' => [null, 2200, 'Ground floor', 'Semi-furnished', ['Retail shop', 'Any business'], 80000, 6, 4000,
            'photo-1604719312566-8912e9227c6a', ['photo-1441986300917-64674bd600d8', 'photo-1556740758-90de374c12ad', 'photo-1534452203293-494d7ddbf7e0']],
        'Godown / warehouse' => [null, 5000, 'Ground floor', 'Unfurnished', ['Storage only', 'Any business'], 35000, 3, 0,
            'photo-1586528116311-ad8dd3c8310d', ['photo-1556740758-90de374c12ad', 'photo-1534452203293-494d7ddbf7e0', 'photo-1604719312566-8912e9227c6a']],
        'Whole building' => [null, 9000, 'Whole building', 'Unfurnished', ['Any business', 'Office', 'Clinic / hospital'], 150000, 10, 0,
            'photo-1486406146926-c627a92ad1ab', ['photo-1497366216548-37526070297c', 'photo-1534452203293-494d7ddbf7e0', 'photo-1556740758-90de374c12ad']],
        'Clinic / hospital space' => [null, 1500, '1st floor', 'Semi-furnished', ['Clinic / hospital'], 50000, 6, 2000,
            'photo-1519494026892-80bbd2d6fd0d', ['photo-1497366216548-37526070297c', 'photo-1534452203293-494d7ddbf7e0', 'photo-1556740758-90de374c12ad']],
    ];

    private function makeTestHomes(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'provider_type' => 'independent',
            'kyc_status' => 'approved', 'is_active' => true, 'is_online' => false, 'skills' => null,
        ]);
        $scope = array_filter(['zone_id' => $zone->id, 'franchise_id' => $franchise->id, 'city_id' => $franchise->city_id, 'country_id' => $franchise->country_id]);
        $photo = fn (string $id) => self::UNSPLASH.$id.'?w=1600&q=80';
        $settings = \App\Support\HomeSettings::class;
        $pick = fn (array $wanted, string $key) => array_values(array_intersect($wanted, $settings::listIn($key, $scope)));
        $facing = $settings::listIn('homes.facing', $scope);
        $sizes = $settings::listIn('homes.sizes', $scope);
        $furnishings = $settings::listIn('homes.furnishing', $scope);
        $floors = $settings::listIn('homes.floors', $scope);

        foreach ($settings::allTypes($scope) as $i => $kind) {
            $business = $settings::isCommercial($kind, $scope);
            [$size, $area, $floor, $furnishing, $tenants, $rent, $months, $maintenance, $cover, $photos] = self::TEST_PROPERTIES[$kind]
                ?? ($business ? [null, 1000, 'Ground floor', 'Unfurnished', ['Any business'], 30000, 3, 1000, 'photo-1441986300917-64674bd600d8', ['photo-1604719312566-8912e9227c6a', 'photo-1556740758-90de374c12ad', 'photo-1534452203293-494d7ddbf7e0']]
                    : ['2 BHK', 1000, '1st floor', 'Semi-furnished', ['Family'], 10000, 2, 1000, 'photo-1502672260266-1c1ef2d93688', ['photo-1505691938895-1758d7feb511', 'photo-1556909114-f6e7ad7d3136', 'photo-1552321554-5fefe8c9ef14']]);
            // Only values on this city's lists, so every test property is valid for the editor too.
            $size = $business ? null : (in_array($size, $sizes, true) ? $size : ($sizes[0] ?? null));
            $furnishing = in_array($furnishing, $furnishings, true) ? $furnishing : ($furnishings[0] ?? $furnishing);
            $floor = in_array($floor, $floors, true) ? $floor : ($floors[0] ?? null);
            $tenants = $pick($tenants, $business ? 'homes.business_tenants' : 'homes.tenants') ?: array_slice($settings::listIn($business ? 'homes.business_tenants' : 'homes.tenants', $scope), 0, 1);
            // Facilities: every section that fits this kind (homes skip "For business", business skips "Inside the home").
            $amenities = [];
            foreach ($settings::amenityGroups($scope) as $g) {
                if (($business && $g['title'] === 'Inside the home') || (! $business && $g['title'] === 'For business')) {
                    continue;
                }
                $amenities = array_merge($amenities, array_values(array_diff($g['items'], ['Room heater'])));
            }
            $rules = $pick($business ? ['No smoking', 'Agreement for 11 months', 'One month notice to leave']
                : ['Non-veg allowed', 'No smoking', 'Guests allowed', 'Gate closes at 10 PM', 'Agreement for 11 months', 'One month notice to leave'], 'homes.rules');

            $title = \App\Models\HouseListing::makeTitle($size, $kind, $zone->name);
            $home = \App\Models\HouseListing::firstOrNew(['provider_id' => $provider->id, 'home_type' => $kind]);
            $home->fill([
                'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'title' => $title,
                'slug' => $home->slug ?: \App\Models\HouseListing::uniqueSlug($title),
                'size' => $size, 'area' => $area, 'floor' => $floor, 'facing' => $facing[$i % max(1, count($facing))] ?? null,
                'furnishing' => $furnishing, 'tenants' => $tenants,
                'rent' => $rent, 'deposit' => $rent * $months, 'maintenance' => $maintenance ?: null,
                'available_from' => now()->addDays($i % 3 === 0 ? 0 : 7 * ($i % 3))->toDateString(),
                'landmark' => 'Near the test bus stop, '.$zone->name,
                'address_line' => 'Door 1-'.($i + 1).', Test Street, '.$zone->name.'. Not a real property.',
                'lat' => round(14.4426 + $i * 0.002, 7), 'lng' => round(79.9865 + $i * 0.002, 7),
                'amenities' => $amenities, 'rule_list' => $rules ?: null,
                'about' => "Test {$kind} for walk-throughs: every option is filled in so each part of the page can be checked.\nNot a real property.",
                'cover_image' => $photo($cover), 'photos' => array_map($photo, $photos),
                'contact_phone' => $user->phone,
                'status' => 'approved', 'submitted_at' => now(), 'approved_at' => now(), 'rejection_reason' => null,
                'is_active' => true, 'rented_at' => null, 'expires_at' => now()->addDays(365),
                'pending_changes' => null, 'pending_requested_at' => null, 'pending_rejection' => null,
            ])->save();
        }
    }

    /**
     * The test vehicle owner's vehicles (Vehicles for rent, 2026-11-18): one approved, live vehicle of every kind on the
     * Rental Settings list, each with company, model, year, fuel, gears, seats, self-drive / with driver, prices, deposit,
     * free km, landmark, pickup address, map pin, every feature, rules, a description and photos. A kind the Super Admin
     * adds later gets one too (with general details). Re-running create resets them; other listings are left alone.
     */
    public const TEST_VEHICLES = [
        // kind => [make, model, year, fuel, gears, seats, driver options, per day, per hour, deposit, free km]
        'Car' => ['Maruti Suzuki', 'Swift', 2022, 'Petrol', 'Manual', 5, ['Self-drive', 'With driver'], 1800, 250, 5000, 250],
        'SUV / jeep' => ['Mahindra', 'Scorpio', 2021, 'Diesel', 'Manual', 7, ['With driver'], 3500, 400, 10000, 300],
        'Bike / scooter' => ['Honda', 'Activa', 2023, 'Petrol', 'Automatic', 2, ['Self-drive'], 400, 80, 2000, 100],
        'Auto rickshaw' => ['Bajaj', 'RE', 2020, 'CNG', 'Manual', 4, ['With driver'], 1200, 200, 0, null],
        'Van / tempo traveller' => ['Force', 'Traveller', 2021, 'Diesel', 'Manual', 12, ['With driver'], 5500, 0, 10000, 300],
        'Mini truck' => ['Tata', 'Ace', 2022, 'Diesel', 'Manual', 2, ['With driver'], 2500, 300, 5000, 150],
        'Truck / lorry' => ['Ashok Leyland', 'Dost', 2020, 'Diesel', 'Manual', 3, ['With driver'], 6000, 0, 15000, 250],
        'Tractor' => ['Mahindra', '575 DI', 2019, 'Diesel', 'Manual', 1, ['With driver'], 2000, 600, 0, null],
        'Bus' => ['Tata', 'Starbus', 2019, 'Diesel', 'Manual', 40, ['With driver'], 12000, 0, 20000, 300],
    ];

    /** cover + three photos for every test vehicle (test only, clearly labelled "Not a real vehicle"). */
    private const TEST_VEHICLE_PHOTOS = ['photo-1549317661-bd32c8ce0db2', 'photo-1503376780353-7e6692767b70', 'photo-1494976388531-d1058494cdd8', 'photo-1492144534655-ae79c964c9d7'];

    private function makeTestVehicles(User $user, Franchise $franchise, Zone $zone): void
    {
        $provider = Provider::updateOrCreate(['user_id' => $user->id], [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'provider_type' => 'independent',
            'kyc_status' => 'approved', 'is_active' => true, 'is_online' => false, 'skills' => null,
        ]);
        $scope = array_filter(['zone_id' => $zone->id, 'franchise_id' => $franchise->id, 'city_id' => $franchise->city_id, 'country_id' => $franchise->country_id]);
        $settings = \App\Support\VehicleListingSettings::class;
        $photos = array_map(fn (string $id) => self::UNSPLASH.$id.'?w=1600&q=80', self::TEST_VEHICLE_PHOTOS);
        $fuels = $settings::listIn('vehicles.fuels', $scope);
        $gears = $settings::listIn('vehicles.transmissions', $scope);
        $hows = $settings::listIn('vehicles.driver_options', $scope);
        $min = (int) $settings::get('vehicles.min_price_day', $scope);
        $max = (int) $settings::get('vehicles.max_price_day', $scope);

        foreach ($settings::listIn('vehicles.kinds', $scope) as $i => $kind) {
            [$make, $model, $year, $fuel, $gear, $seats, $how, $day, $hour, $deposit, $km] = self::TEST_VEHICLES[$kind]
                ?? ['Test', 'Model', 2021, 'Diesel', 'Manual', 4, ['With driver'], 2000, 0, 5000, 200];
            // Only values on this city's lists, so every test vehicle is valid for the editor too.
            $fuel = in_array($fuel, $fuels, true) ? $fuel : ($fuels[0] ?? $fuel);
            $gear = in_array($gear, $gears, true) ? $gear : ($gears[0] ?? null);
            $how = array_values(array_intersect($how, $hows)) ?: array_slice($hows, 0, 1);
            $day = min(max($day, $min), $max);
            $title = \App\Models\VehicleListing::makeTitle($kind, $make, $model, $zone->name);
            $vehicle = \App\Models\VehicleListing::firstOrNew(['provider_id' => $provider->id, 'vehicle_kind' => $kind]);
            $vehicle->fill([
                'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'title' => $title,
                'slug' => $vehicle->slug ?: \App\Models\VehicleListing::uniqueSlug($title),
                'make' => $make, 'model' => $model, 'year' => $year, 'fuel' => $fuel, 'transmission' => $gear, 'seats' => $seats,
                'driver_options' => $how, 'price_day' => $day, 'price_hour' => $hour ?: null, 'deposit' => $deposit ?: null, 'km_per_day' => $km,
                'features' => $settings::listIn('vehicles.features', $scope) ?: null,
                'rule_list' => array_slice($settings::listIn('vehicles.rules', $scope), 0, 4) ?: null,
                'about' => "Test {$kind} for walk-throughs: every option is filled in so each part of the page can be checked.\nNot a real vehicle.",
                'landmark' => 'Near the test bus stop, '.$zone->name,
                'address_line' => 'Door 2-'.($i + 1).', Test Street, '.$zone->name.'. Not a real vehicle.',
                'lat' => round(14.4426 + $i * 0.002, 7), 'lng' => round(79.9865 - $i * 0.002, 7),
                'cover_image' => $photos[$i % count($photos)], 'photos' => array_values(array_diff($photos, [$photos[$i % count($photos)]])),
                'contact_phone' => $user->phone,
                'status' => 'approved', 'submitted_at' => now(), 'approved_at' => now(), 'rejection_reason' => null,
                'is_active' => true, 'expires_at' => now()->addDays(365),
                'pending_changes' => null, 'pending_requested_at' => null, 'pending_rejection' => null,
            ])->save();
        }
    }

    private function makeTestRentItems(User $user, Franchise $franchise, Zone $zone): void
    {
        $scope = array_filter(['zone_id' => $zone->id, 'franchise_id' => $franchise->id, 'city_id' => $franchise->city_id, 'country_id' => $franchise->country_id]);
        $settings = \App\Support\RentalItemSettings::class;
        $kinds = $settings::listIn('items.categories', $scope);
        $units = $settings::listIn('items.price_units', $scope);
        $conditions = $settings::listIn('items.conditions', $scope);
        $min = (int) $settings::get('items.min_price', $scope);
        $max = (int) $settings::get('items.max_price', $scope);

        foreach (self::TEST_RENT_ITEMS as $name => [$kind, $condition, $price, $unit, $deposit, $deliver, $photoIds]) {
            // Only values on this city's lists, so every test item is valid for the owner's editor too.
            $kind = in_array($kind, $kinds, true) ? $kind : ($kinds[0] ?? $kind);
            $unit = in_array($unit, $units, true) ? $unit : ($units[0] ?? $unit);
            $condition = in_array($condition, $conditions, true) ? $condition : null;
            $photos = array_map(fn (string $id) => self::UNSPLASH.$id.'?w=1600&q=80', $photoIds);
            $title = \App\Models\RentalItem::makeTitle($name, $zone->name);
            $item = \App\Models\RentalItem::firstOrNew(['user_id' => $user->id, 'name' => $name]);
            $item->fill([
                'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'title' => $title,
                'slug' => $item->slug ?: \App\Models\RentalItem::uniqueSlug($title),
                'category' => $kind, 'condition' => $condition, 'price' => min(max($price, $min), $max), 'price_unit' => $unit,
                'deposit' => $deposit, 'can_deliver' => $deliver,
                'about' => "{$name} for walk-throughs: call the owner, WhatsApp and Report can all be tried on it.\nNot a real item.",
                'landmark' => 'Near the test bus stop, '.$zone->name,
                'cover_image' => $photos[0], 'photos' => array_slice($photos, 1),
                'status' => 'approved', 'submitted_at' => now(), 'approved_at' => now(), 'rejection_reason' => null,
                'is_active' => true, 'expires_at' => now()->addDays(365), 'open_reports' => 0, 'hidden_for_reports_at' => null,
            ])->save();
        }
    }

    private function makeTestSecondHand(User $user, Franchise $franchise, Zone $zone): void
    {
        $scope = array_filter(['zone_id' => $zone->id, 'franchise_id' => $franchise->id, 'city_id' => $franchise->city_id, 'country_id' => $franchise->country_id]);
        $settings = \App\Support\RentalItemSettings::class;
        $kinds = $settings::listIn('secondhand.categories', $scope);
        $conditions = $settings::listIn('secondhand.conditions', $scope);
        $min = (int) $settings::get('secondhand.min_price', $scope);
        $max = (int) $settings::get('secondhand.max_price', $scope);

        foreach (self::TEST_SECONDHAND_ITEMS as $name => [$kind, $condition, $price, $negotiable, $bill, $deliver, $photoIds]) {
            // Only values on this city's lists, so every test post is valid for the owner's editor too.
            $kind = in_array($kind, $kinds, true) ? $kind : ($kinds[0] ?? $kind);
            $condition = in_array($condition, $conditions, true) ? $condition : null;
            $photos = array_map(fn (string $id) => self::UNSPLASH.$id.'?w=1600&q=80', $photoIds);
            $title = \App\Models\RentalItem::makeTitle($name, $zone->name, \App\Support\PostTypes::SELL);
            $item = \App\Models\RentalItem::firstOrNew(['user_id' => $user->id, 'name' => $name]);
            $item->fill([
                'deal' => \App\Support\PostTypes::SELL, 'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'title' => $title,
                'slug' => $item->slug ?: \App\Models\RentalItem::uniqueSlug($title),
                'category' => $kind, 'condition' => $condition, 'price' => min(max($price, $min), $max), 'price_unit' => null,
                'deposit' => null, 'negotiable' => $negotiable, 'has_bill' => $bill, 'can_deliver' => $deliver,
                'about' => "{$name} for walk-throughs: call the owner, WhatsApp, Report and Mark as sold can all be tried on it.
Not a real item.",
                'landmark' => 'Near the test bus stop, '.$zone->name,
                'cover_image' => $photos[0], 'photos' => array_slice($photos, 1),
                'status' => 'approved', 'submitted_at' => now(), 'approved_at' => now(), 'rejection_reason' => null,
                'is_active' => true, 'expires_at' => now()->addDays(365), 'sold_at' => null, 'open_reports' => 0, 'hidden_for_reports_at' => null,
            ])->save();
        }
    }

    /**
     * Property for sale (2026-12-12): one verified post each. The agent's owner is the test seller, who said yes by link.
     * Never switches the module on: that is the owner's own tap (Admin → Property for sale → Settings).
     */
    private function makeTestPropertySale(User $user, Franchise $franchise, Zone $zone, bool $agent): void
    {
        $model = \App\Models\PropertySale::class;
        $owner = $agent ? User::where('email', 'test.propertyseller'.self::DOMAIN)->first() : $user;
        $fields = $agent
            ? ['kind' => 'flat', 'area_value' => 1250, 'area_unit' => 'sq_ft', 'bedrooms' => 2, 'built_up_sqft' => 1250, 'facing' => 'east', 'price' => 5500000, 'survey_number' => 'TEST-12-34']
            : ['kind' => 'farm_land', 'area_value' => 2, 'area_unit' => 'acres', 'road_facing' => true, 'price' => 4000000, 'survey_number' => 'TEST-774'];
        $photos = array_map(fn (string $id) => self::UNSPLASH.$id.'?w=1600&q=80', $agent
            ? ['photo-1522708323590-d24dbb6b0267', 'photo-1502672260266-1c1ef2d93688', 'photo-1560448204-e02f11c3d0e2']
            : ['photo-1500382017468-9049fed747ef', 'photo-1500076656116-558758c991c1', 'photo-1464226184884-fa280b87c399']);
        $sale = $model::firstOrNew(['user_id' => $user->id, 'kind' => $fields['kind']]);
        $sale->fill($fields + [
            'franchise_id' => $franchise->id, 'zone_id' => $zone->id, 'posted_by' => $agent ? 'agent' : 'owner',
            'negotiable' => true, 'landmark' => 'Near the test bus stop, '.$zone->name,
            'about' => "For walk-throughs: call, WhatsApp, Report and Mark as sold can all be tried on it.\nNot a real property.",
            'cover_image' => $photos[0], 'photos' => array_slice($photos, 1),
            'owner_name' => $agent ? $owner?->name : null, 'owner_phone' => $agent ? $owner?->phone : null, 'owner_user_id' => $agent ? $owner?->id : null,
            'owner_confirm_token' => $agent ? ($sale->owner_confirm_token ?: Str::random(40)) : null,
            'owner_confirmed_at' => $agent ? now() : null, 'owner_confirmed_via' => $agent ? 'link' : null, 'owner_withdrew_at' => null, 'pending_price' => null,
            'status' => 'approved', 'rejection_reason' => null, 'submitted_at' => now(), 'checked_at' => now(), 'check_expires_at' => now()->addDays(365),
            'check_name_ok' => true, 'check_record_ok' => true, 'check_ec_ok' => ! $agent,
            'is_active' => true, 'expires_at' => now()->addDays(365), 'sold_at' => null, 'open_reports' => 0, 'hidden_for_reports_at' => null,
        ]);
        $sale->title = $model::makeTitle($sale->kind, (float) $sale->area_value, $sale->area_unit, $sale->bedrooms, $zone->name);
        $sale->slug = $sale->slug ?: $model::uniqueSlug($sale->title);
        $sale->save();
    }

    private function list(): int
    {
        $users = User::where('email', 'like', '%'.self::DOMAIN)->with('roleAssignments.role')->orderBy('id')->get();
        $this->table(['Email', 'Type', 'Status', 'Roles'], $users->map(fn (User $u) => [
            $u->email, $u->role, $u->status,
            $u->roleAssignments->map(fn ($a) => ($a->role->slug ?? '?')." @ {$a->scope_type} #{$a->scope_id}")->implode(', ') ?: '—',
        ])->all());

        return self::SUCCESS;
    }

    private function disable(): int
    {
        $users = User::where('email', 'like', '%'.self::DOMAIN)->get();
        foreach ($users as $user) {
            DB::transaction(function () use ($user) {
                RoleAssignment::where('user_id', $user->id)->delete();
                Provider::where('user_id', $user->id)->update(['is_active' => false, 'is_online' => false]);
                FieldWorker::where('user_id', $user->id)->update(['is_active' => false, 'is_online' => false]);
                Store::whereIn('provider_id', Provider::where('user_id', $user->id)->select('id'))->update(['is_active' => false, 'is_open' => false]);
                Accommodation::whereIn('provider_id', Provider::where('user_id', $user->id)->select('id'))->update(['is_active' => false]);
                \App\Models\EventOrganiser::whereIn('provider_id', Provider::where('user_id', $user->id)->select('id'))->update(['is_active' => false]);
                \App\Models\Hall::whereIn('provider_id', Provider::where('user_id', $user->id)->select('id'))->update(['is_active' => false]);
                \App\Models\HouseListing::whereIn('provider_id', Provider::where('user_id', $user->id)->select('id'))->update(['is_active' => false]);
                \App\Models\VehicleListing::whereIn('provider_id', Provider::where('user_id', $user->id)->select('id'))->update(['is_active' => false]);
                \App\Models\RentalItem::where('user_id', $user->id)->update(['is_active' => false]);
                \App\Models\PropertySale::where('user_id', $user->id)->update(['is_active' => false]);
                \App\Models\FieldAssociate::where('user_id', $user->id)->update(['is_active' => false]);
                $user->forceFill(['status' => 'suspended'])->save();
                $user->tokens()->delete();
            });
        }
        $this->info("Disabled {$users->count()} test account(s): suspended, roles removed, app tokens revoked.");

        return self::SUCCESS;
    }
}
