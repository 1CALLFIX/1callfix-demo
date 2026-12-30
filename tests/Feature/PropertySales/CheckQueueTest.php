<?php

namespace Tests\Feature\PropertySales;

use App\Livewire\PropertySales\Manage;
use App\Livewire\PropertySales\Settings as SettingsPage;
use App\Models\Franchise;
use App\Models\ListingFee;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Notifications\PropertySaleOwnerNotice;
use App\Services\PropertySales\PropertySaleService;
use App\Support\MarketplaceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale (owner 2026-12-12): the franchise team or HQ checks the papers; one check is enough. */
class CheckQueueTest extends TestCase
{
    use PropertySaleFixtures;
    use RbacTestHelpers;
    use RefreshDatabase;

    private const GOOD = ['name_ok' => true, 'record_ok' => true];

    private PropertySaleService $service;

    private User $team;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->openPropertySale();
        $this->service = app(PropertySaleService::class);
        $this->team = $this->makeUserWithPermission('property_sales.check', 'franchise', $this->franchise->id);
    }

    private function waiting(?User $poster = null, array $extra = []): PropertySale
    {
        $sale = $this->sale($poster, $extra + ['status' => 'in_review', 'is_active' => false, 'checked_at' => null, 'check_expires_at' => null, 'expires_at' => null, 'check_name_ok' => false, 'check_record_ok' => false]);
        $sale->documents()->create(['kind' => 'passbook', 'path' => "property-sales/{$sale->id}/passbook.jpg"]);

        return $sale;
    }

    private function elsewhere(array $extra = []): PropertySale
    {
        $other = $this->liveCity('Kavali');
        $franchise = Franchise::where('city_id', $other->id)->firstOrFail();

        return $this->waiting(null, $extra + ['title' => 'Kavali land', 'franchise_id' => $franchise->id, 'zone_id' => Zone::where('franchise_id', $franchise->id)->value('id')]);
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

    public function test_franchise_team_sees_only_its_zone(): void
    {
        $mine = $this->waiting();
        $theirs = $this->elsewhere();

        Livewire::actingAs($this->team)->test(Manage::class)->assertSee($mine->title)->assertDontSee('Kavali land')
            ->call('view', $theirs->id)->assertStatus(404);
        Livewire::actingAs($this->person())->test(Manage::class)->assertStatus(403);
    }

    public function test_hq_role_sees_all(): void
    {
        $this->waiting();
        $this->elsewhere();
        Livewire::actingAs($this->makeUserWithPermission('property_sales.check', 'global'))->test(Manage::class)->assertSee('Kavali land')->assertSee('Waiting for you (2)');
    }

    public function test_verify_needs_name_and_record_ticks(): void
    {
        $sale = $this->waiting();
        foreach ([[], ['name_ok' => true], ['record_ok' => true]] as $ticks) {
            $this->refuses('tick both', fn () => $this->service->verify($this->team, $sale, $ticks, ''));
        }
        $this->assertSame('in_review', $sale->fresh()->status);
        $this->refuses('not waiting', fn () => $this->service->verify($this->team, $this->sale(), self::GOOD, ''));
    }

    public function test_agent_listing_needs_owner_confirmation_or_call(): void
    {
        $no = ['posted_by' => 'agent', 'owner_confirmed_at' => null, 'owner_confirmed_via' => null];
        $sale = $this->waiting(null, $no);
        $this->refuses("owner has not said yes", fn () => $this->service->verify($this->team, $sale, self::GOOD, ''));
        $this->refuses('what the owner said', fn () => $this->service->verify($this->team, $sale, self::GOOD + ['owner_called' => true], 'ok'));
        $this->assertSame('in_review', $sale->fresh()->status);

        $sale = $this->service->verify($this->team, $sale, self::GOOD + ['owner_called' => true], 'Called Lakshmi, agrees to 40 lakh.');
        $this->assertTrue($sale->isLive());
        $this->assertSame('call', $sale->owner_confirmed_via);

        $this->assertTrue($this->service->verify($this->team, $this->waiting(null, ['posted_by' => 'agent']), self::GOOD, '')->isLive(), 'the owner already said yes by the link');
    }

    /** Review Focus: the checker can never be the poster or the owner. */
    public function test_checker_cannot_check_own_listing(): void
    {
        $this->team->update(['phone' => '+919000011111']);
        $posts = [
            $this->waiting($this->team),
            $this->waiting(null, ['posted_by' => 'agent', 'owner_user_id' => $this->team->id, 'owner_phone' => '9000022222']),
            $this->waiting(null, ['posted_by' => 'agent']), // the owner's number is the checker's own
            $this->waiting($this->person('Same phone', '9000011111')),
        ];
        foreach ($posts as $sale) {
            $this->refuses('cannot check your own', fn () => $this->service->verify($this->team, $sale, self::GOOD + ['owner_called' => true], 'Called the owner, all is fine.'));
            $this->refuses('cannot check your own', fn () => $this->service->refuse($this->team, $sale, 'Not matching'));
            $this->refuses('cannot check your own', fn () => $this->service->dismissReports($this->team, $sale));
            $this->assertSame('in_review', $sale->fresh()->status);
        }
    }

    public function test_verify_sets_check_and_listing_periods(): void
    {
        $owner = $this->person();
        $sale = $this->service->verify($this->team, $this->waiting($owner), self::GOOD + ['ec_ok' => true], 'Matches 1-B.');

        $this->assertTrue($sale->isLive());
        $this->assertEqualsWithDelta(365, now()->diffInDays($sale->check_expires_at), 0.1);
        $this->assertEqualsWithDelta(90, now()->diffInDays($sale->expires_at), 0.1);
        $this->assertSame([true, true, true], [$sale->check_name_ok, $sale->check_record_ok, $sale->check_ec_ok]);
        $this->assertSame($this->team->id, $sale->checked_by);
        $this->assertSame('Matches 1-B.', $sale->check_note);
        Notification::assertSentTo($owner, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.verified');
    }

    public function test_looking_at_a_changed_post_again_does_not_add_a_free_year(): void
    {
        $until = now()->addDays(100)->startOfSecond();
        $sale = $this->service->verify($this->team, $this->waiting(null, ['checked_at' => now()->subDays(265), 'check_expires_at' => $until]), self::GOOD, '');
        $this->assertTrue($sale->check_expires_at->equalTo($until));
    }

    public function test_send_back_lets_the_person_fix_it(): void
    {
        $owner = $this->person();
        $sale = $this->waiting($owner);
        $this->refuses('what to change', fn () => $this->service->sendBack($this->team, $sale, 'no'));

        $sale = $this->service->sendBack($this->team, $sale, 'The passbook photo is blurred.');
        $this->assertSame('rejected', $sale->status);
        $this->assertTrue($sale->isEditable());
        Notification::assertSentTo($owner, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.needs_changes' && str_contains($n->toSms($owner), 'blurred'));
    }

    public function test_refuse_is_final(): void
    {
        $owner = $this->person();
        $sale = $this->service->refuse($this->team, $this->waiting($owner), 'The name on the passbook is different.');

        $this->assertSame('refused', $sale->status);
        $this->refuses('refused', fn () => $this->service->save($owner, $sale, $this->fieldsOf($sale, ['price' => 5000000])));
        $this->refuses('not waiting', fn () => $this->service->verify($this->team, $sale, self::GOOD, ''));
        $this->refuses('closed', fn () => $this->service->sendBack($this->team, $sale, 'Please change it.'));
        $this->assertSame(0, ListingFee::where('kind', '!=', 'check')->count(), 'nothing is paid back by itself');
    }

    /** Review Focus 1. */
    public function test_broker_warning_shows_other_posts(): void
    {
        $poster = $this->person();
        $sale = $this->waiting($poster);
        Livewire::actingAs($this->team)->test(Manage::class)->call('view', $sale->id)->assertDontSee('other property post');

        $this->sale($poster);
        $this->sale($poster, ['status' => 'refused']);
        $this->sale($poster, ['status' => 'draft']);
        $this->assertSame(2, PropertySaleService::otherPostsBy($sale));
        Livewire::actingAs($this->team)->test(Manage::class)->call('view', $sale->id)->assertSee('This person has 2 other property posts');
    }

    /** Review Focus 5. */
    public function test_documents_need_permission(): void
    {
        $sale = $this->waiting();
        Storage::disk('local')->put('property-sales/1/p.jpg', 'secret');
        $url = route('admin.property-sales.document', $sale->documents()->create(['kind' => 'passbook', 'path' => 'property-sales/1/p.jpg'])->id);

        $this->get($url)->assertRedirect();
        $this->assertContains($this->actingAs($sale->user)->get($url)->status(), [302, 403, 404]);
        $outside = $this->makeUserWithPermission('property_sales.check', 'franchise', $this->elsewhere()->franchise_id);
        $this->actingAs($outside)->get($url)->assertNotFound();
        $this->actingAs($this->makeUserWithPermission('rental_items.manage', 'franchise', $this->franchise->id))->get($url)->assertNotFound();

        $ok = $this->actingAs($this->team)->get($url)->assertOk();
        $this->assertSame('secret', $ok->streamedContent());
        $this->assertStringContainsString('no-store', (string) $ok->headers->get('Cache-Control'));
        Livewire::actingAs($this->team)->test(Manage::class)->call('view', $sale->id)->assertSee($url)->assertSee('Pattadar passbook')->assertSee('SN-774/2B');
    }

    public function test_the_queue_buttons_work(): void
    {
        $sale = $this->waiting();
        Livewire::actingAs($this->team)->test(Manage::class)->call('view', $sale->id)
            ->call('verify')->assertHasErrors('check')
            ->set('ticks.name_ok', true)->set('ticks.record_ok', true)->call('verify')->assertHasNoErrors();
        $this->assertTrue($sale->fresh()->isLive());

        $back = $this->waiting();
        Livewire::actingAs($this->team)->test(Manage::class)->call('view', $back->id)->call('sendBack')->assertHasErrors('reason')
            ->set('reason', 'Please add the sale deed.')->call('sendBack')->assertHasNoErrors();
        $this->assertSame('rejected', $back->fresh()->status);

        $no = $this->waiting();
        Livewire::actingAs($this->team)->test(Manage::class)->call('view', $no->id)->set('reason', 'Papers do not match.')->call('refuse')->assertHasNoErrors();
        $this->assertSame('refused', $no->fresh()->status);
    }

    public function test_reports_hide_a_post_until_the_team_looks(): void
    {
        $sale = $this->sale();
        $this->refuses('your own', fn () => $this->service->report($sale->user, $sale, 'not_owner'));
        $this->refuses('pick a reason', fn () => $this->service->report($this->person(), $sale, 'nonsense'));
        $first = $this->person();
        $this->service->report($first, $sale, 'not_owner', 'My uncle owns this.');
        $this->refuses('already reported', fn () => $this->service->report($first, $sale, 'other'));
        $this->service->report($this->person(), $sale, 'already_sold');
        $this->assertTrue($sale->fresh()->isLive());
        $this->service->report($this->person(), $sale, 'agent_as_owner');
        $this->assertFalse($sale->fresh()->isLive());

        Livewire::actingAs($this->team)->test(Manage::class)->set('statusFilter', 'reported')->assertSee($sale->title)->call('view', $sale->id)->assertSee('My uncle owns this.')->call('dismissReports');
        $this->assertTrue($sale->fresh()->isLive());

        $this->service->report($this->person(), $sale->fresh(), 'not_owner');
        $sale = $this->service->upholdReports($this->team, $sale->fresh(), 'Please show the new passbook.');
        $this->assertSame(['rejected', 0, false], [$sale->status, $sale->open_reports, $sale->isLive()]);
    }

    public function test_the_queue_shows_the_fee_money_and_the_franchise_share(): void
    {
        $sale = $this->waiting();
        ListingFee::create(['listing_type' => 'property_sale', 'listing_id' => $sale->id, 'user_id' => $sale->user_id, 'franchise_id' => $this->franchise->id, 'kind' => 'check', 'amount' => 199, 'franchise_share' => 99.5, 'days' => 365, 'method' => 'wallet', 'status' => 'paid', 'paid_at' => now()]);
        Livewire::actingAs($this->team)->test(Manage::class)->assertSee('₹199')->assertSee('₹99.50');
    }

    public function test_settings_page_saves_fee(): void
    {
        Livewire::actingAs($this->team)->test(SettingsPage::class)->assertStatus(403);
        $admin = $this->person('Boss');
        $admin->forceFill(['role' => 'super_admin'])->save();
        Livewire::actingAs($admin)->test(SettingsPage::class)->assertSee('Owner pays for the check')
            ->set('inputs.'.MarketplaceSettings::field('propsale.owner_check_fee'), '149')->call('save');
        $this->assertSame('149', (string) Setting::get('propsale.owner_check_fee'));
    }

    public function test_the_menu_has_the_queue(): void
    {
        $this->actingAs($this->team)->get(route('admin.property-sales.index'))->assertOk()->assertSee('Property for sale');
    }
}
