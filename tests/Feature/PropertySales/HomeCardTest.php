<?php

namespace Tests\Feature\PropertySales;

use App\Livewire\Customer\Account\PropertySaleEditor;
use App\Livewire\HomeSections\Manage;
use App\Models\Setting;
use App\Support\HomeCards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Owner 2026-12-30: "show property for sale on home page also" — its own card, shown with no location chosen too. */
class HomeCardTest extends TestCase
{
    use PropertySaleFixtures;
    use RbacTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openPropertySale();
    }

    private function card(): string
    {
        $html = $this->get('/')->assertOk()->getContent();

        return preg_match('/<article[^>]*data-card="propsale".*?<\/article>/s', $html, $m) ? $m[0] : '';
    }

    public function test_with_nothing_posted_the_card_invites_sellers_by_kind(): void
    {
        $card = $this->card();
        foreach (['plot' => 'Sell a plot', 'house' => 'Sell a house', 'flat' => 'Sell a flat', 'farm_land' => 'Sell a farm'] as $kind => $words) {
            $this->assertStringContainsString($words, $card);
            $this->assertStringContainsString('/account/sell-property/new?kind='.$kind.'"', $card);
        }
        $this->assertStringContainsString('Sell your land or house', $card);
        $this->assertStringNotContainsString('free', $card);

        Setting::set('propsale.free_posting', '1');
        $this->assertStringContainsString('Posting is free', $this->card());
    }

    public function test_posts_show_verified_first_then_a_sell_tile_and_never_private_details(): void
    {
        $checked = $this->sale(null, ['kind' => 'plot', 'title' => 'Checked plot', 'price' => 2500000]);
        $free = $this->sale(null, ['kind' => 'house', 'title' => 'Free house', 'price' => 6000000, 'checked_at' => null, 'check_expires_at' => null, 'free_ok_at' => now()]);
        $this->sale(null, ['title' => 'Waiting land', 'status' => 'in_review']);

        $card = $this->card();
        $this->assertStringContainsString('2 for sale near you', $card);
        $this->assertStringContainsString('₹25 lakh · House plot', $card);
        $this->assertLessThan(strpos($card, $free->slug), strpos($card, $checked->slug));
        $this->assertStringContainsString('Sell yours', $card);
        $this->assertStringNotContainsString('waiting-land', $card);
        $this->assertStringNotContainsString('SN-774', $card);

        foreach (range(1, 3) as $n) {
            $this->sale(null, ['title' => "More land {$n}"]);
        }
        $card = $this->card();
        $this->assertStringContainsString('5 for sale near you', $card);
        $this->assertSame(4, substr_count($card, '<li '));
        $this->assertStringNotContainsString('Sell yours', $card);
    }

    public function test_it_hides_where_property_for_sale_is_off_or_the_admin_hides_the_card(): void
    {
        Setting::set(HomeCards::showKey('propsale'), '0');
        $this->assertSame('', $this->card());

        Setting::set(HomeCards::showKey('propsale'), '1');
        $this->assertNotSame('', $this->card());
        Setting::set('propsale.enabled', '0', 'zone', $this->zone->id);
        $this->assertSame('', $this->card());
    }

    public function test_the_form_opens_with_the_tapped_kind_and_ignores_a_wrong_one(): void
    {
        $this->actingAs($this->person());
        Livewire::withQueryParams(['kind' => 'farm_land'])->test(PropertySaleEditor::class)->assertSet('kind', 'farm_land')->assertSet('areaUnit', 'acres');
        Livewire::withQueryParams(['kind' => 'castle'])->test(PropertySaleEditor::class)->assertSet('kind', '');
    }

    public function test_a_visitor_who_signs_in_first_still_lands_on_the_chosen_kind(): void
    {
        $this->get('/account/sell-property/new?kind=flat')->assertRedirect();
        $this->assertStringContainsString('kind=flat', (string) session('url.intended'));
    }

    public function test_the_admin_controls_the_card_with_the_others(): void
    {
        $this->actingAs($this->makeSuperAdmin());
        Livewire::test(Manage::class)->assertSet('cardShow.propsale', true)->assertSet('cardOrder.propsale', '42');
    }
}
