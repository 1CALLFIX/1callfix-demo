<?php

namespace Tests\Feature\Marketplace;

use App\Livewire\Customer\Shop\OrderShow;
use App\Livewire\Customer\Shop\ProductShow;
use App\Livewire\MarketplaceOrders\ChangeApprovals;
use App\Livewire\Products\Edit;
use App\Livewire\Products\Manage;
use App\Livewire\Seller\Products as SellerProducts;
use App\Models\ActivityLog;
use App\Models\MarketplaceOrder;
use App\Models\PendingChange;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-24, after comparing our honey page with Amazon, Flipkart and Meesho: a fuller product page, and one admin
 * page where Super Admin or the franchise adds photos and changes any option "without any obstacles".
 */
class ProductPageUpgradeTest extends TestCase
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
        [, $city, $franchise, $zone] = $this->makeFranchiseTree();
        $city->update(['slug' => 'nellore']);
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Georgia Honey', 'shop_type' => 'grocery']);
        $category = $this->makeMarketplaceCategory(['name' => 'Honey']);
        $honey = $this->makeProduct($store, ['name' => 'Rose Honey', 'price' => 349, 'unit_value' => 250, 'unit' => 'g', 'marketplace_category_id' => $category->id]);
        $this->w = compact('city', 'franchise', 'zone', 'owner', 'store', 'category', 'honey');
    }

    private function franchiseOwner(int $franchiseId): User
    {
        $user = $this->makeUserWithNoPermissions();
        RoleAssignment::create(['user_id' => $user->id, 'role_id' => Role::where('slug', 'franchise_owner')->sole()->id, 'scope_type' => 'franchise', 'scope_id' => $franchiseId]);

        return $user;
    }

    private function otherFranchise(): \App\Models\Franchise
    {
        return $this->makeFranchise($this->makeCity($this->w['city']->country));
    }

    private function edit(?User $by = null)
    {
        return Livewire::actingAs($by ?? $this->makeSuperAdmin())->test(Edit::class, ['product' => $this->w['honey']->id]);
    }

    private function page()
    {
        return Livewire::test(ProductShow::class, ['city' => 'nellore', 'storeSlug' => $this->w['store']->slug, 'productSlug' => $this->w['honey']->slug]);
    }

    private function completedOrder(string $status = 'completed'): MarketplaceOrder
    {
        $order = MarketplaceOrder::create([
            'code' => 'MTST-'.random_int(1000, 99999999), 'franchise_id' => $this->w['franchise']->id, 'zone_id' => $this->w['zone']->id,
            'customer_id' => $this->makeCustomer()->id, 'store_id' => $this->w['store']->id, 'module' => 'commerce', 'order_type' => 'delivery',
            'subtotal' => 349, 'total_amount' => 349, 'status' => $status, 'payment_status' => 'paid', 'payment_method' => 'online',
        ]);
        $order->items()->create(['product_id' => $this->w['honey']->id, 'product_name_snapshot' => 'Rose Honey', 'quantity' => 1, 'unit_price' => 349, 'add_ons_total' => 0, 'line_total' => 349]);

        return $order;
    }

    // ---- who may edit ----

    public function test_the_franchise_owner_role_edits_products_of_its_own_franchise_only(): void
    {
        $mine = $this->franchiseOwner($this->w['franchise']->id);
        $this->edit($mine)->assertOk()->set('name', 'Georgia Rose Honey')->call('save')->assertHasNoErrors();
        $this->assertSame('Georgia Rose Honey', $this->w['honey']->fresh()->name);

        $other = $this->franchiseOwner($this->otherFranchise()->id);
        $this->edit($other)->assertNotFound();
        $this->edit($this->makeUserWithNoPermissions())->assertForbidden();

        // The list and its shop picker show only their own shops.
        $this->makeStore($this->otherFranchise(), $this->w['zone'], null, ['name' => 'Far Away Shop']);
        Livewire::actingAs($mine)->test(Manage::class)->assertSee('Georgia Honey')->assertDontSee('Far Away Shop');
    }

    public function test_scope_is_checked_again_on_every_action(): void
    {
        $user = $this->franchiseOwner($this->w['franchise']->id);
        $page = $this->edit($user);
        RoleAssignment::where('user_id', $user->id)->delete();
        $page->call('save')->assertNotFound();
    }

    public function test_a_new_product_opens_the_full_page_to_add_photos(): void
    {
        Livewire::actingAs($this->makeSuperAdmin())->test(Manage::class)
            ->set('storeId', $this->w['store']->id)->set('name', 'Ajwain Honey')->set('price', '349')->set('stock', '5')->call('createProduct')
            ->assertRedirect(route('admin.products.edit', Product::where('name', 'Ajwain Honey')->sole()->id));
    }

    // ---- photos ----

    public function test_photos_are_added_reordered_and_removed_at_once(): void
    {
        $page = $this->edit()->set('newUploads', [UploadedFile::fake()->image('front.jpg', 600, 600), UploadedFile::fake()->image('back.jpg', 600, 600)->size(7000)])
            ->assertHasNoErrors()->assertSee('2 photos added');
        [$front, $back] = $this->w['honey']->fresh()->images;
        Storage::disk('public')->assertExists([$front, $back]);

        $page->call('makeMain', $back);
        $this->assertSame([$back, $front], $this->w['honey']->fresh()->images);
        $page->call('makeMain', '../../.env')->call('removePhoto', '../../.env');
        $this->assertSame([$back, $front], $this->w['honey']->fresh()->images, 'a made-up path changes nothing');

        $page->call('removePhoto', $back);
        $this->assertSame([$front], $this->w['honey']->fresh()->images);
        Storage::disk('public')->assertMissing($back);
        $this->assertTrue(ActivityLog::where('description', 'Admin added product photos')->exists());
    }

    public function test_more_than_eight_photos_and_files_that_are_not_pictures_are_refused(): void
    {
        $page = $this->edit()->set('newUploads', array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 200, 200), range(1, 9)))->assertHasErrors('newUploads');
        $this->assertCount(8, $this->w['honey']->fresh()->images);
        $page->call('removePhoto', $this->w['honey']->fresh()->images[0])
            ->set('newUploads', [UploadedFile::fake()->create('x.php', 5, 'text/x-php')])->assertHasErrors('newUploads.0');
        $this->assertCount(7, $this->w['honey']->fresh()->images);
    }

    public function test_a_photo_a_waiting_seller_change_still_uses_is_not_deleted(): void
    {
        $this->w['honey']->update(['images' => ['products/1/a.jpg']]);
        Storage::disk('public')->put('products/1/a.jpg', 'x');
        PendingChange::create(['changeable_type' => $this->w['honey']->getMorphClass(), 'changeable_id' => $this->w['honey']->id, 'store_id' => $this->w['store']->id,
            'requested_by' => $this->w['owner']->user_id, 'new_values' => ['images' => ['products/1/a.jpg', 'products/1/b.jpg']], 'old_values' => [], 'status' => 'pending']);

        $this->edit()->assertSee('The seller also asked to change')->call('removePhoto', 'products/1/a.jpg');
        Storage::disk('public')->assertExists('products/1/a.jpg');
    }

    // ---- every option ----

    public function test_every_option_is_saved_and_shown_to_customers(): void
    {
        $this->edit()->set('discountPercent', '10')->set('taxPercent', '5')->set('foodType', 'veg')->set('maxCartQuantity', '6')->set('brand', 'Georgia Honey')
            ->set('description', 'Honey with rose.')->set('highlightsText', "• Raw, never heated\n\n- No added sugar")
            ->call('addDetail', 'Best before')->set('detailRows.0.value', '24 months')->call('addDetail', 'Best before')->assertCount('detailRows', 1)
            ->call('addDetail', 'Ingredients')
            ->call('addFaq')->set('faqRows.0.q', 'Can it be used in tea?')->set('faqRows.0.a', 'Yes, in warm tea.')
            ->call('save')->assertHasNoErrors()->assertSee('Customers see it now');

        $p = $this->w['honey']->fresh();
        $this->assertSame(['Raw, never heated', 'No added sugar'], $p->highlights);
        $this->assertSame([['label' => 'Best before', 'value' => '24 months']], $p->details, 'an empty line is dropped');
        $this->assertEquals([5, 6, 10], [$p->tax_percent, $p->maximum_cart_quantity, $p->discount_percent]);

        // ₹349 less 10% = ₹314.10 for 250 g = ₹125.64 / 100 g
        $this->page()->assertSee('₹314.10')->assertSee('₹125.64 / 100 g')->assertSee('Raw, never heated')->assertSee('24 months')
            ->assertSee('Can it be used in tea?')->assertSee('Delivery and returns')->assertSee('Photo coming soon')->assertSee('No ratings yet');
    }

    public function test_sizes_each_get_a_price_card(): void
    {
        $page = $this->edit()->set('newChoice.0', '250 g')->set('newChoiceStock', '4')->call('addChoice')->assertHasNoErrors();
        $small = $this->w['honey']->variants()->sole();
        // A stock typed but not saved yet is kept while another size is added.
        $page->set("choices.{$small->id}.stock", '3')->set('newChoice.0', '500 g')->set('newChoicePrice', '649')->set('newChoiceStock', '7')->call('addChoice')->assertHasNoErrors()
            ->assertSet("choices.{$small->id}.stock", '3')
            ->set('newChoice.0', '500 g')->set('newChoiceStock', '1')->call('addChoice')->assertHasErrors('newChoice')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(10, (int) $this->w['honey']->fresh()->stock, 'the stock is the total of the sizes');

        $this->page()->assertSeeHtml('data-testid="choice-card"')->assertSee('₹349.00')->assertSee('₹649.00')->assertSee('₹129.80 / 100 g')
            ->call('pick', 'Size', '500 g')->call('addChoice')->assertSee('1 in cart');

        $this->edit()->call('removeChoices')->assertSet('stock', '10');
        $this->assertNull($this->w['honey']->fresh()->option_names);
        $this->assertSame(2, $this->w['honey']->variants()->count(), 'kept for past orders');
    }

    public function test_unit_price_reads_only_plain_weights_and_volumes(): void
    {
        $p = new Product(['unit_value' => 1.2, 'unit' => 'kg']);
        $this->assertSame(['price' => 50.0, 'per' => '100 g'], $p->unitPrice(600));
        $this->assertSame(['price' => 20.0, 'per' => '100 ml'], $p->unitPrice(100, '500 ml'));
        $this->assertNull($p->unitPrice(100, '100 g'));
        $this->assertNull($p->unitPrice(100, '500 g (Pack of 2)'));
        $this->assertNull($p->unitPrice(100, 'M'));
        $this->assertNull((new Product(['unit_value' => 6, 'unit' => 'piece']))->unitPrice(60));
    }

    // ---- sellers ----

    public function test_a_sellers_new_details_on_a_live_product_wait_for_approval_and_read_plainly(): void
    {
        Livewire::actingAs($this->w['owner']->user)->test(SellerProducts::class)->call('edit', $this->w['honey']->id)
            ->set('highlightsText', 'Raw honey')->call('addDetail', 'Flavour')->set('detailRows.0.value', 'Rose')->call('save')->assertHasNoErrors();
        $this->assertNull($this->w['honey']->fresh()->highlights);

        Livewire::actingAs($this->makeSuperAdmin())->test(ChangeApprovals::class)->assertSee('Good points')->assertSee('Flavour: Rose')
            ->call('approve', PendingChange::sole()->id);
        $this->assertSame(['Raw honey'], $this->w['honey']->fresh()->highlights);
        $this->assertSame([['label' => 'Flavour', 'value' => 'Rose']], $this->w['honey']->fresh()->details);
    }

    public function test_a_phone_number_hidden_in_the_details_never_passes_the_automatic_checks(): void
    {
        $this->w['honey']->forceFill(['details' => [['label' => 'Call', 'value' => '98765 43210']], 'images' => ['a.jpg']]);
        $this->assertStringContainsString('phone number', implode(' ', \App\Services\Catalog\ProductApproval::checkFails($this->w['honey'], $this->w['store'], [])));
    }

    // ---- ratings ----

    public function test_only_a_buyer_with_a_completed_order_rates_a_product_once(): void
    {
        $order = $this->completedOrder();
        $buyer = $order->customer;
        $buyer->update(['name' => 'Lakshmi Devi']);
        Livewire::actingAs($buyer)->test(OrderShow::class, ['order' => $order])->assertSee('Rate what you bought')
            ->call('rateItem', $this->w['honey']->id)->assertHasErrors('itemRating.'.$this->w['honey']->id)
            ->set('itemRating.'.$this->w['honey']->id, 4)->set('itemComment.'.$this->w['honey']->id, 'Very pure honey')
            ->call('rateItem', $this->w['honey']->id)->assertHasNoErrors()
            ->set('itemRating.'.$this->w['honey']->id, 1)->call('rateItem', $this->w['honey']->id);
        $this->assertSame(4, ProductReview::sole()->rating);
        Livewire::actingAs($buyer)->test(OrderShow::class, ['order' => $order])->call('rateItem', $this->makeProduct($this->w['store'])->id)->assertNotFound();

        $open = $this->completedOrder('accepted');
        Livewire::actingAs($open->customer)->test(OrderShow::class, ['order' => $open])->assertDontSee('Rate what you bought')->call('rateItem', $this->w['honey']->id)->assertForbidden();

        $this->page()->assertSee('4.0★')->assertSee('Very pure honey')->assertSee('Lakshmi')->assertDontSee('Lakshmi Devi');

        $buyer->update(['name' => 'Deleted user']);
        $this->assertSame('Customer', ProductReview::sole()->buyerName());

        // A hidden review leaves the page and the score.
        $this->edit()->call('toggleReview', ProductReview::sole()->id);
        $this->page()->assertDontSee('Very pure honey')->assertSee('No ratings yet');
    }

    public function test_similar_products_come_from_this_citys_shops(): void
    {
        $near = $this->makeStore($this->w['franchise'], $this->w['zone'], null, ['name' => 'Near Shop']);
        $this->makeProduct($near, ['name' => 'Forest Honey', 'marketplace_category_id' => $this->w['category']->id]);
        $far = $this->makeStore($this->otherFranchise(), $this->w['zone'], null, ['name' => 'Far Shop']);
        $this->makeProduct($far, ['name' => 'Far Honey', 'marketplace_category_id' => $this->w['category']->id]);

        $this->page()->assertSee('Similar products')->assertSee('Forest Honey')->assertDontSee('Far Honey');
    }
}
