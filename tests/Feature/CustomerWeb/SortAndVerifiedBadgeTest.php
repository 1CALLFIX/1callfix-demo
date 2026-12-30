<?php

namespace Tests\Feature\CustomerWeb;

use App\Livewire\Customer\Food\Home as Food;
use App\Livewire\Customer\Shop\Home as Shop;
use App\Livewire\Customer\Shop\StoreShow;
use App\Models\Store;
use App\Services\ModuleActivationService;
use App\Support\Modules;
use App\Support\Partners\VerifiedPartner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/** Owner 2026-12-30: one "Sort" on every list (date, price, more), and a ✓ Verified badge on approved partners only. */
class SortAndVerifiedBadgeTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RefreshDatabase;

    private $city;

    private $franchise;

    private $zone;

    protected function setUp(): void
    {
        parent::setUp();
        [, $this->city, $this->franchise, $this->zone] = $this->makeFranchiseTree();
        $this->city->update(['slug' => 'testpur']);
        $this->activateMarketplaceModuleFor($this->franchise);
        $this->activateMarketplaceModuleFor($this->franchise, Modules::FOOD);
    }

    private function shop(array $extra = []): Store
    {
        return $this->makeStore($this->franchise, $this->zone, null, $extra + ['approval_status' => 'approved']);
    }

    public function test_products_sort_by_the_price_on_the_card_and_by_date(): void
    {
        $shop = $this->shop();
        $this->makeProduct($shop, ['name' => 'A mid', 'price' => 200]);
        $this->makeProduct($shop, ['name' => 'B cheap after discount', 'price' => 400, 'discount_percent' => 75]);
        $choices = $this->makeProduct($shop, ['name' => 'C from 150', 'price' => 900, 'option_names' => ['Size']]);
        $this->makeProductVariant($choices, ['price_override' => 150]);
        $this->makeProductVariant($choices, ['price_override' => 50, 'stock' => 0]);
        $this->makeProduct($shop, ['name' => 'D sold out', 'price' => 1, 'stock' => 0]);
        $names = fn ($test, $sort) => $test->set('sort', $sort)->viewData('products')->pluck('name')->map(fn ($n) => $n[0])->implode('');

        foreach ([[Shop::class, ['city' => 'testpur']], [StoreShow::class, ['city' => 'testpur', 'storeSlug' => $shop->slug]]] as [$page, $at]) {
            $this->assertSame('ABCD', $names(Livewire::test($page, $at), ''));
            $this->assertSame('BCAD', $names(Livewire::test($page, $at), 'cheap'), 'things in stock stay first');
            $this->assertSame('ACBD', $names(Livewire::test($page, $at), 'high'));
            $this->assertSame('CBAD', $names(Livewire::test($page, $at), 'new'));
            $this->assertSame('ABCD', $names(Livewire::test($page, $at), 'nonsense'));
        }
        $this->get('/testpur/shop?sort=cheap')->assertOk()->assertSee('data-testid="sort-by"', false)->assertSee('Price: low to high');
    }

    public function test_restaurants_keep_open_ones_first_then_the_visitors_order(): void
    {
        foreach ([['Slow dear', 40, 800, true], ['Quick cheap', 10, 200, true], ['Closed quickest', 5, 100, false]] as [$name, $minutes, $two, $open]) {
            $s = $this->shop(['name' => $name, 'module' => Modules::FOOD, 'prep_minutes' => $minutes, 'cost_for_two' => $two, 'is_open' => $open, 'fssai_number' => '12345678901234', 'fssai_expiry' => now()->addYear()]);
            $this->makeProduct($s);
        }
        $order = fn ($sort) => Livewire::test(Food::class, ['city' => 'testpur'])->set('sort', $sort)->viewData('cards')->pluck('store.name')->all();

        $this->assertSame(['Quick cheap', 'Slow dear', 'Closed quickest'], $order('cheap'));
        $this->assertSame('Closed quickest', $order('new')[2]);
        $this->assertCount(3, $order('fast'));
    }

    public function test_the_badge_is_only_for_approved_partners_and_goes_when_approval_goes(): void
    {
        $good = $this->shop(['name' => 'Good shop']);
        $noKyc = $this->shop(['name' => 'Kyc waiting']);
        $noKyc->provider->update(['kyc_status' => 'pending']);
        $this->makeProduct($good);
        $this->makeProduct($noKyc);

        $page = $this->get('/testpur/shop')->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, 'data-testid="verified-badge"'));
        $this->get('/testpur/shop/'.$good->slug)->assertOk()->assertSee('data-testid="verified-badge"', false);
        $this->get('/testpur/shop/'.$noKyc->slug)->assertOk()->assertDontSee('data-testid="verified-badge"', false);

        $this->assertTrue(VerifiedPartner::is($good->provider));
        $good->provider->user->update(['status' => 'suspended']);
        $this->assertFalse(VerifiedPartner::is($good->fresh()));
        $this->assertFalse(VerifiedPartner::is(null));
    }
}
