<?php

namespace Tests\Feature\PropertySales;

use App\Models\Permission;
use App\Models\PropertySale;
use App\Models\Role;
use App\Models\Setting;
use App\Support\PropertySaleSettings;
use App\Support\Seo\CityModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale (owner 2026-12-12): the listing, its settings (off everywhere at first) and who may check papers. */
class PropertySaleModelTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openPropertySale();
    }

    public function test_titles_read_naturally(): void
    {
        $this->assertSame('2 acres farm land for sale in Kovur', PropertySale::makeTitle('farm_land', 2, 'acres', null, 'Kovur'));
        $this->assertSame('1 acre farm land for sale in Kovur', PropertySale::makeTitle('farm_land', 1, 'acres', null, 'Kovur'));
        $this->assertSame('2.5 acres farm land for sale in Kovur', PropertySale::makeTitle('farm_land', 2.5, 'acres', null, 'Kovur'));
        $this->assertSame('3 BHK flat for sale in Magunta Layout', PropertySale::makeTitle('flat', 1200, 'sq_ft', 3, 'Magunta Layout'));
        $this->assertSame('200 sq yards house plot for sale', PropertySale::makeTitle('plot', 200, 'sq_yards', null, null));
        $this->assertSame('2 BHK independent house for sale in Kovur', PropertySale::makeTitle('house', 150, 'sq_yards', 2, 'Kovur'));
    }

    public function test_slug_gets_number_only_on_clash(): void
    {
        $first = $this->sale();
        $second = $this->sale();

        $this->assertStringEndsNotWith('-2', $first->slug);
        $this->assertSame($first->slug.'-2', $second->slug);
    }

    public function test_live_needs_valid_check_and_listing_period(): void
    {
        $this->assertTrue($this->sale()->isLive());
        $this->assertFalse($this->sale(null, ['check_expires_at' => now()->subDay()])->isLive());
        $this->assertFalse($this->sale(null, ['expires_at' => now()->subDay()])->isLive());
        $this->assertFalse($this->sale(null, ['sold_at' => now()])->isLive());
        $this->assertFalse($this->sale(null, ['hidden_for_reports_at' => now()])->isLive());
        $this->assertTrue($this->sale(null, ['posted_by' => 'agent'])->isLive());
        $this->assertFalse($this->sale(null, ['posted_by' => 'agent', 'owner_withdrew_at' => now()])->isLive());
        $this->assertFalse($this->sale(null, ['posted_by' => 'agent', 'owner_confirmed_at' => null])->isLive(), 'never without the owner\'s yes');
    }

    /** Review Focus 5: private details never leave the server in JSON. */
    public function test_private_fields_never_serialise(): void
    {
        $sale = $this->sale(null, ['posted_by' => 'agent']);

        foreach (['survey_number', 'owner_phone', 'owner_confirm_token', 'owner_name', 'check_note'] as $private) {
            $this->assertArrayNotHasKey($private, $sale->toArray());
        }
        $this->assertStringNotContainsString('SN-774/2B', $sale->toJson());
    }

    public function test_switch_is_off_by_default_and_opens_zone_by_zone(): void
    {
        Setting::set('propsale.enabled', null, 'zone', $this->zone->id);
        $this->assertFalse(PropertySaleSettings::on('propsale.enabled', $this->zoneScope()));
        $this->assertFalse(CityModules::propertySaleLiveIn($this->city));

        Setting::set('propsale.enabled', '1', 'zone', $this->zone->id);
        $this->assertTrue(CityModules::propertySaleLiveIn($this->city));
        $this->assertSame([$this->zone->id], CityModules::propertySaleScopesIn($this->city)['zones']);
    }

    public function test_default_numbers_are_the_agreed_ones(): void
    {
        foreach (['owner_check_fee' => '199', 'owner_check_normal_fee' => '299', 'agent_check_fee' => '499', 'franchise_share_percent' => '50',
            'check_valid_days' => '365', 'listing_days' => '90', 'max_live_owner' => '3', 'max_live_agent' => '25', 'min_price' => '50000',
            'max_price' => '500000000', 'min_photos' => '3', 'phone_views_per_day' => '10', 'reports_to_hide' => '3'] as $key => $value) {
            $this->assertSame($value, PropertySaleSettings::get('propsale.'.$key), $key);
        }
    }

    public function test_phone_key(): void
    {
        $this->assertSame('9848012345', PropertySale::phoneKey('+91 98480 12345'));
        $this->assertSame('9848012345', PropertySale::phoneKey('09848012345'));
        $this->assertSame('', PropertySale::phoneKey(null));
    }

    public function test_public_words_are_reserved_for_the_page(): void
    {
        foreach (['property-for-sale', 'real-estate', 'plots', 'land-for-sale'] as $segment) {
            $this->assertContains($segment, CityModules::segments());
        }
    }

    public function test_super_admin_and_every_role_that_checks_posts_can_check_papers(): void
    {
        $check = Permission::where('slug', 'property_sales.check')->firstOrFail();
        $posts = Permission::where('slug', 'rental_items.manage')->firstOrFail();
        $rolesWith = fn (Permission $p) => Role::whereHas('permissions', fn ($q) => $q->whereKey($p->id))->pluck('slug')->sort()->values()->all();

        $this->assertContains('super_admin', $rolesWith($check));
        $this->assertSame([], array_diff($rolesWith($posts), $rolesWith($check)));
    }
}
