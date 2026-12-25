<?php

namespace Tests\Feature\Partners;

use App\Livewire\Partners\Setup;
use App\Models\ActivityLog;
use App\Models\Accommodation;
use App\Models\EventOrganiser;
use App\Models\Hall;
use App\Models\HouseListing;
use App\Models\Provider;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\VehicleListing;
use App\Support\FillIn;
use App\Support\MapPin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-25: "many are willing to share details on whatsapp and we need to fill the details on the app, later they
 * will login from their mobiles ... franchisee also must do the same for their zone area".
 */
class FillInForPartnerTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private array $w;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Siraj Mutton Stall', 'shop_type' => 'meat', 'approval_status' => 'pending']);
        $owner->user->forceFill(['role' => 'provider', 'phone_verified_at' => null])->save();
        $this->w = compact('franchise', 'zone', 'owner', 'store');
        $this->staff = $this->makeUserWithPermission(FillIn::PERMISSION, 'franchise', $franchise->id);
    }

    private function form(string $kind, string $phone, array $more = [])
    {
        $page = Livewire::actingAs($this->staff)->test(Setup::class)->call('startAdding')->set('kind', $kind)->set('owner', 'Siraj Ahmed')->set('phone', $phone)
            ->set('business', 'Siraj Foods')->set('address', 'Trunk Road, Nellore')->set('zoneId', (string) $this->w['zone']->id)->set('asked', true);
        foreach ($more as $k => $v) {
            $page->set($k, $v);
        }

        return $page->call('add');
    }

    private function begin(?Store $store = null): void
    {
        $store ??= $this->w['store'];
        Livewire::actingAs($this->staff)->test(Setup::class)->call('fill_in', 'commerce', $store->id)->assertRedirect(route('seller.products', ['store' => $store->id]));
    }

    public function test_every_kind_can_be_added_and_opens_its_own_screens(): void
    {
        $stay = \App\Actions\RegisterHotelAction::joinableTypes()->first()
            ?? \App\Models\AccommodationType::create(['name' => 'Hotel', 'slug' => 'hotel']);
        $kinds = [
            'commerce' => [['shopType' => 'grocery'], Store::class], 'food' => [[], Store::class], 'hotel' => [['hotelType' => $stay->slug], Accommodation::class],
            'halls' => [[], Hall::class], 'homes' => [[], HouseListing::class], 'vehicles' => [[], VehicleListing::class], 'events' => [[], EventOrganiser::class],
        ];
        $n = 0;
        foreach ($kinds as $kind => [$more, $class]) {
            $phone = '987650010'.$n++;
            $page = $this->form($kind, $phone, $more)->assertHasNoErrors();
            $user = User::where('phone', $phone)->sole();
            $m = $class::whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->sole();
            $page->assertRedirect(FillIn::pagesFor($kind, $m)[0][1]);
            $this->assertNull($user->phone_verified_at, "$kind: nobody has proved this number yet");
            $this->assertNull($user->password);
            $this->assertFalse((bool) $m->is_active, "$kind waits for approval like any sign-up");
            $this->assertSame($kind, FillIn::kindOf($m));
            foreach (FillIn::pagesFor($kind, $m) as [$label, $url]) {
                $this->get($url)->assertOk()->assertSee('You are filling in for')->assertDontSee('partner-bottom-nav', false)->assertDontSee('Sign out');
            }
            $this->assertAuthenticatedAs($this->staff);
        }
        $this->assertSame('grocery', Store::where('module', 'commerce')->latest('id')->first()->shop_type);
    }

    public function test_a_real_save_goes_to_the_shop_under_the_staff_name_and_they_stay_signed_in_as_themselves(): void
    {
        $this->begin();
        $html = $this->get(route('seller.shop', ['store' => $this->w['store']->id]))->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $found);
        $snapshot = collect($found[1])->map(fn ($s) => html_entity_decode($s, ENT_QUOTES))->first(fn ($s) => json_decode($s, true)['memo']['name'] === 'seller.shop');
        $this->assertNotNull($snapshot);

        // A real Livewire tap over HTTP, so the middleware is applied the way it is in a browser.
        $tap = fn () => $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), ['_token' => csrf_token(),
            'components' => [['snapshot' => $snapshot, 'updates' => ['description' => 'Fresh mutton every morning', 'addressLine' => 'Trunk Road, Nellore'], 'calls' => [['path' => '', 'method' => 'save', 'params' => []]]]]]);
        $tap()->assertOk();
        $this->assertSame('Fresh mutton every morning', $this->w['store']->fresh()->description);
        $log = ActivityLog::where('description', 'Seller updated shop details')->latest('id')->first();
        $this->assertSame($this->staff->id, $log->causer_id, 'the log names the person who really did it');
        $this->assertSame($this->w['owner']->user_id, $log->properties['filled_in_for_user']);
        $this->assertAuthenticatedAs($this->staff);
        $this->assertNull($this->w['owner']->user->fresh()->last_seen_at, 'the owner is not shown as online');

        // Permission taken away in the middle: the next tap is refused.
        $this->staff->roleAssignments()->delete();
        app()->forgetInstance(\App\Services\AuthorizationService::class);
        $this->actingAs($this->staff->fresh());
        app('livewire')->flushState(); // a new request on a real server
        $tap()->assertForbidden();
    }

    public function test_money_orders_and_other_pages_stay_closed(): void
    {
        $this->begin();
        foreach (['seller.dashboard', 'seller.orders', 'seller.earnings', 'seller.payment-accounts', 'seller.request-payout', 'seller.more', 'seller.certificate'] as $route) {
            $this->get(route($route))->assertRedirect(route('admin.partner-setup'));
        }
        foreach (['bookings', 'orders', 'earnings', 'payment-accounts', 'request-payout', 'visits', 'gate', 'more', 'dashboard'] as $word) {
            $this->assertEmpty(collect(app('router')->getRoutes())->map->getName()->filter(fn ($n) => $n && FillIn::opens($n) && str_contains($n, $word)), $word);
        }
        // Back on the admin page = done; the partner's screens are closed again.
        $this->get(route('admin.partner-setup'));
        $this->get(route('seller.products'))->assertForbidden();
    }

    public function test_only_the_own_area_and_never_a_team_member(): void
    {
        [, , $otherFranchise, $otherZone] = $this->makeFranchiseTree();
        $far = $this->makeStore($otherFranchise, $otherZone, $this->makeStoreOwner($otherFranchise, $otherZone), ['name' => 'Far Away Shop']);
        $page = Livewire::actingAs($this->staff)->test(Setup::class)->assertSee('Siraj Mutton Stall')->assertDontSee('Far Away Shop');
        $page->call('fill_in', 'commerce', $far->id)->assertNotFound();
        Livewire::actingAs($this->staff)->test(Setup::class)->call('editPlace', 'commerce', $far->id)->assertNotFound();
        $this->form('events', '9876500200', ['zoneId' => (string) $otherZone->id])->assertHasErrors('zoneId');

        // One owner, a shop here and one elsewhere: not from here, because their screens would show both.
        $elsewhere = $this->makeStore($otherFranchise, $otherZone, $this->w['owner'], ['name' => 'Second Shop']);
        Livewire::actingAs($this->staff)->test(Setup::class)->call('fill_in', 'commerce', $this->w['store']->id)->assertSee('outside your area')->assertNoRedirect();
        $elsewhere->forceDelete();

        $this->grantPermission($this->w['owner']->user, 'stores.manage', 'franchise', $this->w['franchise']->id);
        Livewire::actingAs($this->staff)->test(Setup::class)->call('fill_in', 'commerce', $this->w['store']->id)->assertSee('team member')->assertNoRedirect();
        $this->assertFalse(FillIn::active());

        Livewire::actingAs($this->makeUserWithPermission('stores.manage', 'franchise', $this->w['franchise']->id))->test(Setup::class)->assertForbidden();
    }

    public function test_super_admin_switch_and_the_time_limit_end_it(): void
    {
        $this->begin();
        $this->travel(FillIn::HOURS + 1)->hours();
        $this->get(route('seller.shop'))->assertRedirect(route('admin.partner-setup'));
        $this->travelBack();
        $this->begin();
        Livewire::actingAs($this->staff)->test(Setup::class)->call('toggleSwitch')->assertForbidden();
        Livewire::actingAs($this->makeSuperAdmin())->test(Setup::class)->call('toggleSwitch');
        $this->assertSame('0', (string) Setting::get(FillIn::SWITCH));
        $this->actingAs($this->staff)->get(route('seller.shop'))->assertForbidden();
        $this->form('events', '9876500201')->assertHasErrors('kind');
    }

    public function test_the_form_asks_for_real_details_in_plain_words(): void
    {
        $this->form('commerce', '9999999999', ['shopType' => 'grocery'])->assertHasErrors('phone');
        $this->form('commerce', '9876500202')->assertHasErrors('shopType');
        $this->form('events', '9876500202', ['asked' => false])->assertHasErrors('asked');
        $this->form('service', '9876500202')->assertHasErrors('skills');
        $this->form('commerce', (string) $this->w['owner']->user->phone, ['shopType' => 'grocery'])->assertHasErrors('phone');
        $this->assertSame(1, Store::count());

        // Someone who already uses the app as a customer keeps their account; the business is added to it.
        $customer = User::factory()->create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'role' => 'customer', 'status' => 'active', 'phone' => '9876500203', 'name' => 'Their Own Name', 'phone_verified_at' => now()->subYear()]);
        $this->form('events', '9876500203')->assertHasNoErrors();
        $this->assertSame('Their Own Name', $customer->fresh()->name);
        $this->assertNotNull($customer->fresh()->phone_verified_at);
        $this->assertSame($customer->id, EventOrganiser::sole()->provider->user_id);
    }

    public function test_the_number_can_be_corrected_until_the_owner_has_proved_it(): void
    {
        $user = $this->w['owner']->user;
        $user->forceFill(['phone' => '9999999999', 'email' => 'test.meatseller@1callfix.test', 'password' => Hash::make('shared-secret')])->save();
        $this->w['store']->update(['phone' => '9999999999']);
        $edit = fn () => Livewire::actingAs($this->staff)->test(Setup::class)->call('editPlace', 'commerce', $this->w['store']->id);
        $edit()->set('phone', '9876500204')->set('owner', 'Siraj')->set('address', 'Pogathota, Nellore')->call('savePlace')->assertHasNoErrors();
        $user->refresh();
        $this->assertSame(['9876500204', 'Siraj', null, null], [$user->phone, $user->name, $user->email, $user->password], 'the old shared sign-in stops working');
        $this->assertSame(['9876500204', 'Pogathota, Nellore'], array_values($this->w['store']->fresh()->only(['phone', 'address_line'])));

        // The owner signs in with a code: proven, and the team can no longer change it.
        $firebase = new \Tests\Support\FakeFirebaseTokenVerifier;
        $this->app->instance(\App\Contracts\FirebaseTokenVerifier::class, $firebase);
        auth()->logout();
        Livewire::test(\App\Livewire\Seller\Auth\Login::class)->set('phone', '9876500204')->call('phoneTokenReceived', $firebase->issuePhoneToken('+919876500204'))->assertRedirect(route('seller.dashboard'));
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $edit()->assertSee('only they can change it')->set('phone', '9876500205')->call('savePlace');
        $this->assertSame('9876500204', $user->fresh()->phone);
    }

    public function test_a_place_is_read_from_what_people_paste(): void
    {
        $this->assertSame([14.4426, 79.9865], MapPin::fromText('https://maps.google.com/?q=14.4426,79.9865'));
        $this->assertSame([14.4501, 79.9902], MapPin::fromText('https://www.google.com/maps/place/Shop/@14.4400,79.9800,17z/data=!3m1!4b1!4m5!3d14.4501!4d79.9902'));
        $this->assertSame([14.4426, 79.9865], MapPin::fromText('14.4426, 79.9865'));
        $this->assertNull(MapPin::fromText('https://maps.app.goo.gl/abc123'));
        $this->assertNull(MapPin::fromText('near the big temple'));
    }
}
