<?php

namespace Tests\Feature\Partners;

use App\Livewire\Partner\ApplyForm;
use App\Livewire\Provider\Auth\Register;
use App\Models\EventOrganiser;
use App\Models\Franchise;
use App\Models\Provider;
use App\Models\User;
use App\Models\Zone;
use App\Services\Customer\CustomerLocationContext;
use App\Services\ModuleActivationService;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\LiveCity;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\Feature\Support\ParcelOrderFixtureHelpers;
use Tests\TestCase;

/** Owner 2026-12-30: a shop, restaurant, hotel or event owner adds his own from the module's page, never by finding /partners. */
class AddYoursButtonsTest extends TestCase
{
    use BookingFixtureHelpers;
    use LiveCity;
    use MarketplaceFixtureHelpers;
    use ParcelOrderFixtureHelpers;
    use RefreshDatabase;

    /** page => [partner role, words on the button]. A new module's page goes on this list. */
    private const PAGES = [
        'shop' => ['commerce', 'Add your shop'],
        'food' => ['food', 'Add your restaurant'],
        'hotels' => ['hotel', 'Add your hotel'],
        'events' => ['events', 'Add your event'],
        'parcel' => ['parcel', 'Become a rider'],
        'services' => ['service', 'Offer your service'],
    ];

    private Franchise $franchise;

    private Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->liveCity('Nellore');
        $this->franchise = Franchise::firstOrFail();
        $this->zone = Zone::firstOrFail();
        $this->makeCategoryAndService();
        $this->activateParcelFor($this->franchise);
        $this->activateMarketplaceModuleFor($this->franchise);
        foreach ([Modules::FOOD, Modules::HOTEL, Modules::EVENTS] as $module) {
            app(ModuleActivationService::class)->setActive($module, 'franchise', $this->franchise->id, true);
        }
    }

    /** @return list<string> */
    private function links(string $path, string $role): array
    {
        preg_match_all('/<a href="([^"]+)"[^>]* data-add-yours="'.$role.'"/', $this->get('/nellore/'.$path)->assertOk()->getContent(), $m);

        return array_map(fn ($u) => html_entity_decode($u), $m[1]);
    }

    private function user(string $role = 'customer'): User
    {
        return User::create(['uuid' => (string) Str::uuid(), 'name' => 'Asha', 'phone' => '9876501234', 'role' => $role, 'status' => 'active', 'phone_verified_at' => now()]);
    }

    public function test_every_module_page_has_the_button_and_it_opens_the_sign_up_with_the_kind_picked(): void
    {
        foreach ([null, $this->user()] as $user) {
            if ($user) {
                $this->actingAs($user);
            }
            foreach (self::PAGES as $path => [$role, $words]) {
                $links = $this->links($path, $role);
                $this->assertNotEmpty($links, $path);
                $this->assertSame([route('provider.register', ['as' => $role])], array_values(array_unique($links)), $path);
                $this->get('/nellore/'.$path)->assertSee($words);
                Livewire::withQueryParams(['as' => $role])->test(Register::class)
                    ->assertSet('partnerRole', $role)->assertSet('direct', true)->assertNoRedirect();
            }
        }
    }

    public function test_an_empty_page_invites_the_first_owner_in_the_middle_too(): void
    {
        foreach (['shop', 'food', 'hotels', 'events'] as $path) {
            $this->assertCount(2, $this->links($path, self::PAGES[$path][0]), $path);
        }
    }

    public function test_staff_who_cannot_join_themselves_still_see_the_partner_page(): void
    {
        $this->actingAs($this->user('super_admin'));
        $this->assertSame(route('customer.partners', ['role' => 'hotel']).'#formCard', $this->links('hotels', 'hotel')[0]);
        Livewire::withQueryParams(['role' => 'hotel'])->test(ApplyForm::class)
            ->assertSet('role', 'hotel')->assertSet('rolePicked', true)->assertSee('data-testid="role-picked"', false);
    }

    public function test_the_form_starts_with_the_city_he_was_looking_at(): void
    {
        app(CustomerLocationContext::class)->setZone($this->zone->id);
        Livewire::withQueryParams(['role' => 'hotel'])->test(ApplyForm::class)->assertSet('cityChoice', 'nellore');
        Livewire::withQueryParams([])->test(ApplyForm::class)->assertSet('cityChoice', '');
        Livewire::withQueryParams(['as' => 'hotel'])->test(Register::class)->assertSet('address', 'Nellore')->assertSet('cityPrefill', 'Nellore');
    }

    public function test_the_long_list_of_kinds_stays_open_without_a_button(): void
    {
        Livewire::test(ApplyForm::class)->assertSet('rolePicked', false)->assertDontSee('data-testid="role-picked"', false);
        Livewire::withQueryParams(['role' => 'nonsense'])->test(ApplyForm::class)->assertSet('rolePicked', false);
    }

    public function test_someone_who_already_has_one_goes_to_his_own_app(): void
    {
        $user = $this->user('provider');
        $provider = Provider::create(['uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'franchise_id' => $this->franchise->id, 'zone_id' => $this->zone->id,
            'kyc_status' => 'approved', 'is_online' => false, 'commission_rate' => 20, 'rating_avg' => 5]);
        $store = $this->makeStore($this->franchise, $this->zone, null, ['name' => 'My Shop']);
        $store->forceFill(['provider_id' => $provider->id])->save();
        $this->actingAs($user->fresh());

        $this->assertSame(route('seller.dashboard'), $this->links('shop', 'commerce')[0]);
        $this->assertSame(route('seller.dashboard'), $this->links('food', 'food')[0]);
        $this->get('/nellore/shop')->assertSee('Open my partner app')->assertDontSee('Add your shop');
        $this->assertStringContainsString('as=hotel', $this->links('hotels', 'hotel')[0]);

        EventOrganiser::create(['provider_id' => $provider->id, 'franchise_id' => $this->franchise->id, 'zone_id' => $this->zone->id, 'name' => 'Asha Events', 'slug' => 'asha-events']);
        $this->actingAs($user->fresh());
        $this->assertSame(route('organiser.events.create'), $this->links('events', 'events')[0]);
        $this->get('/nellore/events')->assertSee('Add your event');
    }
}
