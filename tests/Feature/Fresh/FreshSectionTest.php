<?php

namespace Tests\Feature\Fresh;

use App\Actions\CreateMarketplaceOrderAction;
use App\Livewire\Customer\Fresh\Home as FreshHome;
use App\Livewire\Customer\Home as CustomerHome;
use App\Livewire\Customer\Shop\Home as ShopHome;
use App\Livewire\Fresh\Settings as FreshSettingsPage;
use App\Livewire\Seller\Dashboard;
use App\Livewire\Seller\Products;
use App\Livewire\Seller\Shop;
use App\Livewire\Stores\Manage as StoresManage;
use App\Models\CartItem;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceReturn;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Services\Customer\ShopSearch;
use App\Services\GuestShopCart;
use App\Services\Marketplace\MarketplaceReturnService;
use App\Support\Fresh;
use App\Support\ShopTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Fresh section (owner 2026-12-25): vegetables, fruits, meat, fish and eggs. "Everything is controlled by superadmin,
 * on/off all the fresh section": off = nothing of it anywhere; each part has its own switch, per city area if wanted.
 */
class FreshSectionTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        [$country, $city, $franchise, $zone] = $this->makeFranchiseTree();
        $city->update(['slug' => 'nellore', 'is_active' => true]);
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Siraj Mutton Stall', 'shop_type' => 'meat', 'fssai_number' => '12345678901234', 'is_open' => true]);
        $this->w = compact('city', 'franchise', 'zone', 'owner', 'store');
    }

    private function item(string $name, string $tab, float $perUnit = 900, ?Store $store = null, string $by = 'weight'): Product
    {
        $p = $this->makeProduct($store ?? $this->w['store'], [
            'name' => $name, 'price' => $perUnit, 'marketplace_category_id' => MarketplaceCategory::where('fresh_tab', $tab)->value('id'),
            'option_names' => [Fresh::PACKS[$by]['name']], 'is_active' => true, 'is_approved' => true,
        ]);
        foreach (Fresh::PACKS[$by]['start'] as $size) {
            $p->variants()->create(['name' => $size, 'options' => [Fresh::PACKS[$by]['name'] => $size], 'price_override' => Fresh::packPrice($by, $size, $perUnit), 'stock' => 5, 'is_active' => true]);
        }
        $p->refresh()->syncStockFromChoices();

        return $p->fresh();
    }

    private function vegShop(): Store
    {
        $f = $this->w['franchise'];

        return $this->makeStore($f, $this->w['zone'], $this->makeStoreOwner($f, $this->w['zone']), ['name' => 'Green Basket', 'shop_type' => 'produce', 'fssai_number' => '12345678901235', 'is_open' => true]);
    }

    private function on(): void
    {
        Setting::set('fresh.enabled', '1');
        Setting::set('fresh.shops_can_join', '1');
    }

    public function test_switched_off_means_nothing_of_it_is_anywhere(): void
    {
        $mutton = $this->item('Curry Cut', 'meat');
        $this->get('/nellore/fresh')->assertNotFound();
        $this->get('/nellore/shop/'.$this->w['store']->slug)->assertNotFound();
        $this->get('/nellore/shop')->assertOk()->assertDontSee('Siraj Mutton Stall')->assertDontSee('Curry Cut');
        $this->get('/')->assertOk()->assertDontSee('home-fresh', false)->assertDontSee('data-door="fresh"', false);
        $this->get('/nellore')->assertDontSee('/nellore/fresh', false);
        $this->assertCount(0, app(ShopSearch::class)->search('Curry Cut', 5, 5)['products']);
        $this->assertNotContains('meat', ShopTypes::pickable());

        $customer = $this->makeCustomer();
        try {
            app(CreateMarketplaceOrderAction::class)->execute(['store_id' => $this->w['store']->id, 'customer_id' => $customer->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'items' => [['product_id' => $mutton->id, 'variant_id' => $mutton->variants->first()->id, 'quantity' => 1]]]);
            $this->fail('An order went to a shop of a section that is off.');
        } catch (\RuntimeException $e) {
            $this->assertSame('This store is not taking orders.', $e->getMessage());
        }
    }

    public function test_an_ordinary_shop_is_untouched_by_the_switch(): void
    {
        $f = $this->w['franchise'];
        $plain = $this->makeStore($f, $this->w['zone'], $this->makeStoreOwner($f, $this->w['zone']), ['name' => 'Plain Stores']);
        $this->makeProduct($plain, ['name' => 'Steel Bottle']);
        $this->get('/nellore/shop')->assertSee('Plain Stores')->assertSee('Steel Bottle');
        $this->on();
        $this->get('/nellore/shop')->assertSee('Plain Stores')->assertSee('Steel Bottle');
    }

    public function test_the_page_shows_tabs_with_something_and_adds_the_weight_picked(): void
    {
        $this->on();
        $mutton = $this->item('Curry Cut', 'meat');
        $this->w['store']->update(['is_halal' => true, 'fresh_on' => $this->w['store']->localNow()->format('Y-m-d')]);
        $half = $mutton->variants->firstWhere('name', '500 g');

        $this->get('/nellore/fresh')->assertOk()->assertSee('Siraj Mutton Stall')->assertSee('Fresh today')->assertSee('Halal, as told by the shop')
            ->assertSee('Curry Cut')->assertSee('₹225')->assertSee('₹450')->assertSee('₹900')
            ->assertSee('data-tab="meat"', false)->assertDontSee('data-tab="fish"', false)->assertSee('whatsapp()', false);

        Livewire::test(FreshHome::class, ['city' => 'nellore'])->call('addPack', $half->id)->call('addPack', $half->id)->call('removePack', $half->id);
        $this->assertSame(1, app(GuestShopCart::class)->quantityFor($mutton->id, $half->id));

        $customer = $this->makeCustomer();
        $page = Livewire::actingAs($customer)->test(FreshHome::class, ['city' => 'nellore']);
        foreach (range(1, 6) as $i) {
            $page->call('addPack', $half->id);
        }
        $page->assertSee('Only 5 of Curry Cut can be ordered.');
        $this->assertSame(5, (int) CartItem::where('user_id', $customer->id)->where('product_variant_id', $half->id)->value('quantity'));
        foreach (range(1, 5) as $i) {
            $page->call('removePack', $half->id);
        }
        $this->assertSame(0, CartItem::where('user_id', $customer->id)->count());
    }

    public function test_each_tab_and_each_area_has_its_own_switch(): void
    {
        $this->on();
        $this->item('Curry Cut', 'meat');
        $this->item('Rohu', 'fish', 220);
        $this->assertSame(['meat', 'fish'], Fresh::tabsIn($this->w['city']));
        Setting::set('fresh.tab.fish', '0');
        $this->assertSame(['meat'], Fresh::tabsIn($this->w['city']));

        Setting::set('fresh.enabled', '0', 'zone', $this->w['zone']->id);
        $this->get('/nellore/fresh')->assertNotFound();
        $this->get('/nellore/shop/'.$this->w['store']->slug)->assertNotFound();

        Setting::set('fresh.enabled', '0');
        Setting::set('fresh.enabled', '1', 'zone', $this->w['zone']->id);
        $this->get('/nellore/fresh')->assertOk()->assertSee('Curry Cut');
    }

    public function test_home_waits_for_a_fruit_or_vegetable_shop_and_follows_its_switches(): void
    {
        $this->on();
        $this->item('Curry Cut', 'meat');
        $this->assertSame([], Fresh::homeTabs($this->w['city']), 'only a meat shop: Home waits');
        Setting::set('fresh.home_needs_veg', '0');
        $this->assertSame(['meat'], Fresh::homeTabs($this->w['city']));
        Setting::set('fresh.home_needs_veg', '1');
        $this->item('Tomato', 'vegetables', 40, $this->vegShop());
        $this->assertSame(['vegetables', 'meat'], Fresh::homeTabs($this->w['city']));

        $this->get('/nellore')->assertOk()->assertSee('/nellore/fresh', false);
        app(\App\Services\Seo\CityContext::class)->enter($this->w['city']);
        Livewire::test(CustomerHome::class)->assertSeeHtml('data-testid="home-fresh"')->assertSeeHtml('data-door="fresh"');
        Setting::set('fresh.home_card', '0');
        Livewire::test(CustomerHome::class)->assertDontSeeHtml('data-testid="home-fresh"')->assertSeeHtml('data-door="fresh"');
    }

    public function test_meat_stays_out_of_general_lists_but_search_and_its_shop_have_it(): void
    {
        $this->on();
        $this->item('Curry Cut', 'meat');
        $this->item('Tomato', 'vegetables', 40, $this->vegShop());
        Livewire::test(ShopHome::class, ['city' => 'nellore'])->assertSee('Tomato')->assertDontSee('Curry Cut')
            ->set('search', 'Curry')->assertSee('Curry Cut');
        $this->get('/nellore/shop/'.$this->w['store']->slug)->assertOk()->assertSee('Curry Cut')->assertSee('FSSAI 12345678901234');
    }

    public function test_the_seller_types_a_name_and_one_price_and_every_pack_follows_it(): void
    {
        $this->on();
        $meat = MarketplaceCategory::where('fresh_tab', 'meat')->value('id');
        $page = Livewire::actingAs($this->w['owner']->user)->test(Products::class)->call('startCreate')
            ->assertSet('categoryId', $meat)->assertSet('stock', '50')->assertSee('How do you sell it?')->assertSee('Price for 1 kg')->assertDontSee('Warranty')
            ->set('name', 'Boneless')->set('price', '1100')->call('save')->assertHasNoErrors();
        $p = Product::where('name', 'Boneless')->sole();
        $this->assertSame(['Weight'], $p->option_names);
        $this->assertEquals(['250 g' => 275, '500 g' => 550, '1 kg' => 1100], $p->variants()->pluck('price_override', 'name')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(150, (int) $p->stock);

        // The daily price: one number, every pack.
        $page->call('edit', $p->id)->set('price', '1200')->call('save')->assertHasNoErrors();
        $this->assertEquals(['250 g' => 300, '500 g' => 600, '1 kg' => 1200], $p->variants()->pluck('price_override', 'name')->map(fn ($v) => (float) $v)->all());

        $page->call('startCreate')->set('name', 'Paya')->set('sellBy', 'piece')->assertSee('Price for 1 piece')->set('packs', [])->set('price', '150')
            ->call('save')->assertHasErrors('packs')->set('packs', ['4 pieces', '2 pieces', 'nonsense'])->call('save')->assertHasNoErrors();
        $this->assertSame(['2 pieces', '4 pieces'], Product::where('name', 'Paya')->sole()->variants()->orderBy('id')->pluck('name')->all());
    }

    public function test_only_a_meat_shop_sells_meat_and_no_fresh_choice_shows_until_shops_can_join(): void
    {
        $f = $this->w['franchise'];
        $grocer = $this->makeStoreOwner($f, $this->w['zone']);
        $shop = $this->makeStore($f, $this->w['zone'], $grocer, ['name' => 'Kirana', 'shop_type' => null]);
        Livewire::actingAs($grocer->user)->test(Products::class)->call('startCreate')->assertDontSee('Meat, chicken');
        $this->assertSame(0, Fresh::offeredTo(MarketplaceCategory::whereNotNull('fresh_tab'), $shop)->count());

        $this->on();
        Livewire::actingAs($grocer->user)->test(Products::class)->call('startCreate')->assertSee('Meat, chicken');
        $shop->update(['shop_type' => 'grocery']);
        Livewire::actingAs($grocer->user)->test(Products::class)->call('startCreate')
            ->set('name', 'Chicken')->set('unitValue', '1')->set('unit', 'kg')->set('price', '200')->set('stock', '5')
            ->set('categoryId', MarketplaceCategory::where('fresh_tab', 'meat')->value('id'))->call('save');
        $this->assertSame(0, Product::where('name', 'Chicken')->count());
    }

    public function test_fssai_is_needed_to_be_seen_and_to_open_unless_super_admin_says_no(): void
    {
        $this->on();
        $this->item('Curry Cut', 'meat');
        $this->w['store']->update(['fssai_number' => null, 'is_open' => false]);
        $this->get('/nellore/shop/'.$this->w['store']->slug)->assertNotFound();
        $seller = Livewire::actingAs($this->w['owner']->user)->test(Dashboard::class)->assertSee('Add your FSSAI number')->call('toggleOpen');
        $this->assertFalse($this->w['store']->fresh()->is_open);

        Livewire::actingAs($this->w['owner']->user)->test(Shop::class)->assertSee('Fresh shop')->set('fssai', '123')->call('save')->assertHasErrors('fssai')
            ->set('fssai', '12345678901234')->set('halal', true)->call('save')->assertHasNoErrors();
        $this->assertTrue($this->w['store']->fresh()->is_halal);

        Setting::set('fresh.fssai_required', '0');
        $this->get('/nellore/shop/'.$this->w['store']->slug)->assertOk();
    }

    public function test_fresh_today_lasts_until_the_shop_closes_or_the_day_ends(): void
    {
        $this->on();
        $this->w['store']->update(['is_open' => true]);
        $seller = Livewire::actingAs($this->w['owner']->user)->test(Dashboard::class)->call('toggleFreshToday');
        $this->assertTrue($this->w['store']->fresh()->isFreshToday());
        $this->travel(1)->days();
        $this->assertFalse($this->w['store']->fresh()->isFreshToday());
        $this->travelBack();
        $seller->call('toggleOpen');
        $this->assertNull($this->w['store']->fresh()->fresh_on);
        $seller->call('toggleFreshToday');
        $this->assertNull($this->w['store']->fresh()->fresh_on, 'a closed shop has no badge');
    }

    public function test_a_fresh_problem_is_told_in_minutes_and_nothing_goes_back(): void
    {
        $this->on();
        $s = $this->makeMarketplaceOrderScenario('completed', ['order_type' => 'pickup', 'subtotal' => 450, 'total_amount' => 450, 'payment_method' => 'wallet', 'payment_status' => 'paid', 'completed_at' => now()]);
        $s['order']->store->update(['shop_type' => 'meat', 'fssai_number' => '12345678901234']);
        $s['order']->items()->create(['product_id' => $s['product']->id, 'product_name_snapshot' => 'Curry Cut', 'quantity' => 1, 'unit_price' => 450, 'line_total' => 450]);
        $order = $s['order']->fresh('items');
        $service = app(MarketplaceReturnService::class);
        $this->assertNull($service->cannotRequest($order, $s['customer']->id));
        $this->actingAs($s['customer'])->get(route('customer.shop.orders.show', $order))->assertOk()->assertSee('within 120 minutes of delivery');
        Livewire::actingAs($s['customer'])->test(\App\Livewire\Customer\Shop\OrderShow::class, ['order' => $order])->set('returning', true)->assertSee('Not fresh')->assertDontSee('fresh.issue.');

        $r = $service->request($order, $s['customer'], 'not_fresh', 'The meat smells bad and is dark.', [$order->items->first()->id => 1], ['returns/x.jpg']);
        $admin = $this->makeSuperAdmin();
        Livewire::actingAs($admin)->test(\App\Livewire\MarketplaceReturns\Index::class)->assertSee('Not fresh')->assertDontSee('not_fresh');
        Livewire::actingAs($s['owner']->user)->test(\App\Livewire\Seller\Orders::class)->set('tab', 'returns')->assertSee('Not fresh: The meat smells bad')->assertSee('Problem #'.$r->id);
        $this->assertTrue($service->decide($r->fresh(), $admin, true, 'Photo shows it clearly.')['ok']);
        $this->assertSame([MarketplaceReturn::RECEIVED, MarketplaceReturn::REFUND_AWAITING_REQUEST], [$r->fresh()->status, $r->fresh()->refund_status], 'no pickup; the refund still needs its own approval');

        MarketplaceReturn::query()->delete();
        $this->travel(121)->minutes();
        $this->assertStringContainsString('is over', (string) $service->cannotRequest($order->fresh(), $s['customer']->id));
    }

    public function test_the_settings_page_is_super_admins_only(): void
    {
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.fresh.settings'))->assertOk()->assertSee('Fresh Settings')->assertSee('Main switch')->assertSee('Fish &amp; Prawns', false);
        $this->actingAs($this->makeCustomer())->get(route('admin.fresh.settings'))->assertStatus(403);
    }
}
