<?php

namespace Tests\Feature\PropertySales;

use App\Contracts\PaymentGateway;
use App\Livewire\Customer\Account\PropertySaleEditor;
use App\Livewire\Customer\Account\PropertySales;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\User;
use App\Services\PropertySales\PropertySaleService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use Tests\Feature\Support\FakesVoiceReader;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale (owner 2026-12-12): post, pay for the check and manage, all from the person's own account. */
class PropertySaleAccountTest extends TestCase
{
    use FakesVoiceReader;
    use PropertySaleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->openPropertySale();
    }

    private function fund(User $u, int $rupees): void
    {
        app(WalletService::class)->credit($u, (float) $rupees, 'test top-up', 'test:psa:'.Str::random(6));
    }

    private function filled(User $poster, string $role = 'owner')
    {
        $photo = fn ($n) => UploadedFile::fake()->image($n, 900, 600);
        $page = Livewire::actingAs($poster)->test(PropertySaleEditor::class)->call('pickRole', $role)
            ->set('cover', $photo('cover.jpg'))->set('newPhotos', [$photo('a.jpg'), $photo('b.jpg')])
            ->set('kind', 'farm_land')->set('areaValue', '2.5')->set('areaUnit', 'acres')->set('price', '4000000')->set('negotiable', true)
            ->set('surveyNumber', '774/2B')->call('pickDocKind', 'passbook')->set('paper', $photo('passbook.jpg'));

        return $role === 'agent' ? $page->set('ownerName', 'Lakshmi')->set('ownerPhone', '90000 11111') : $page;
    }

    public function test_owner_posts_and_pays_from_wallet(): void
    {
        $owner = $this->person();
        $this->fund($owner, 250);

        $this->filled($owner)->assertSee('₹40 lakh')->call('payFromWallet')->assertHasNoErrors()->assertRedirect(route('customer.property-sales'));

        $sale = PropertySale::where('user_id', $owner->id)->sole();
        $this->assertSame('in_review', $sale->status);
        $this->assertSame('owner', $sale->posted_by);
        $this->assertSame('2.5 acres farm land for sale in '.$this->zone->name, $sale->title);
        $this->assertSame($this->zone->id, $sale->zone_id, 'one area only: picked by itself');
        $this->assertCount(2, $sale->photos);
        Storage::disk('public')->assertExists($sale->cover_image);
        $this->assertStringStartsWith('property-photos/', $sale->cover_image);
        $this->assertSame(['passbook'], $sale->documents()->pluck('kind')->all());
        Storage::disk('local')->assertExists($sale->documents()->value('path'));
        $this->assertEquals(51, app(WalletService::class)->balance($owner));

        $this->actingAs($owner)->get(route('customer.property-sales'))->assertOk()->assertSee('Waiting for check');
    }

    public function test_paying_online_opens_razorpay_and_waits_for_the_money(): void
    {
        $mock = Mockery::mock(PaymentGateway::class);
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('identifier')->andReturn('razorpay');
        $mock->shouldReceive('createRawOrder')->once()->andReturn(['razorpay_order_id' => 'order_9', 'amount' => 19900, 'currency' => 'INR', 'key_id' => 'rzp_test']);
        $this->app->instance(PaymentGateway::class, $mock);
        $owner = $this->person();

        $this->filled($owner)->call('payOnline')->assertHasNoErrors()->assertDispatched('razorpay-open');

        $this->assertSame('draft', PropertySale::where('user_id', $owner->id)->value('status'));
        Livewire::actingAs($owner)->test(PropertySales::class)->assertSee('Waiting for your payment');
    }

    public function test_agent_sees_owner_link_after_save(): void
    {
        $agent = $this->person('Suresh');
        $page = $this->filled($agent, 'agent')->assertSee('₹499')->call('save')->assertHasNoErrors();
        $sale = PropertySale::where('user_id', $agent->id)->sole();

        $page->assertSee(PropertySaleService::confirmLink($sale), false)->assertSee('wa.me/919000011111', false)->assertSee('Send this link to the owner');
        $this->assertSame('9000011111', $sale->owner_phone);
    }

    public function test_role_choice_locked_after_save(): void
    {
        $owner = $this->person();
        $page = $this->filled($owner)->call('save')->assertHasNoErrors()->call('pickRole', 'agent');
        $this->assertSame('owner', $page->get('postedBy'));
        $this->assertSame('owner', PropertySale::where('user_id', $owner->id)->value('posted_by'));
    }

    public function test_the_form_opens_with_one_question(): void
    {
        Livewire::actingAs($this->person())->test(PropertySaleEditor::class)->assertSee('I am the owner')->assertSee('I am an agent')->assertDontSee('Main photo');
    }

    public function test_fee_text_says_not_returned(): void
    {
        Livewire::actingAs($this->person())->test(PropertySaleEditor::class)->call('pickRole', 'owner')
            ->assertSee('₹199')->assertSee('₹299')->assertSee('It is not returned if the papers do not match.');
    }

    public function test_a_free_check_has_a_send_button_and_no_price(): void
    {
        Setting::set('propsale.owner_check_fee', '0');
        $owner = $this->person();
        $this->filled($owner)->assertSee('Send for check')->assertDontSee('not returned')->call('send')->assertHasNoErrors();
        $this->assertSame('in_review', PropertySale::where('user_id', $owner->id)->value('status'));
    }

    public function test_the_form_says_what_is_missing_in_plain_words(): void
    {
        $owner = $this->person();
        $this->fund($owner, 250);
        Livewire::actingAs($owner)->test(PropertySaleEditor::class)->call('pickRole', 'owner')->call('save')->assertHasErrors(['kind']);
        $page = Livewire::actingAs($owner)->test(PropertySaleEditor::class)->call('pickRole', 'owner')->set('kind', 'plot')->call('save')->assertHasNoErrors();
        $page->call('payFromWallet')->assertHasErrors('sale')->assertSee('Please add a main photo.');
        $this->assertEquals(250, app(WalletService::class)->balance($owner));

        $agent = $this->person('Suresh', '9848012345');
        Livewire::actingAs($agent)->test(PropertySaleEditor::class)->call('pickRole', 'agent')->set('kind', 'plot')->set('ownerName', 'Me')->set('ownerPhone', '9848012345')
            ->call('save')->assertHasErrors('sale')->assertSee("The owner's mobile must be different from yours.");
        $this->assertSame(0, PropertySale::where('user_id', $agent->id)->count());
    }

    public function test_papers_can_be_added_and_taken_off_and_are_never_shown(): void
    {
        $owner = $this->person();
        $page = $this->filled($owner)->call('save')->assertHasNoErrors()->assertSee('Pattadar passbook');
        $sale = PropertySale::where('user_id', $owner->id)->sole();
        $page->assertDontSee($sale->documents()->value('path'), false);
        $page->call('pickDocKind', 'ec')->set('paper', UploadedFile::fake()->create('ec.pdf', 100, 'application/pdf'))->assertHasNoErrors();
        $this->assertSame(2, $sale->documents()->count());
        $page->call('removePaper', $sale->documents()->where('kind', 'passbook')->value('id'));
        $this->assertSame(['ec'], $sale->documents()->pluck('kind')->all());
        $page->set('paper', UploadedFile::fake()->create('virus.exe', 10))->assertHasErrors('paper');
    }

    public function test_only_my_own_posts_open(): void
    {
        $sale = $this->sale(null, ['status' => 'draft']);
        $this->actingAs($this->person())->get(route('customer.property-sales.edit', $sale->id))->assertNotFound();
        $this->actingAs($sale->user)->get(route('customer.property-sales.edit', $sale->id))->assertOk();
        Livewire::actingAs($sale->user)->test(PropertySaleEditor::class, ['sale' => $sale->id])->assertSet('surveyNumber', $sale->survey_number)->assertSet('postedBy', 'owner');
    }

    public function test_speak_to_fill(): void
    {
        $this->fakeVoice([['kind' => 'flat', 'size' => 1200, 'unit' => 'sq_ft', 'price' => 6500000, 'bedrooms' => 3]]);
        Livewire::actingAs($this->person())->test(PropertySaleEditor::class)->call('pickRole', 'owner')->call('voiceFill', '3 BHK flat 1200 square feet 65 lakh')
            ->assertSet('kind', 'flat')->assertSet('areaValue', '1200')->assertSet('areaUnit', 'sq_ft')->assertSet('price', '6500000')->assertSet('bedrooms', 3);
    }

    public function test_mark_sold_keeps_page_up(): void
    {
        $owner = $this->person();
        $sale = $this->sale($owner);
        Livewire::actingAs($owner)->test(PropertySales::class)->assertSee('Up')->call('markSold', $sale->id)->assertHasNoErrors()->assertSee('Sold');
        auth()->logout();
        $this->get(route('customer.propsale.show', [$this->city->slug, $sale->slug]))->assertOk()->assertSee('Sold');
    }

    public function test_hide_show_and_renew_from_the_list(): void
    {
        $owner = $this->person();
        $sale = $this->sale($owner);
        $page = Livewire::actingAs($owner)->test(PropertySales::class)->call('notAvailable', $sale->id);
        $this->assertFalse($sale->fresh()->isLive());
        $page->call('availableAgain', $sale->id);
        $this->assertTrue($sale->fresh()->isLive());
        $sale->update(['expires_at' => now()->subDay()]);
        $page->call('renew', $sale->id)->assertHasNoErrors();
        $this->assertTrue($sale->fresh()->isLive());
    }

    public function test_the_list_says_when_the_owner_must_answer(): void
    {
        $agent = $this->person();
        $this->sale($agent, ['posted_by' => 'agent', 'pending_price' => 4500000]);
        $this->sale($agent, ['posted_by' => 'agent', 'owner_confirmed_at' => null, 'status' => 'in_review']);
        Livewire::actingAs($agent)->test(PropertySales::class)->assertSee("Waiting for the owner's OK", false)->assertSee("The owner has not said yes yet", false);
    }

    public function test_the_account_page_has_the_tiles(): void
    {
        $person = $this->person('Lakshmi', '9000011111');
        $this->actingAs($person)->get(route('customer.account'))->assertOk()->assertSee('Sell land or a house')->assertDontSee('Agents selling for you');
        $this->sale(null, ['posted_by' => 'agent']);
        $this->actingAs($person)->get(route('customer.account'))->assertSee('Agents selling for you');

        Setting::set('propsale.enabled', '0', 'zone', $this->zone->id);
        $this->actingAs($this->person())->get(route('customer.account'))->assertDontSee('Sell land or a house');
    }
}
