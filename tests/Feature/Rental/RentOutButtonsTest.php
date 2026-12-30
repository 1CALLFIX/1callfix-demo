<?php

namespace Tests\Feature\Rental;

use App\Livewire\Customer\Account\RentOutStart;
use App\Livewire\Partner\ApplyForm;
use App\Livewire\Provider\Auth\Register;
use App\Livewire\Venue\HomeEditor;
use App\Models\Franchise;
use App\Models\Hall;
use App\Models\HouseListing;
use App\Models\Provider;
use App\Models\Setting;
use App\Models\User;
use App\Models\VehicleListing;
use App\Models\Zone;
use App\Services\Kyc\KycDocumentService;
use App\Services\ModuleActivationService;
use App\Support\Modules;
use App\Support\PartnerPage\PartnerPageData;
use App\Support\RentalDocuments;
use App\Support\RentalKinds;
use App\Support\RentOut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Support\LiveCity;
use Tests\TestCase;

/** Owner 2026-12-30: "rent a property, a function hall, a car: I am unable to find anything" to add one. */
class RentOutButtonsTest extends TestCase
{
    use LiveCity;
    use RefreshDatabase;

    private Franchise $franchise;

    private Zone $zone;

    private const PAGES = ['properties' => ['property', 'homes'], 'vehicles' => ['vehicles', 'vehicles'], 'halls' => ['halls', 'halls']];

    private const FORMS = ['properties' => 'venue.homes.create', 'vehicles' => 'venue.vehicles.create', 'halls' => 'venue.halls.create'];

    protected function setUp(): void
    {
        parent::setUp();
        $city = $this->liveCity('Nellore');
        $this->franchise = Franchise::where('city_id', $city->id)->firstOrFail();
        $this->zone = Zone::where('franchise_id', $this->franchise->id)->firstOrFail();
        app(ModuleActivationService::class)->setActive(Modules::RENTAL, 'franchise', $this->franchise->id, true);
        // As on the live site: vehicles and "rent anything" are on for the one area only, never for the country.
        foreach ([RentalKinds::VEHICLES, RentalKinds::ITEMS] as $kind) {
            Setting::set(RentalKinds::key($kind), '1', 'zone', $this->zone->id);
        }
    }

    private function customer(string $phone = '9876501234'): User
    {
        return User::create(['uuid' => (string) Str::uuid(), 'name' => 'Asha', 'phone' => $phone, 'role' => 'customer', 'status' => 'active', 'phone_verified_at' => now()]);
    }

    /** @return list<string> links of the "rent out" buttons of this kind on a page */
    private function buttons(string $path, string $kind): array
    {
        preg_match_all('/<a href="([^"]+)"[^>]* data-rent-out="'.$kind.'"/', $this->get('/nellore/'.$path)->assertOk()->getContent(), $m);

        return array_map(fn ($u) => html_entity_decode($u), $m[1]);
    }

    public function test_each_empty_rental_page_shows_owners_the_way_in_twice_for_guests_and_customers(): void
    {
        foreach ([null, $this->customer()] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            foreach (self::PAGES as $kind => [$path]) {
                $want = route('customer.rent-out.start', $kind);
                $this->assertSame([$want, $want], $this->buttons($path, $kind), $kind);
            }
        }
    }

    public function test_the_rentals_page_has_one_button_for_every_kind_live_there(): void
    {
        foreach (['properties', 'vehicles', 'halls', 'items'] as $kind) {
            $this->assertCount(1, $this->buttons('rentals', $kind), $kind);
        }
        $this->assertSame([route('customer.rent-items.create')], $this->buttons('rentals', 'items'));
    }

    public function test_an_owner_who_already_has_a_rental_goes_straight_to_the_add_form(): void
    {
        $user = $this->customer();
        $provider = Provider::create(['uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'franchise_id' => $this->franchise->id, 'zone_id' => $this->zone->id,
            'kyc_status' => 'approved', 'is_online' => false, 'commission_rate' => 20, 'rating_avg' => 5]);
        HouseListing::create(['provider_id' => $provider->id, 'franchise_id' => $this->franchise->id, 'zone_id' => $this->zone->id, 'title' => 'Flat', 'slug' => 'flat-1', 'status' => 'draft', 'is_active' => false]);
        $this->actingAs($user);

        foreach (['properties' => ['property', 'venue.homes.create'], 'vehicles' => ['vehicles', 'venue.vehicles.create'], 'halls' => ['halls', 'venue.halls.create']] as $kind => [$path, $form]) {
            $this->assertSame(route($form), $this->buttons($path, $kind)[0]);
            $this->get(route($form))->assertOk();
        }
    }

