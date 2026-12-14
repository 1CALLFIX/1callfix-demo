<?php

namespace Tests\Feature\PropertySales;

use App\Livewire\Customer\Account\PropertySaleEditor;
use App\Livewire\Customer\Account\PropertySales;
use App\Livewire\PropertySales\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale: what the owner's walk-through of 2026-12-14 found. */
class PropertySaleWalkthroughTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openPropertySale();
    }

    public function test_the_list_has_a_button_to_change_the_price(): void
    {
        $sale = $this->sale();
        Livewire::actingAs($sale->user)->test(PropertySales::class)->assertSeeHtml('data-testid="sales-change"')->assertDontSeeHtml('data-testid="sales-owner-link"');
        $sale->update(['sold_at' => now()]);
        Livewire::actingAs($sale->user)->test(PropertySales::class)->assertDontSeeHtml('data-testid="sales-change"');
    }

    public function test_the_list_has_a_button_to_send_the_owner_the_link(): void
    {
        $agent = $this->person();
        $sale = $this->sale($agent, ['posted_by' => 'agent', 'status' => 'in_review', 'owner_confirmed_at' => null]);
        Livewire::actingAs($agent)->test(PropertySales::class)->assertSeeHtml('data-testid="sales-owner-link"')->assertSee('wa.me/919000011111');
        $sale->update(['owner_confirmed_at' => now(), 'owner_confirmed_via' => 'link']);
        Livewire::actingAs($agent)->test(PropertySales::class)->assertDontSeeHtml('data-testid="sales-owner-link"');
        $sale->update(['status' => 'approved', 'pending_price' => 4500000]);
        Livewire::actingAs($agent)->test(PropertySales::class)->assertSeeHtml('data-testid="sales-owner-link"');
    }

    public function test_the_speak_box_is_hidden_while_the_post_is_being_checked(): void
    {
        $sale = $this->sale(null, ['status' => 'in_review']);
        Livewire::actingAs($sale->user)->test(PropertySaleEditor::class, ['sale' => $sale->id])->assertDontSee('Say what you are selling');
        $sale->update(['status' => 'draft']);
        Livewire::actingAs($sale->user)->test(PropertySaleEditor::class, ['sale' => $sale->id])->assertSee('Say what you are selling');
    }

    public function test_the_settings_page_talks_about_property_not_the_shop(): void
    {
        $boss = $this->person();
        $boss->forceFill(['role' => 'super_admin'])->save();
        Livewire::actingAs($boss)->test(Settings::class)->assertDontSee('rider pay')->assertDontSee('Marketplace Orders')->assertSee('ownership papers')->assertSeeHtml(route('admin.property-sales.index'));
    }
}
