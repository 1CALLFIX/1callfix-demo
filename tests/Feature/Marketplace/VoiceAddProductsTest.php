<?php

namespace Tests\Feature\Marketplace;

use App\Livewire\Seller\AddProducts;
use App\Livewire\Seller\Products;
use App\Models\MarketplaceCategory;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Ai\VoiceItemReader;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\FakesVoiceReader;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-05: "adding with voice for all types of product / hotel menu / … so an uneducated person can also
 * operate our app". Proves the mic fills the product and dish forms and the "Add many" list; nothing is saved until
 * the seller taps Add; only allowed values are filled; it works without the AI key; and a restaurant's list adds
 * dishes with veg / non-veg and no stock.
 */
class VoiceAddProductsTest extends TestCase
{
    use BookingFixtureHelpers;
    use FakesVoiceReader;
    use MarketplaceFixtureHelpers;
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['services.ai.anthropic.api_key' => '']);
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Markazi Watch']);
        $this->w = compact('franchise', 'zone', 'owner', 'store');
    }

    private function restaurant(): array
    {
        $owner = $this->makeStoreOwner($this->w['franchise'], $this->w['zone']);
        $store = $this->makeStore($this->w['franchise'], $this->w['zone'], $owner, ['module' => Modules::FOOD, 'name' => 'Annapurna Mess']);

        return [$owner->user, $store];
    }

    public function test_without_the_ai_key_the_mic_still_fills_the_name_and_price(): void
    {
        Http::fake();
        $this->w['store']->update(['shop_type' => 'general']); // a shop with no kind is asked "What do you sell?" first
        Livewire::actingAs($this->w['owner']->user)->test(Products::class)->call('startCreate')
            ->assertSee('Say the product')->assertSee('Titan watch, 2500 rupees, 3 pieces')
            ->call('voiceFill', 'titan watch 2,500 rupees')
            ->assertSet('name', 'Titan Watch')->assertSet('price', '2500')
            ->assertSee('You said: “titan watch 2,500 rupees”', false)->assertSee('Filled: Name, Price');
        Http::assertNothingSent();
        $this->assertSame(0, Product::count(), 'nothing is saved until the seller taps Add');
    }

    public function test_the_ai_fills_every_box_it_can_and_only_with_allowed_values(): void
    {
        $watches = MarketplaceCategory::create(['module' => Modules::COMMERCE, 'name' => 'Watches', 'slug' => 'watches', 'is_active' => true]);
        $this->fakeVoice([['name' => 'Titan Analog Watch', 'price' => 2500, 'category' => (string) $watches->id, 'description' => 'Black leather strap.', 'discount' => null, 'stock' => 3]]);

        $page = Livewire::actingAs($this->w['owner']->user)->test(Products::class)->call('startCreate')
            ->call('voiceFill', 'titan analog watch black leather strap 2500 rupees 3 pieces')
            ->assertSet('name', 'Titan Analog Watch')->assertSet('price', '2500')->assertSet('categoryId', $watches->id)
            ->assertSet('description', 'Black leather strap.')->assertSet('stock', '3')->assertSet('discountPercent', '');
        Http::assertSent(fn (Request $r) => $r['model'] === 'claude-haiku-5-5'
            && str_contains($r['messages'][0]['content'], 'titan analog watch black leather strap')
            && str_contains($r['messages'][0]['content'], '"'.$watches->id.'" (Watches)'));
        $this->assertSame(0, Product::count());

        $page->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $this->assertSame('Titan Analog Watch', $product->name);
        $this->assertSame(3, (int) $product->stock);
        $this->assertSame($watches->id, $product->marketplace_category_id);
    }

    public function test_a_category_or_choice_that_is_not_on_the_list_is_never_filled(): void
    {
        $this->fakeVoice([['name' => 'Casio Watch', 'price' => 3200, 'category' => '999999', 'description' => null, 'discount' => null, 'stock' => null]]);
        Livewire::actingAs($this->w['owner']->user)->test(Products::class)->call('startCreate')
            ->call('voiceFill', 'casio watch 3200')
            ->assertSet('name', 'Casio Watch')->assertSet('categoryId', null)->assertSet('stock', '0');
    }

    public function test_a_dish_gets_veg_or_non_veg_from_the_voice(): void
    {
        [$user] = $this->restaurant();
        $this->fakeVoice([['name' => 'Chicken Biryani', 'price' => 180, 'category' => null, 'description' => null, 'discount' => null, 'food_type' => 'non_veg']]);
        Livewire::actingAs($user)->test(Products::class)->call('startCreate')->assertSee('Say the dish')
            ->call('voiceFill', 'chicken biryani 180')
            ->assertSet('name', 'Chicken Biryani')->assertSet('price', '180')->assertSet('foodType', 'non_veg')
            ->call('save')->assertHasNoErrors();
        $this->assertSame('non_veg', Product::sole()->food_type);
    }

    public function test_save_and_add_next_keeps_a_fresh_form_open(): void
    {
        Livewire::actingAs($this->w['owner']->user)->test(Products::class)->call('startCreate')
            ->set('name', 'Titan Watch')->set('price', '2500')->set('stock', '2')
            ->call('saveAndNext')->assertHasNoErrors()
            ->assertSet('creating', true)->assertSet('name', '')->assertSee('Now add the next one');
        $this->assertSame(1, Product::count());
    }

    public function test_a_whole_list_said_at_once_joins_the_list_to_check(): void
    {
        $this->fakeVoice([
            ['name' => 'Titan Watch', 'price' => 2500, 'category' => null, 'stock' => 3, 'unit_value' => null, 'unit' => null],
            ['name' => 'Fastrack Watch', 'price' => 1800, 'category' => null, 'stock' => null, 'unit_value' => null, 'unit' => null],
        ]);
        $page = Livewire::actingAs($this->w['owner']->user)->test(AddProducts::class)
            ->assertSet('tab', 'voice')->assertSee('Say your products')
            ->call('voiceFill', 'titan watch 2500 3 pieces fastrack watch 1800')
            ->assertCount('rows', 2)->assertSee('Added 2 items to the list below');
        $this->assertSame(0, Product::count());

        $key = array_keys($page->get('rows'))[1];
        $page->set("rows.$key.stock", '4')->call('addAll')->assertHasNoErrors()->assertSee('2 products added');
        $this->assertSame(['Fastrack Watch', 'Titan Watch'], Product::orderBy('name')->pluck('name')->all());
    }

    public function test_without_the_ai_key_a_spoken_list_is_split_at_commas(): void
    {
        $items = app(VoiceItemReader::class)->read(['kind' => 'dishes', 'example' => '', 'many' => true, 'fields' => [
            'name' => ['prop' => 'name', 'label' => 'Name', 'type' => 'text', 'main' => true],
            'price' => ['prop' => 'price', 'label' => 'Price', 'type' => 'number', 'main' => true],
        ]], 'Chicken biryani Rs. 180, veg biryani 150 rupees next egg fried rice ₹120');

        $this->assertSame([
            ['name' => 'Chicken Biryani', 'price' => 180],
            ['name' => 'Veg Biryani', 'price' => 150],
            ['name' => 'Egg Fried Rice', 'price' => 120],
        ], $items);
    }

    public function test_a_restaurant_menu_said_at_once_adds_dishes_with_veg_marks_and_no_stock(): void
    {
        [$user] = $this->restaurant();
        Setting::set('marketplace.blocked_product_words', "food\nchicken");
        $this->fakeVoice([
            ['name' => 'Chicken Biryani', 'price' => 180, 'category' => null, 'food_type' => 'non_veg'],
            ['name' => 'Veg Biryani', 'price' => 150, 'category' => null, 'food_type' => null],
        ]);
        $page = Livewire::actingAs($user)->test(AddProducts::class)->assertSee('Say your menu')->assertSee('Add many dishes')
            ->call('voiceFill', 'chicken biryani 180 veg biryani 150')
            ->assertCount('rows', 2)->assertDontSee('placeholder="Stock"', false);

        $page->call('addAll')->assertHasErrors()->assertSee('Tap veg, egg or non-veg.');
        $this->assertSame(0, Product::count());

        $key = array_keys($page->get('rows'))[1];
        $page->call('setFoodType', $key, 'veg')->call('addAll')->assertHasNoErrors()->assertSee('2 products added');
        $dishes = Product::orderBy('name')->get();
        $this->assertSame(['non_veg', 'veg'], $dishes->pluck('food_type')->all(), 'a restaurant\'s dish names are never refused as shop blocked words');
        $this->assertSame([9999, 9999], $dishes->pluck('stock')->map(fn ($s) => (int) $s)->all());
    }
}