    public function test_one_tap_on_the_area_opens_the_add_form_without_documents(): void
    {
        $this->get(route('customer.rent-out.start', 'vehicles'))->assertRedirect(); // sign in first
        foreach (['properties' => [HouseListing::class, 'venue.homes.edit'], 'vehicles' => [VehicleListing::class, 'venue.vehicles.edit'], 'halls' => [Hall::class, 'venue.halls.edit']] as $kind => [$model, $form]) {
            $user = $this->customer('98765012'.strlen($kind).'0');
            $this->actingAs($user);
            $this->get(route('customer.rent-out.start', $kind))->assertOk()->assertSee('No documents needed');
            $page = Livewire::test(RentOutStart::class, ['kind' => $kind]);
            if ($kind === 'halls') {
                $page->call('start', $this->zone->id)->assertHasErrors('hallName')->set('hallName', 'Sri Lakshmi Hall');
            }
            $page->call('start', 999999)->assertHasErrors('zone');
            $page->call('start', $this->zone->id);
            $draft = $model::whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->sole();
            $page->assertRedirect(route($form, $draft->id));
            $this->assertSame(['draft', false], [$draft->status, (bool) $draft->is_active]);
            $this->actingAs($user->fresh()); // the next request reads the account again
            $this->get(route($form, $draft->id))->assertOk();
            $this->get(route('venue.dashboard'))->assertOk()->assertDontSee('data-testid="join-banner"', false)->assertDontSee('data-testid="my-documents"', false);
            // A second tap never makes a second draft.
            $this->get(route('customer.rent-out.start', $kind))->assertRedirect(route(self::FORMS[$kind]));
            $page->call('start', $this->zone->id);
            $this->assertSame(1, $model::whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->count());
        }
    }

    public function test_an_unverified_mobile_or_a_closed_area_cannot_start(): void
    {
        $user = $this->customer();
        $user->forceFill(['phone_verified_at' => null])->save();
        $this->actingAs($user);
        Livewire::test(RentOutStart::class, ['kind' => 'properties'])->assertSee('verify your mobile')->call('start', $this->zone->id)->assertNoRedirect();
        $this->assertSame(0, Provider::count());

        $user->forceFill(['phone_verified_at' => now()])->save();
        Setting::set(RentalKinds::key(RentalKinds::VEHICLES), '0', 'zone', $this->zone->id);
        Livewire::test(RentOutStart::class, ['kind' => 'vehicles'])->call('start', $this->zone->id)->assertHasErrors('zone');
        $this->assertSame(0, Provider::count());
    }

    private function readyHome(User $user): HouseListing
    {
        RentOut::start('properties', $user, $this->zone);
        $home = HouseListing::sole();
        $home->update(['home_type' => 'Flat', 'size' => '2 BHK', 'furnishing' => 'Semi furnished', 'tenants' => ['Family'], 'rent' => 12000, 'available_from' => now()->toDateString(),
            'address_line' => '12 Main Road, Nellore', 'cover_image' => 'a.jpg', 'photos' => ['b.jpg', 'c.jpg', 'd.jpg', 'e.jpg']]);

        return $home;
    }

    public function test_sending_works_without_documents_and_tells_the_team(): void
    {
        $admin = User::create(['uuid' => (string) Str::uuid(), 'name' => 'Boss', 'phone' => '9000000001', 'role' => 'super_admin', 'status' => 'active']);
        $user = $this->customer();
        $this->actingAs($user);
        $home = $this->readyHome($user);
        Livewire::test(HomeEditor::class, ['listingId' => $home->id])->call('submit')->assertHasNoErrors();
        $this->assertSame('in_review', $home->fresh()->status);
        $this->assertDatabaseHas('admin_inbox', ['user_id' => $admin->id, 'kind' => 'rental_to_check', 'subject_id' => $home->id]);
    }

    public function test_the_switch_asks_for_documents_later(): void
    {
        $this->mock(KycDocumentService::class, fn ($m) => $m->shouldReceive('missingRequiredForSubmission')->andReturn(['id_proof']));
        $user = $this->customer();
        $this->actingAs($user);
        $home = $this->readyHome($user);
        $provider = $home->provider;
        $this->assertFalse(RentalDocuments::askedOf($provider));
        Setting::set(RentalDocuments::SETTING, '1');
        $this->assertTrue(RentalDocuments::askedOf($provider));
        Livewire::test(HomeEditor::class, ['listingId' => $home->id])->call('submit')->assertHasErrors('home');
        $this->assertSame('draft', $home->fresh()->status);
    }

    public function test_a_service_partner_with_a_rental_is_still_asked_for_documents(): void
    {
        $user = $this->customer();
        $home = $this->readyHome($user);
        $home->provider->update(['skills' => [1]]);
        $this->assertTrue(RentalDocuments::askedOf($home->provider->fresh()));
    }

    public function test_vehicle_owners_can_join_while_vehicles_is_on_in_one_area_only(): void
    {
        $card = fn (string $code) => collect(PartnerPageData::roles())->firstWhere('code', $code);
        $this->assertTrue($card('vehicles')['hands_off']);
        Setting::set(RentalKinds::key(RentalKinds::EQUIPMENT), '1', 'zone', $this->zone->id);
        $this->assertNull($card('rental'), 'equipment has no sign-up of its own');

        Setting::set(RentalKinds::key(RentalKinds::VEHICLES), '0', 'zone', $this->zone->id);
        $this->assertNull($card('vehicles'));
    }

    public function test_a_signed_in_customer_gets_from_the_button_to_the_right_sign_up(): void
    {
        $user = $this->customer();
        $this->actingAs($user);
        foreach (['homes', 'halls', 'vehicles'] as $role) {
            Livewire::withQueryParams(['role' => $role])->test(ApplyForm::class)->assertSet('role', $role)->assertSet('name', 'Asha')
                ->set('cityChoice', 'nellore')->set('consent', true)->call('submit')->assertHasNoErrors()->assertSet('outcome', 'handoff');
            Livewire::test(Register::class)->assertSet('partnerRole', $role)->assertNoRedirect();
        }
    }
}
