<?php

namespace Tests\Feature\PropertySales;

use App\Livewire\Customer\Account\PropertyConfirm;
use App\Livewire\Customer\Account\PropertySaleEditor;
use App\Livewire\PropertySales\Manage;
use App\Models\ListingFee;
use App\Models\PropertySale;
use App\Models\PropertySaleReport;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PropertySaleOwnerNotice;
use App\Services\Account\AccountDeletionService;
use App\Services\Homes\ListingFeeService;
use App\Services\PropertySales\CheckFeeService;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale: what the whole-branch review of 2026-12-12 found. */
class PropertySaleReviewFixesTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    private PropertySaleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->openPropertySale();
        $this->service = app(PropertySaleService::class);
    }

    private function boss(): User
    {
        $boss = $this->person('Boss');
        $boss->forceFill(['role' => 'super_admin'])->save();

        return $boss;
    }

    private function callConfirmed(array $extra = []): PropertySale
    {
        return $this->sale($this->person('Suresh'), $extra + ['posted_by' => 'agent', 'owner_confirmed_via' => 'call', 'owner_user_id' => null]);
    }

    // ── a new price, when the owner said yes on a call ──

    public function test_an_owner_who_said_yes_on_a_call_hears_about_a_new_price(): void
    {
        Notification::fake();
        $owner = $this->person('Lakshmi', '9000011111');
        $sale = $this->callConfirmed();
        $this->service->save($sale->user, $sale, $this->fieldsOf($sale, ['price' => 4500000]));
        Notification::assertSentTo($owner, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.price_asked');
    }

    public function test_an_unverified_number_is_not_told_about_a_property(): void
    {
        Notification::fake();
        $this->person('Somebody', '9000011111')->update(['phone_verified_at' => null]);
        $sale = $this->callConfirmed();
        $this->service->save($sale->user, $sale, $this->fieldsOf($sale, ['price' => 4500000]));
        Notification::assertNothingSent();
    }

    public function test_the_agent_gets_the_link_again_while_a_new_price_waits(): void
    {
        $sale = $this->callConfirmed(['pending_price' => 4500000]);
        Livewire::actingAs($sale->user)->test(PropertySaleEditor::class, ['sale' => $sale->id])
            ->assertSee(PropertySaleService::confirmLink($sale), false)->assertSee('Ask the owner to OK the new price');
    }

    public function test_the_team_can_write_down_the_owners_ok_for_a_new_price_on_a_call(): void
    {
        $sale = $this->callConfirmed(['pending_price' => 4500000]);
        $page = Livewire::actingAs($this->boss())->test(Manage::class)->call('view', $sale->id)->assertSee('new price');
        $page->call('priceOkByCall')->assertHasErrors('check');
        $this->assertEquals(4000000, $sale->fresh()->price);

        $page->set('note', 'Called Lakshmi, agreed to 45 lakh.')->call('priceOkByCall')->assertHasNoErrors();
        $this->assertEquals(4500000, $sale->fresh()->price);
        $this->assertNull($sale->fresh()->pending_price);
        $this->assertTrue($sale->fresh()->isLive());
    }

    public function test_the_team_cannot_undo_an_owners_stop_with_a_price_call(): void
    {
        $sale = $this->callConfirmed(['pending_price' => 4500000, 'owner_withdrew_at' => now(), 'is_active' => false]);
        Livewire::actingAs($this->boss())->test(Manage::class)->call('view', $sale->id)->set('note', 'Called Lakshmi, agreed to 45 lakh.')->call('priceOkByCall')->assertHasErrors('check');
        $this->assertNotNull($sale->fresh()->owner_withdrew_at);
    }

    // ── the link, opened again for a new price ──

    public function test_saying_no_to_a_new_price_on_the_link_keeps_the_post_up(): void
    {
        $owner = $this->person('Lakshmi', '9000011111');
        $sale = $this->callConfirmed(['pending_price' => 4500000]);
        $page = Livewire::actingAs($owner)->test(PropertyConfirm::class, ['token' => $sale->owner_confirm_token])
            ->assertSee('Keep the old price')->assertDontSee('No, I did not allow this');
        $page->call('keepPrice')->assertHasNoErrors();
        $this->assertTrue($sale->fresh()->isLive());
        $this->assertEquals(4000000, $sale->fresh()->price);
        $this->assertNull($sale->fresh()->pending_price);

        $sale->update(['pending_price' => 4600000]);
        Livewire::actingAs($owner)->test(PropertyConfirm::class, ['token' => $sale->owner_confirm_token])->call('okPrice')->assertHasNoErrors()->assertSee('46,00,000');
        $this->assertEquals(4600000, $sale->fresh()->price);
    }

    // ── the limit of 3 "owner" posts ──

    private function readyDraft(User $user): PropertySale
    {
        $sale = $this->sale($user, ['status' => 'draft', 'checked_at' => null, 'check_expires_at' => null, 'expires_at' => null]);
        $sale->documents()->create(['kind' => 'passbook', 'path' => 'property-sales/x.jpg', 'mime' => 'image/jpeg', 'size' => 10]);

        return $sale;
    }

    public function test_paying_for_many_owner_drafts_cannot_pass_the_limit(): void
    {
        $owner = $this->person();
        $drafts = collect(range(1, 4))->map(fn () => $this->readyDraft($owner));
        foreach ($drafts as $i => $sale) {
            $fee = ListingFee::create(['listing_type' => CheckFeeService::TYPE, 'listing_id' => $sale->id, 'user_id' => $owner->id, 'franchise_id' => $sale->franchise_id,
                'kind' => CheckFeeService::KIND, 'amount' => 199, 'franchise_share' => 0, 'days' => 365, 'method' => 'online', 'status' => 'pending', 'gateway' => 'razorpay', 'gateway_order_id' => 'order_'.$i]);
            app(ListingFeeService::class)->markPaid($fee);
        }
        $this->assertSame(['in_review', 'in_review', 'in_review', 'draft'], $drafts->map(fn ($s) => $s->fresh()->status)->all());
        $this->assertTrue(CheckFeeService::alreadyPaid($drafts[3]->fresh()), 'the money is kept on the draft: it is sent free once there is room');
    }

    public function test_a_post_that_ran_out_cannot_come_back_past_the_limit_by_an_edit(): void
    {
        $owner = $this->person();
        $old = $this->sale($owner, ['expires_at' => now()->subDay()]);
        foreach (range(1, 3) as $i) {
            $this->sale($owner);
        }
        try {
            $this->service->save($owner, $old, $this->fieldsOf($old, ['landmark' => 'Near the school']));
            $this->fail('Should be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('3 posts up at a time', $e->getMessage());
        }
        $this->assertSame('approved', $old->fresh()->status);
    }

    public function test_a_post_waiting_for_a_check_always_counts(): void
    {
        $owner = $this->person();
        $this->sale($owner, ['status' => 'in_review', 'expires_at' => now()->subDay()]);
        $this->assertSame(1, PropertySaleService::liveCount($owner, 'owner'));
    }

    // ── suspended and deleted accounts ──

    public function test_a_suspended_persons_post_is_hidden_at_once(): void
    {
        $sale = $this->sale();
        $url = route('customer.propsale.show', [$this->city->slug, $sale->slug]);
        $this->get($url)->assertOk();
        $sale->user->update(['status' => 'suspended']);
        $this->assertFalse(PropertySaleService::visible($sale->fresh()));
        $this->get($url)->assertNotFound();
    }

    public function test_erasing_an_account_deletes_the_papers_and_private_details(): void
    {
        $person = $this->person('Suresh');
        $sale = $this->sale($person, ['posted_by' => 'agent', 'lat' => 14.4, 'lng' => 79.9]);
        Storage::disk('local')->put('property-sales/1/a.jpg', 'x');
        $sale->documents()->create(['kind' => 'passbook', 'path' => 'property-sales/1/a.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
        $deletion = app(AccountDeletionService::class);
        $deletion->close($person, $person, 'test');
        $this->assertSame(0, $deletion->eraseDue());
        $this->assertNotNull($sale->fresh()->survey_number, 'nothing is erased in the first 30 days');

        $this->travel(31)->days();
        $this->assertSame(1, $deletion->eraseDue());
        Storage::disk('local')->assertMissing('property-sales/1/a.jpg');
        $sale = $sale->fresh();
        $this->assertSame(0, $sale->documents()->count());
        foreach (['survey_number', 'owner_name', 'owner_phone', 'lat', 'lng', 'check_note', 'owner_confirm_token'] as $field) {
            $this->assertNull($sale->getAttribute($field), $field);
        }
        $this->assertFalse($sale->is_active);
    }

    public function test_erasing_the_owners_account_takes_their_name_and_number_off_an_agents_post(): void
    {
        $owner = $this->person('Lakshmi', '9000011111');
        $sale = $this->sale(null, ['posted_by' => 'agent', 'owner_user_id' => $owner->id]);
        app(AccountDeletionService::class)->close($owner, $owner, 'test');
        $this->travel(31)->days();
        app(AccountDeletionService::class)->eraseDue();
        $sale = $sale->fresh();
        $this->assertNull($sale->owner_phone);
        $this->assertNull($sale->owner_name);
        $this->assertFalse($sale->isLive(), 'no owner stands behind the price any more');
        $this->assertSame('SN-774/2B', $sale->survey_number, 'the agent keeps their own post');
    }

    // ── reports on closed posts ──

    private function reported(PropertySale $sale): PropertySale
    {
        PropertySaleReport::create(['property_sale_id' => $sale->id, 'user_id' => $this->person()->id, 'reason' => 'not_owner', 'status' => 'open']);
        $sale->update(['open_reports' => 1]);

        return $sale;
    }

    public function test_refusing_a_reported_post_closes_its_reports(): void
    {
        $sale = $this->reported($this->sale());
        $this->service->refuse($this->boss(), $sale, 'The papers are in another name.');
        $this->assertSame(0, $sale->fresh()->open_reports);
        $this->assertSame('upheld', $sale->reports()->value('status'));

        $agents = $this->reported($this->sale(null, ['posted_by' => 'agent']));
        $this->service->ownerDeny($this->person('Lakshmi', '9000011111'), $agents);
        $this->assertSame(0, $agents->fresh()->open_reports);
    }

    public function test_reports_on_a_sold_post_can_be_closed(): void
    {
        $sale = $this->reported($this->sale(null, ['sold_at' => now()]));
        Livewire::actingAs($this->boss())->test(Manage::class)->call('view', $sale->id)->assertSee('close reports')->assertDontSee('take it down')->call('dismissReports')->assertHasNoErrors();
        $this->assertSame(0, $sale->fresh()->open_reports);
    }
}
