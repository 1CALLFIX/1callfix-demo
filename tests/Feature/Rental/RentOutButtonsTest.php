<?php

namespace Tests\Feature\Rental;

use App\Livewire\Partner\ApplyForm;
use App\Livewire\Provider\Auth\Register;
use App\Models\Franchise;
use App\Models\HouseListing;
use App\Models\Provider;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\ModuleActivationService;
use App\Support\Modules;
use App\Support\PartnerPage\PartnerPageData;
use App\Support\RentalKinds;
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

    private function customer(): User
    {
        return User::create(['uuid' => (string) Str::uuid(), 'name' => 'Asha', 'phone' => '9876501234', 'role' => 'customer', 'status' => 'active', 'phone_verified_at' => now()]);
    }

    /** @return list<string> links of the "rent out" buttons of this kind on a page */
    private function buttons(string $path, string $kind): array
    {
        preg_match_all('/<a href="([^"]+)" data-rent-out="'.$kind.'"/', $this->get('/nellore/'.$path)->assertOk()->getContent(), $m);

        return array_map(fn ($u) => html_entity_decode($u), $m[1]);
    }

    public function test_each_empty_rental_page_shows_owners_the_way_in_twice_for_guests_and_customers(): void
    {
        foreach ([null, $this->customer()] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            foreach (self::PAGES as $kind => [$path, $role]) {
                $want = route('customer.partners', ['role' => $role]).'#formCard';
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
