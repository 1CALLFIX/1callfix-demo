<?php

namespace Tests\Feature\Marketplace;

use App\Livewire\Products\Manage as ProductsManage;
use App\Livewire\Seller\Products;
use App\Livewire\Stores\Manage as StoresManage;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Catalog\ProductApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-06 ("Instantly if checks pass"): a new seller product is checked by the server when it is added. Every
 * check passes = customers see it at once ("Auto-checked" for an admin to look at later). Any check fails = it waits
 * for an admin, and the seller and the admin both see why. An auto-checked product counts towards a field associate's
 * reward only once a person has looked at it ("Checked ✓").
 */
class AutoCheckedProductsTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Lakshmi Stores', 'shop_type' => 'general']);
        $this->w = compact('franchise', 'zone', 'owner', 'store');
    }

    private function seller()
    {
        return Livewire::actingAs($this->w['owner']->user)->test(Products::class);
    }

    private function add(string $name, bool $photo = true, string $price = '250')
    {
        $page = $this->seller()->call('startCreate')->set('name', $name)->set('price', $price)->set('stock', '4');
        if ($photo) {
            $page->set('uploads', [UploadedFile::fake()->image('item.jpg')]);
        }

        return $page->call('save')->assertHasNoErrors();
    }

    public function test_a_product_with_a_photo_that_passes_every_check_shows_at_once(): void
    {
        $this->add('Steel Water Bottle')->assertSee('Customers can see it now');

        $bottle = Product::where('name', 'Steel Water Bottle')->sole();
        $this->assertTrue($bottle->is_approved);
        $this->assertNotNull($bottle->auto_approved_at);
        $this->assertNull($bottle->approved_by, 'no person approved it');
        $this->assertNull($bottle->wait_reason);
    }

    public function test_without_a_photo_it_waits_with_the_reason_and_adding_a_photo_later_shows_it(): void
    {
        $this->add('Plastic Bucket', photo: false)->assertSee('It shows to customers once approved')
            ->assertSee('Why: no photo yet.')->assertSee('Add a photo (Edit) and it can show at once.');
        $bucket = Product::where('name', 'Plastic Bucket')->sole();
        $this->assertFalse($bucket->is_approved);
        $this->assertSame('no photo yet', $bucket->wait_reason);

        $this->seller()->call('edit', $bucket->id)->set('uploads', [UploadedFile::fake()->image('bucket.jpg')])
            ->call('save')->assertHasNoErrors()->assertSee('It passed the checks: customers can see it now.');
        $bucket->refresh();
        $this->assertTrue($bucket->is_approved);
        $this->assertNull($bucket->wait_reason);
    }

    public function test_contact_details_a_high_price_a_big_discount_or_a_medicine_wait_for_a_person(): void
    {
        foreach (['Call 98765 43210 for offers', 'Order on +91-9876543210', 'See www.myshop.com', 'Visit myshop.in today', 'Mail raju@gmail.com', 'https://wa.me/1'] as $text) {
            $this->assertTrue(ProductApproval::hasContactDetails($text), $text);
        }
        foreach (['Samsung Galaxy A15 128GB', 'Sona Masoori Rice 5 kg 1000', 'Barcode 8901234567890', 'Pack of 2, 1.5 L'] as $text) {
            $this->assertFalse(ProductApproval::hasContactDetails($text), $text);
        }

        $store = $this->w['store'];
        $scope = ProductApproval::scopeOf($store);
        $make = fn (array $a) => new Product($a + ['store_id' => $store->id, 'name' => 'Kurta', 'price' => 499, 'images' => ['p/1.jpg']]);
        $this->assertSame([], ProductApproval::checkFails($make([]), $store, $scope));
        $this->assertSame(['a phone number, link or email in the name or description'], ProductApproval::checkFails($make(['description' => 'WhatsApp 9876543210']), $store, $scope));
        $this->assertSame(['price above ₹50,000'], ProductApproval::checkFails($make(['price' => 65000]), $store, $scope));
        $this->assertSame(['discount above 90%'], ProductApproval::checkFails($make(['discount_percent' => 95]), $store, $scope));
        $this->assertSame(['a medicine'], ProductApproval::checkFails($make(['needs_prescription' => true]), $store, $scope));

        Setting::set('marketplace.auto_approve_max_price', '0'); // 0 = no limit
        $this->assertSame([], ProductApproval::checkFails($make(['price' => 65000]), $store, $scope));
    }

    public function test_a_refusal_in_the_last_30_days_or_the_switch_off_makes_every_new_product_wait(): void
    {
        Product::create(['store_id' => $this->w['store']->id, 'name' => 'Fake Watch', 'price' => 100, 'stock' => 1, 'tax_percent' => 0, 'is_approved' => false])
            ->forceFill(['refused_at' => now()->subDays(5)])->saveQuietly();
        $this->add('Steel Plate');
        $this->assertSame('a product of this shop was refused in the last 30 days', Product::where('name', 'Steel Plate')->sole()->wait_reason);

        Product::where('name', 'Fake Watch')->update(['refused_at' => now()->subDays(31)]);
        Setting::set('marketplace.auto_approve_checked', '0');
        $this->add('Steel Glass');
        $glass = Product::where('name', 'Steel Glass')->sole();
        $this->assertFalse($glass->is_approved, 'switch off: waits as before');
        $this->assertNull($glass->wait_reason);
    }

    public function test_products_added_before_the_shop_was_approved_are_checked_when_the_admin_approves_it(): void
    {
        $this->w['store']->update(['approval_status' => 'pending']);
        $this->add('Copper Bottle');
        $bottle = Product::where('name', 'Copper Bottle')->sole();
        $this->assertFalse($bottle->is_approved);
        $this->assertSame('the shop is not approved yet', $bottle->wait_reason);

        Livewire::actingAs($this->makeSuperAdmin())->test(StoresManage::class)->call('approveStore', $this->w['store']->id);
        $this->assertTrue($bottle->refresh()->is_approved);
        $this->assertNotNull($bottle->auto_approved_at);
    }

    public function test_only_a_super_admin_switches_the_automatic_checks_on_or_off(): void
    {
        // Owner 2026-12-06: "the auto check should be switched on/off from super admin". A franchise or HQ admin, even
        // with settings / products / stores permissions, cannot open or save Shop Settings.
        $franchiseAdmin = $this->makeUserWithPermission('settings.manage', 'franchise', $this->w['franchise']->id);
        $this->grantPermission($franchiseAdmin, 'products.manage', 'franchise', $this->w['franchise']->id);
        Livewire::actingAs($franchiseAdmin)->test(\App\Livewire\MarketplaceOrders\Settings::class)->assertForbidden();
        $hqAdmin = $this->makeUserWithPermission('settings.manage', 'global');
        Livewire::actingAs($hqAdmin)->test(\App\Livewire\MarketplaceOrders\Settings::class)->assertForbidden();

        $field = \App\Support\MarketplaceSettings::field('marketplace.auto_approve_checked');
        Livewire::actingAs($this->makeSuperAdmin())->test(\App\Livewire\MarketplaceOrders\Settings::class)
            ->assertSee('New products that pass the automatic checks show at once')
            ->set("inputs.$field", '0')->call('save');
        $this->assertFalse(\App\Support\MarketplaceSettings::on('marketplace.auto_approve_checked'));

        $this->add('Steel Glass');
        $this->assertFalse(Product::where('name', 'Steel Glass')->sole()->is_approved, 'switched off by the Super Admin: it waits');
    }

    public function test_the_admin_sees_why_a_product_waits_and_checked_makes_an_auto_checked_one_count_for_rewards(): void
    {
        $this->add('Steel Water Bottle');
        $this->add('Plastic Bucket', photo: false);
        $bottle = Product::where('name', 'Steel Water Bottle')->sole();
        $this->assertSame(0, Product::whereKey($bottle->id)->countsForReward()->count(), 'unchecked: no associate reward');

        $admin = $this->makeSuperAdmin();
        Livewire::actingAs($admin)->test(ProductsManage::class)
            ->assertSee('Waits: no photo yet')->assertSee('Auto-checked')
            ->set('checkFilter', 'look')->assertSee('Steel Water Bottle')->assertDontSee('Plastic Bucket')
            ->set('checkFilter', 'waiting')->assertSee('Plastic Bucket')->assertDontSee('Steel Water Bottle')
            ->call('confirmChecked', $bottle->id);

        $bottle->refresh();
        $this->assertSame($admin->id, $bottle->approved_by);
        $this->assertSame(1, Product::whereKey($bottle->id)->countsForReward()->count(), 'a person looked: it counts');
    }
}
