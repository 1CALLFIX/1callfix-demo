<?php

namespace Tests\Feature\Marketplace;

use App\Livewire\Products\Manage as ProductsManage;
use App\Livewire\Seller\AddProducts;
use App\Livewire\Seller\Products;
use App\Models\CatalogItem;
use App\Models\MarketplaceCategory;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Catalog\ProductApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-05 ("Trusted shops skip"): new products used to wait for an admin every time. Now a product picked from
 * the 1CallFix list (name unchanged) shows at once, and so does every new product of a shop whose products an admin
 * approved by hand (Shop Settings → "Trusted shop", 10 by default) with none refused or taken down.
 */
class TrustedShopProductsTest extends TestCase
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
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Lakshmi Stores']);
        $this->w = compact('franchise', 'zone', 'owner', 'store');
    }

    /** Products an admin approved by hand earlier. */
    private function handApproved(int $count): void
    {
        $admin = $this->makeSuperAdmin();
        foreach (range(1, $count) as $i) {
            Product::create(['store_id' => $this->w['store']->id, 'name' => 'Old item '.$i, 'price' => 100, 'stock' => 1, 'tax_percent' => 0, 'is_approved' => true])
                ->forceFill(['approved_by' => $admin->id, 'approved_at' => now()])->saveQuietly();
        }
    }

    private function addOne(string $name): Product
    {
        Livewire::actingAs($this->w['owner']->user)->test(Products::class)
            ->call('startCreate')->set('name', $name)->set('price', '250')->set('stock', '4')
            ->call('save')->assertHasNoErrors();

        return Product::where('name', $name)->sole();
    }

    public function test_a_new_shop_waits_and_a_trusted_shop_shows_new_products_at_once(): void
    {
        $this->assertFalse($this->addOne('Steel Bottle')->is_approved, 'a new shop: the product waits');

        $this->handApproved(9);
        $this->assertFalse($this->addOne('Steel Plate')->is_approved, '9 hand approvals are not yet 10');

        $this->handApproved(1);
        $this->assertTrue($this->addOne('Steel Glass')->is_approved, '10 hand approvals: the shop is trusted');
    }

    public function test_one_refused_or_taken_down_product_ends_the_trust(): void
    {
        $this->handApproved(10);
        Product::where('name', 'Old item 3')->sole()->forceFill(['refused_at' => now()])->saveQuietly();

        $this->assertFalse($this->addOne('Steel Bottle')->is_approved);
    }

    public function test_the_number_is_a_shop_setting_and_0_switches_trust_off(): void
    {
        $this->handApproved(3);
        Setting::set('marketplace.trusted_shop_after', '3');
        $this->assertTrue($this->addOne('Steel Bottle')->is_approved);

        Setting::set('marketplace.trusted_shop_after', '0');
        $this->assertFalse($this->addOne('Steel Plate')->is_approved, '0 = every new product waits');

        Setting::set('marketplace.seller_products_need_approval', '0');
        $this->assertTrue($this->addOne('Steel Glass')->is_approved, 'approval switched off: everything shows');
    }

    public function test_an_item_from_our_list_shows_at_once_unless_its_name_was_changed(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cat').'.csv';
        file_put_contents($file, "category,sub_category,product_name,phase\nClothing,Men's Topwear,T-Shirt Round Neck,Launch\nClothing,Men's Topwear,T-Shirt Polo,Launch\n");
        $this->artisan('catalog:load-master', ['--file' => $file])->assertSuccessful();
        $round = CatalogItem::where('name', 'T-Shirt Round Neck')->sole();
        $polo = CatalogItem::where('name', 'T-Shirt Polo')->sole();

        Livewire::actingAs($this->w['owner']->user)->test(AddProducts::class)->set('tab', 'list')
            ->call('pickItem', $round->id)->call('pickItem', $polo->id)
            ->set('rows.c'.$round->id.'.price', '299')->set('rows.c'.$round->id.'.stock', '12')
            ->set('rows.c'.$polo->id.'.name', 'Polo T-Shirt Cheap Copy')
            ->set('rows.c'.$polo->id.'.price', '199')->set('rows.c'.$polo->id.'.stock', '5')
            ->call('addAll')->assertHasNoErrors()->assertSee('2 products added. 1 show to customers now, 1 once approved.');

        $this->assertTrue(Product::where('name', 'T-Shirt Round Neck')->sole()->is_approved, 'from our list: shows at once');
        $this->assertFalse(Product::where('name', 'Polo T-Shirt Cheap Copy')->sole()->is_approved, 'renamed: waits');
        $this->assertFalse(ProductApproval::isFromOurList('T-Shirt Round Neck', null), 'a typed row is not a list row');
    }

    public function test_the_admin_approval_is_recorded_and_archiving_a_waiting_product_refuses_it(): void
    {
        $admin = $this->makeSuperAdmin();
        $waiting = Product::create(['store_id' => $this->w['store']->id, 'name' => 'Steel Bottle', 'price' => 200, 'stock' => 5, 'tax_percent' => 0, 'is_approved' => false]);
        $junk = Product::create(['store_id' => $this->w['store']->id, 'name' => 'Junk Item', 'price' => 1, 'stock' => 1, 'tax_percent' => 0, 'is_approved' => false]);

        Livewire::actingAs($admin)->test(ProductsManage::class)
            ->call('editProduct', $waiting->id)->set('editIsApproved', true)->call('saveEdit')
            ->call('askArchive', $junk->id)->call('confirmArchive');

        $waiting->refresh();
        $this->assertTrue($waiting->is_approved);
        $this->assertSame($admin->id, (int) $waiting->approved_by);
        $this->assertNotNull($waiting->approved_at);
        $this->assertNotNull(Product::withTrashed()->findOrFail($junk->id)->refused_at, 'archived while waiting = refused');

        Livewire::actingAs($admin)->test(ProductsManage::class)
            ->call('editProduct', $waiting->id)->set('editIsApproved', false)->call('saveEdit');
        $this->assertNotNull($waiting->refresh()->refused_at, 'taking a live product down counts too');
    }
}
