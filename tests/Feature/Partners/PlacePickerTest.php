<?php

namespace Tests\Feature\Partners;

use App\Livewire\Venue\HomeEditor;
use App\Models\HouseListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/** Owner 2026-12-30: "user will be not at the location always, so user can select that location from the map". */
class PlacePickerTest extends TestCase
{
    use BookingFixtureHelpers;
    use RefreshDatabase;

    public function test_every_form_that_asks_where_it_is_offers_the_map(): void
    {
        foreach (['venue/home-editor', 'venue/hall-editor', 'venue/vehicle-editor', 'organiser/event-editor', 'hotel/details', 'customer/account/property-sale-editor', 'provider/auth/register', 'seller/shop'] as $view) {
            $src = file_get_contents(resource_path("views/livewire/{$view}.blade.php"));
            $this->assertStringContainsString('<x-place-picker', $src, $view);
            $this->assertStringNotContainsString('navigator.geolocation', $src, $view);
        }
        $this->assertStringContainsString("import './place-picker';", file_get_contents(resource_path('js/app.js')));
    }

    public function test_every_editor_opens_with_the_map_button_and_only_with_a_maps_key(): void
    {
        [, , $franchise] = $this->makeFranchiseTree();
        $this->artisan('test-accounts', ['action' => 'create', '--password' => 'test-pass-123', '--franchise' => $franchise->id])->assertSuccessful();
        $pages = ['test.homeowner' => 'venue.homes.create', 'test.vehicleowner' => 'venue.vehicles.create', 'test.hall' => 'venue.halls.create', 'test.organiser' => 'organiser.events.create', 'test.hotel' => 'hotel.details'];
        foreach ($pages as $login => $route) {
            $user = User::where('email', $login.'@1callfix.test')->firstOrFail();
            config(['services.google_maps.key' => 'k']);
            $this->actingAs($user)->get(route($route))->assertOk()->assertSee('data-testid="place-map"', false)->assertSee('data-testid="place-here"', false);
            config(['services.google_maps.key' => null]);
            $this->actingAs($user)->get(route($route))->assertOk()->assertDontSee('data-testid="place-map"', false)->assertSee('data-testid="place-here"', false);
        }
    }

    public function test_sign_up_and_the_shop_use_their_own_way_of_taking_the_pin(): void
    {
        config(['services.google_maps.key' => 'k']);
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $zone->update(['center_lat' => 14.44, 'center_lng' => 79.98]);
        $this->artisan('test-accounts', ['action' => 'create', '--password' => 'test-pass-123', '--franchise' => $franchise->id])->assertSuccessful();
        $seller = User::where('email', 'test.seller@1callfix.test')->firstOrFail();
        Livewire::actingAs($seller)->test(\App\Livewire\Seller\Shop::class)
            ->assertSeeHtml('data-method="useCurrentLocationForNewAddress"')->assertSeeHtml('data-testid="place-map"')->assertDontSeeHtml('data-fill=')
            ->call('useCurrentLocationForNewAddress', 14.45, 79.99)->assertSet('lat', 14.45)->assertSee('Pin set. Tap Save');

        $src = file_get_contents(resource_path('views/livewire/provider/auth/register.blade.php'));
        $this->assertStringContainsString('method="useCurrentLocationForNewAddress" fill="address" :replace="$cityPrefill"', $src);
        $this->assertStringContainsString("if (!free())", file_get_contents(resource_path('js/place-picker.js')), 'never overwrites what was typed');
    }

    public function test_a_chosen_place_is_saved_with_the_property_and_the_map_opens_on_its_area(): void
    {
        config(['services.google_maps.key' => 'k']);
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $zone->update(['center_lat' => 14.5, 'center_lng' => 79.9]);
        $this->artisan('test-accounts', ['action' => 'create', '--password' => 'test-pass-123', '--franchise' => $franchise->id])->assertSuccessful();
        $user = User::where('email', 'test.homeowner@1callfix.test')->firstOrFail();
        $home = HouseListing::whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->oldest('id')->firstOrFail();
        $home->update(['status' => 'draft', 'zone_id' => $zone->id, 'lat' => null, 'lng' => null]);

        Livewire::actingAs($user)->test(HomeEditor::class, ['listingId' => $home->id])
            ->assertSeeHtml('data-lat="14.5')->assertDontSeeHtml('data-testid="place-saved"')
            ->set('lat', '14.4500000')->set('lng', '79.9900000')->assertSeeHtml('data-testid="place-saved"')
            ->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta(14.45, (float) $home->fresh()->lat, 0.00001);
        $this->assertEqualsWithDelta(79.99, (float) $home->fresh()->lng, 0.00001);
    }
}
