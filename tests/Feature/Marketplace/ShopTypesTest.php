<?php

namespace Tests\Feature\Marketplace;

use App\Livewire\Customer\Shop\ProductShow;
use App\Livewire\Seller\AddProducts;
use App\Livewire\Seller\Dashboard;
use App\Livewire\Seller\Products;
use App\Livewire\Seller\Shop;
use App\Livewire\Stores\Manage as StoresManage;
use App\Livewire\Stores\ShopEase;
use App\Models\Product;
use App\Models\Setting;
use App\Support\ShopTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-06: "the easiest local-commerce platform for a small Indian shop owner". Each kind of shop gets a short
 * form (grocery: name, size, price, stock; clothing: sizes and colours; electronics: brand, model, warranty; pharmacy:
 * built but closed), Copy for the next one, a numbered road to the first order, and a report against the targets
 * (one product in 5 minutes, ten in 15, 90% without help).
 */
class ShopTypesTest extends TestCase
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
        $city->update(['slug' => 'nellore']);
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Lakshmi Stores']);
        $this->w = compact('franchise', 'zone', 'owner', 'store');
    }

    private function seller()
    {
        return Livewire::actingAs($this->w['owner']->user)->test(Products::class);
    }

    public function test_a_new_shop_is_asked_what_it_sells_and_pharmacy_cannot_be_picked_while_closed(): void
    {
        $page = $this->seller()->call('startCreate')
            ->assertSee('What do you sell?')->assertSee('Opening soon')->assertDontSee('Say the product');

        $page->call('chooseShopType', 'pharmacy');
        $this->assertNull($this->w['store']->fresh()->shop_type, 'pharmacy is closed (Shop Settings)');

        $page->call('chooseShopType', 'grocery')->assertDontSee('What do you sell?')->assertSee('Size of one')->assertDontSee('Warranty');
        $this->assertSame('grocery', $this->w['store']->fresh()->shop_type);

        Setting::set('marketplace.pharmacy_open', '1');
        $this->assertContains('pharmacy', ShopTypes::pickable());
    }

    public function test_grocery_saves_the_size_of_one_and_needs_the_unit(): void
    {
        $this->w['store']->update(['shop_type' => 'grocery']);
        $page = $this->seller()->call('startCreate')
            ->set('name', 'Toor Dal')->set('unitValue', '1')->set('price', '160')->set('stock', '20')
            ->call('save')->assertHasErrors('unit');

        $page->set('unit', 'kg')->call('save')->assertHasNoErrors();
        $dal = Product::where('name', 'Toor Dal')->sole();
        $this->assertSame('kg', $dal->unit);
        $this->assertEquals(1, (float) $dal->unit_value);
    }

    public function test_electronics_asks_brand_model_and_warranty_and_names_the_product_from_them(): void
    {
        $this->w['store']->update(['shop_type' => 'electronics']);
        $this->seller()->call('startCreate')->assertSee('Brand')->assertSee('Warranty')->assertDontSee('Sizes you have')
            ->set('brand', 'Samsung')->set('model', 'Galaxy A15')->set('warranty', '1 year')
            ->set('price', '12999')->set('stock', '2')->call('save')->assertHasNoErrors();

        $phone = Product::where('name', 'Samsung Galaxy A15')->sole();
        $this->assertSame(['Samsung', 'Galaxy A15', '1 year'], [$phone->brand, $phone->model, $phone->warranty]);

        $phone->update(['is_approved' => true, 'is_active' => true]);
        Livewire::test(ProductShow::class, ['city' => 'nellore', 'storeSlug' => $this->w['store']->slug, 'productSlug' => $phone->slug])
            ->assertSee('Brand')->assertSee('Galaxy A15')->assertSee('Warranty')->assertSee('1 year');
    }

    public function test_clothing_sizes_and_colours_become_choices_with_how_many_of_each(): void
    {
        $this->w['store']->update(['shop_type' => 'clothing']);
        $this->seller()->call('startCreate')->assertSee('Sizes you have')->assertSee('Colours you have')
            // Walk-through 2026-12-06: a quick second tap was lost while the first was saving. The chips wait for Add.
            ->assertSeeHtml('wire:model="sizes"')->assertSeeHtml('wire:model="colours"')->assertDontSeeHtml('wire:model.live="sizes"')
            ->set('name', 'Cotton Kurta')->set('sizes', ['M', 'L'])->set('colours', ['Red'])->set('otherColours', 'navy')
            ->assertSee('How many of each')
            ->set('price', '499')->set('stock', '3')->call('save')->assertHasNoErrors();

        $kurta = Product::where('name', 'Cotton Kurta')->sole();
        $this->assertSame(['Size', 'Colour'], $kurta->option_names);
        $this->assertSame(['M / Red', 'M / Navy', 'L / Red', 'L / Navy'], $kurta->variants()->orderBy('id')->pluck('name')->all());
        $this->assertSame(12, (int) $kurta->stock, '4 choices x 3 each');
    }

    public function test_too_many_size_and_colour_pairs_are_refused(): void
    {
        $this->w['store']->update(['shop_type' => 'clothing']);
        $colours = implode(',', array_map(fn ($i) => 'C'.$i, range(1, 30)));
        $this->seller()->call('startCreate')->set('name', 'Saree')->set('sizes', ['S', 'M', 'L', 'XL'])->set('otherColours', $colours)
            ->set('price', '900')->set('stock', '1')->call('save')->assertHasErrors('sizes');
        $this->assertSame(0, Product::where('name', 'Saree')->count());
    }

    public function test_the_time_and_the_way_a_product_was_added_are_recorded_and_copy_makes_its_own_photo(): void
    {
        Storage::fake('public');
        $this->w['store']->update(['shop_type' => 'general']);
        $this->seller()->call('startCreate')->set('name', 'Steel Bottle')->set('price', '250')->set('stock', '4')
            ->set('uploads', [UploadedFile::fake()->image('bottle.jpg')])
            ->tap(fn () => $this->travel(150)->seconds())->call('save')->assertHasNoErrors();
        $bottle = Product::where('name', 'Steel Bottle')->sole();
        $this->assertSame('form', $bottle->added_via);
        $this->assertEqualsWithDelta(150, $bottle->add_seconds, 2);

        $page = $this->seller()->call('copy', $bottle->id)->assertSet('name', 'Steel Bottle')->assertSet('price', '250');
        $page->set('name', 'Steel Bottle 1 litre')->tap(fn () => $this->travel(30)->seconds())->call('save')->assertHasNoErrors();
        $copy = Product::where('name', 'Steel Bottle 1 litre')->sole();
        $this->assertSame('copy', $copy->added_via);
        $this->assertEqualsWithDelta(30, $copy->add_seconds, 2);
        $this->assertNotSame($bottle->images[0], $copy->images[0], 'its own file');
        Storage::disk('public')->assertExists($copy->images[0]);
    }

    public function test_a_form_left_open_over_an_hour_is_not_timed(): void
    {
        $this->w['store']->update(['shop_type' => 'general']);
        $this->seller()->call('startCreate')->set('name', 'Umbrella')->set('price', '300')->set('stock', '2')
            ->tap(fn () => $this->travel(2)->hours())->call('save')->assertHasNoErrors();
        $this->assertNull(Product::where('name', 'Umbrella')->sole()->add_seconds);
    }

    public function test_add_many_records_how_and_shares_the_time(): void
    {
        $this->w['store']->update(['shop_type' => 'grocery']);
        $page = Livewire::actingAs($this->w['owner']->user)->test(AddProducts::class);
        $page->set('rows', [
            'a' => ['name' => 'Sugar', 'category_id' => '', 'price' => '45', 'stock' => '10', 'unit_value' => '1', 'unit' => 'kg', 'food_type' => '', 'from' => 'voice'],
            'b' => ['name' => 'Salt', 'category_id' => '', 'price' => '20', 'stock' => '10', 'unit_value' => '1', 'unit' => 'kg', 'food_type' => '', 'from' => 'list'],
        ])->tap(fn () => $this->travel(120)->seconds())->call('addAll');

        $this->assertSame('voice', Product::where('name', 'Sugar')->sole()->added_via);
        $this->assertSame('list', Product::where('name', 'Salt')->sole()->added_via);
        $this->assertEqualsWithDelta(60, Product::where('name', 'Salt')->sole()->add_seconds, 2);
    }

    public function test_the_help_question_is_asked_once_after_the_first_timed_product(): void
    {
        $this->w['store']->update(['shop_type' => 'general']);
        $this->seller()->assertDontSee('did anyone help you');
        $this->seller()->call('startCreate')->set('name', 'Steel Plate')->set('price', '120')->set('stock', '5')->call('save')
            ->assertSee('did anyone help you')->call('answerHelp', 'self')->assertDontSee('did anyone help you');

        $this->assertSame('self', $this->w['store']->fresh()->first_add_help);
        $this->seller()->call('answerHelp', 'helped');
        $this->assertSame('self', $this->w['store']->fresh()->first_add_help, 'answered once');
    }

    public function test_pharmacy_shops_wait_for_the_switch_and_a_drug_licence(): void
    {
        $this->w['store']->update(['approval_status' => 'pending', 'is_active' => false, 'shop_type' => 'pharmacy']);
        $this->w['owner']->update(['kyc_status' => 'approved']);
        $admin = $this->makeSuperAdmin();

        Livewire::actingAs($admin)->test(StoresManage::class)->call('approveStore', $this->w['store']->id);
        $this->assertSame('pending', $this->w['store']->fresh()->approval_status, 'pharmacy is closed');

        Setting::set('marketplace.pharmacy_open', '1');
        Livewire::actingAs($admin)->test(StoresManage::class)->call('approveStore', $this->w['store']->id);
        $this->assertSame('pending', $this->w['store']->fresh()->approval_status, 'no drug licence yet');

        Livewire::actingAs($this->w['owner']->user)->test(Shop::class)->assertSee('Drug licence number')
            ->set('drugLicence', 'ap/nlr/20-123')->call('save');
        $this->assertSame('AP/NLR/20-123', $this->w['store']->fresh()->drug_licence);

        Livewire::actingAs($admin)->test(StoresManage::class)->call('approveStore', $this->w['store']->id);
        $this->assertSame('approved', $this->w['store']->fresh()->approval_status);

        $this->seller()->call('startCreate')->assertSee('Prescription needed?')
            ->set('name', 'Azithromycin 500')->set('needsPrescription', true)->set('price', '120')->set('stock', '10')
            ->call('save')->assertHasNoErrors();
        $this->assertTrue(Product::where('name', 'Azithromycin 500')->sole()->needs_prescription);
    }

    public function test_a_live_shop_cannot_be_made_a_pharmacy_while_closed(): void
    {
        $this->w['store']->update(['approval_status' => 'approved']);
        Livewire::actingAs($this->makeSuperAdmin())->test(StoresManage::class)
            ->call('editStore', $this->w['store']->id)->set('editShopType', 'pharmacy')->call('saveEdit')->assertHasErrors('editShopType')
            ->set('editShopType', 'electronics')->call('saveEdit')->assertHasNoErrors();
        $this->assertSame('electronics', $this->w['store']->fresh()->shop_type);

        Livewire::actingAs($this->w['owner']->user)->test(Shop::class)->set('shopType', 'pharmacy')->call('save')->assertHasErrors('shopType');
    }

    public function test_the_dashboard_shows_the_numbered_road_to_the_first_order(): void
    {
        $this->w['store']->update(['approval_status' => 'approved']);
        Livewire::actingAs($this->w['owner']->user)->test(Dashboard::class)
            ->assertSee('Your first order in 6 steps')->assertSee('Tell us what you sell')->assertSee('2 of 6 done');

        $this->w['store']->update(['shop_type' => 'grocery']);
        $this->makeProduct($this->w['store']);
        Livewire::actingAs($this->w['owner']->user)->test(Dashboard::class)->assertSee('4 of 6 done')->assertSee('Shop details');
    }

    public function test_the_ease_report_measures_against_the_targets(): void
    {
        $this->w['store']->forceFill(['shop_type' => 'grocery', 'first_add_help' => 'self'])->save();
        foreach (range(1, 10) as $i) {
            $this->makeProduct($this->w['store'], ['name' => 'Item '.$i])->forceFill(['added_via' => 'form', 'add_seconds' => 60])->saveQuietly();
        }
        // A walk-through on the Test Shop (seller signs in with an @1callfix.test email) never counts.
        $testOwner = $this->makeStoreOwner($this->w['franchise'], $this->w['zone']);
        $testOwner->user->forceFill(['email' => 'test.seller'.\App\Console\Commands\TestAccountsCommand::DOMAIN])->save();
        $testShop = $this->makeStore($this->w['franchise'], $this->w['zone'], $testOwner, ['name' => 'Test Shop']);
        $testShop->forceFill(['shop_type' => 'grocery', 'first_add_help' => 'helped'])->save();
        $this->makeProduct($testShop, ['name' => 'Walk-through item'])->forceFill(['added_via' => 'form', 'add_seconds' => 3000])->saveQuietly();

        $rows = collect(Livewire::actingAs($this->makeSuperAdmin())->test(ShopEase::class)->assertSee('Shop ease report')
            ->assertSee('Test shops (test logins) are left out.')->instance()->rows())->keyBy('type');

        $this->assertSame(1, $rows['grocery']['shops'], 'the test shop is left out');
        $this->assertSame(60.0, $rows['grocery']['one_median']);
        $this->assertSame(100, $rows['grocery']['one_within']);
        $this->assertSame(600.0, $rows['grocery']['ten_median']);
        $this->assertSame(100, $rows['grocery']['ten_within']);
        $this->assertSame(100, $rows['all']['self']);

        $this->actingAs($this->w['owner']->user)->get(route('admin.shop-ease'))->assertForbidden();
    }
}
