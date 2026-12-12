<?php

namespace Tests\Feature\PropertySales;

use App\Livewire\Customer\Account\PropertiesForMe;
use App\Livewire\Customer\Account\PropertyConfirm;
use App\Models\ActivityLog;
use App\Models\PropertySale;
use App\Models\User;
use App\Notifications\PropertySaleOwnerNotice;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale (owner 2026-12-12): the real owner says yes to the agent and to every price, and can stop it any time. */
class OwnerConfirmTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    private PropertySaleService $service;

    private User $owner;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->openPropertySale();
        $this->service = app(PropertySaleService::class);
        $this->owner = $this->person('Lakshmi', '+919000011111');
        $this->agent = $this->person('Suresh', '9848012345');
    }

    private function agentSale(array $extra = []): PropertySale
    {
        return $this->sale($this->agent, $extra + ['posted_by' => 'agent']);
    }

    private function waiting(array $extra = []): PropertySale
    {
        return $this->agentSale($extra + ['status' => 'draft', 'is_active' => false, 'checked_at' => null, 'check_expires_at' => null, 'owner_confirmed_at' => null, 'owner_confirmed_via' => null]);
    }

    private function refuses(string $message, callable $action): void
    {
        try {
            $action();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Expected: {$message}");
    }

    public function test_owner_with_matching_phone_confirms(): void
    {
        $sale = $this->service->ownerConfirm($this->owner, $this->waiting());

        $this->assertTrue($sale->ownerConfirmed());
        $this->assertSame('link', $sale->owner_confirmed_via);
        $this->assertSame($this->owner->id, $sale->owner_user_id);
        $this->assertSame('draft', $sale->status, 'the team still checks the papers');
        Notification::assertSentTo($this->agent, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.owner_said_yes');
    }

    public function test_other_phone_cannot_confirm(): void
    {
        $sale = $this->waiting();
        $this->refuses('ending 1111.', fn () => $this->service->ownerConfirm($this->person('Other'), $sale));
        $this->refuses('ending 1111.', fn () => $this->service->ownerConfirm($this->agent, $sale));

        $this->owner->update(['phone_verified_at' => null]);
        $this->refuses('ending 1111.', fn () => $this->service->ownerConfirm($this->owner, $sale));
        foreach (['ownerDeny', 'ownerWithdraw', 'ownerApprovePrice', 'ownerRejectPrice'] as $action) {
            $this->refuses('ending 1111.', fn () => $this->service->{$action}($this->agent, $sale));
        }
        $this->assertFalse($sale->fresh()->ownerConfirmed());
    }

    public function test_a_price_changed_while_the_owner_was_reading_is_not_agreed_to(): void
    {
        $sale = $this->waiting();
        $sale->update(['price' => 3000000]);

        $this->refuses('price has just changed', fn () => $this->service->ownerConfirm($this->owner, $sale, 4000000));
        $this->assertFalse($sale->fresh()->ownerConfirmed());
    }

    public function test_there_is_nothing_to_agree_to_before_the_agent_writes_a_price(): void
    {
        $sale = $this->waiting(['price' => null]);
        $this->refuses('not written the price', fn () => $this->service->ownerConfirm($this->owner, $sale));
        $this->refuses('not written the price', fn () => $this->service->confirmByCall($this->person('Checker'), $sale, 'Called the owner, all fine.'));
    }

    public function test_owner_denies_and_listing_is_refused(): void
    {
        $sale = $this->service->ownerDeny($this->owner, $this->waiting(['status' => 'in_review']));

        $this->assertSame('refused', $sale->status);
        $this->assertSame('The owner said they did not allow this agent.', $sale->rejection_reason);
        $this->assertFalse($sale->isLive());
        $this->assertSame(1, ActivityLog::where('subject_type', PropertySale::class)->where('subject_id', $sale->id)->count());
        $this->refuses('closed', fn () => $this->service->ownerConfirm($this->owner, $sale));
    }

    public function test_withdraw_takes_listing_down_at_once(): void
    {
        $sale = $this->agentSale();
        $this->assertTrue($sale->isLive());

        $sale = $this->service->ownerWithdraw($this->owner, $sale);

        $this->assertFalse($sale->isLive());
        Notification::assertSentTo($this->agent, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.owner_withdrew');
        $this->assertFalse($this->service->setAvailable($this->agent, $sale, true)->isLive(), 'the agent cannot put it back');

        $this->assertTrue($this->service->ownerConfirm($this->owner, $sale->fresh())->isLive(), 'only the owner can');
    }

    public function test_owner_ok_moves_pending_price(): void
    {
        $sale = $this->agentSale(['pending_price' => 4500000]);
        $this->refuses('price has just changed', fn () => $this->service->ownerApprovePrice($this->owner, $sale, 9900000));
        $sale = $this->service->ownerApprovePrice($this->owner, $sale, 4500000);
        $this->assertEquals(4500000, $sale->price);
        $this->assertNull($sale->pending_price);

        $sale->update(['pending_price' => 100000]);
        $sale = $this->service->ownerRejectPrice($this->owner, $sale);
        $this->assertEquals(4500000, $sale->price);
        $this->assertNull($sale->pending_price);
        $this->refuses('no new price', fn () => $this->service->ownerApprovePrice($this->owner, $sale));
    }

    public function test_the_owner_hears_about_a_new_price_and_a_sale(): void
    {
        $sale = $this->agentSale(['owner_user_id' => $this->owner->id]);
        $this->service->save($this->agent, $sale, $this->fieldsOf($sale, ['price' => 4500000]));
        Notification::assertSentTo($this->owner, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.price_asked' && str_contains($n->toSms($this->owner), '₹45 lakh'));

        $this->service->markSold($this->agent, $sale->fresh());
        Notification::assertSentTo($this->owner, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.sold');
    }

    public function test_the_team_can_record_the_owners_yes_from_a_call(): void
    {
        $sale = $this->waiting(['status' => 'in_review']);
        $checker = $this->person('Checker');
        $this->refuses('what the owner said', fn () => $this->service->confirmByCall($checker, $sale, 'ok'));

        $sale = $this->service->confirmByCall($checker, $sale, 'Called Lakshmi, she agreed to 40 lakh.');

        $this->assertTrue($sale->ownerConfirmed());
        $this->assertSame('call', $sale->owner_confirmed_via);
        $this->assertSame($checker->id, ActivityLog::where('subject_id', $sale->id)->where('subject_type', PropertySale::class)->latest('id')->first()->causer_id);
        $this->refuses('agent', fn () => $this->service->confirmByCall($checker, $this->sale(), 'Called the owner, all fine.'));
    }

    public function test_confirm_page_shows_price_and_agent_name(): void
    {
        $sale = $this->waiting(['price' => 4500000]);
        $link = PropertySaleService::confirmLink($sale);

        $this->get($link)->assertRedirect(); // sign in first
        $this->actingAs($this->owner)->get($link)->assertOk()
            ->assertSee('₹45,00,000')->assertSee('Suresh')->assertSee('Yes, I allow this agent')->assertDontSee('SN-774/2B');

        Livewire::actingAs($this->owner)->test(PropertyConfirm::class, ['token' => $sale->owner_confirm_token])->call('yes')->assertHasNoErrors()->assertSee('Thank you');
        $this->assertTrue($sale->fresh()->ownerConfirmed());
    }

    public function test_confirm_page_tells_another_person_nothing_about_the_property(): void
    {
        $sale = $this->waiting(['price' => 4500000]);

        $this->actingAs($this->person('Other'))->get(PropertySaleService::confirmLink($sale))->assertOk()
            ->assertSee('ending 1111')->assertDontSee('9000011111')->assertDontSee('45,00,000')->assertDontSee('Lakshmi')->assertDontSee($sale->title);
        $this->get(route('customer.property-confirm', str_repeat('x', 40)))->assertNotFound();
    }

    public function test_confirm_page_no_button_refuses_the_post(): void
    {
        $sale = $this->waiting();
        Livewire::actingAs($this->owner)->test(PropertyConfirm::class, ['token' => $sale->owner_confirm_token])->call('no')->assertHasNoErrors();
        $this->assertSame('refused', $sale->fresh()->status);
    }

    public function test_owners_list_shows_only_their_own_and_they_can_act(): void
    {
        $sale = $this->agentSale(['pending_price' => 4500000]);
        $this->agentSale(['owner_phone' => '9000099999', 'title' => 'Somebody elses land']);

        $page = Livewire::actingAs($this->owner)->test(PropertiesForMe::class)->assertSee($sale->title)->assertDontSee('Somebody elses land')->assertSee('₹45,00,000');
        $page->call('okPrice', $sale->id, 4500000)->assertHasNoErrors();
        $this->assertEquals(4500000, $sale->fresh()->price);
        $page->call('withdraw', $sale->id)->assertHasNoErrors();
        $this->assertFalse($sale->fresh()->isLive());

        $this->actingAs($this->owner)->get(route('customer.properties-for-me'))->assertOk()->assertDontSee('SN-774/2B');
    }

    public function test_an_unverified_number_sees_no_properties(): void
    {
        $sale = $this->agentSale();
        $this->owner->update(['phone_verified_at' => null]);
        Livewire::actingAs($this->owner)->test(PropertiesForMe::class)->assertDontSee($sale->title);
    }
}
