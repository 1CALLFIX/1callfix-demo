<?php

namespace Tests\Feature\PropertySales;

use App\Livewire\Customer\Account\PropertySaleEditor;
use App\Livewire\Customer\PropertySales\Home;
use App\Livewire\PropertySales\Manage;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\User;
use App\Services\PropertySales\CheckFeeService;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-30: posting property is free for now; the ✓ Verified badge comes only from a real papers check. Also
 * ankanams, furnishing and extras on the form, and sorting on the public list.
 */
class FreePostingTest extends TestCase
{
    use PropertySaleFixtures;
    use RbacTestHelpers;
    use RefreshDatabase;

    private const NEW = ['status' => 'draft', 'is_active' => false, 'submitted_at' => null, 'checked_at' => null, 'check_expires_at' => null, 'expires_at' => null, 'check_name_ok' => false, 'check_record_ok' => false];

    private PropertySaleService $service;

    private User $team;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->openPropertySale();
        Setting::set('propsale.free_posting', '1');
        $this->service = app(PropertySaleService::class);
        $this->team = $this->makeUserWithPermission('property_sales.check', 'franchise', $this->franchise->id);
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

    private function url(PropertySale $sale): string
    {
        return '/'.$this->city->slug.'/property-for-sale/'.$sale->slug;
    }

    /** A free post that is up. */
    private function freePost(array $extra = []): PropertySale
    {
        $sale = $this->sale(null, $extra + self::NEW + ['survey_number' => null]);
        $this->service->postFree($sale->user, $sale);

        return $this->service->showWithoutBadge($this->team, $sale);
    }

    private function askForBadge(PropertySale $sale): PropertySale
    {
        Setting::set('propsale.owner_check_fee', '0');
        $this->service->save($sale->user, $sale, $this->fieldsOf($sale, ['survey_number' => 'SN-1']));
        $sale->documents()->create(['kind' => 'passbook', 'path' => 'property-sales/1/a.jpg']);

        return app(CheckFeeService::class)->submit($sale->user, $sale->fresh());
    }

    public function test_a_free_post_needs_no_papers_and_never_says_it_is_checked(): void
    {
        $sale = $this->sale(null, self::NEW + ['survey_number' => null]);
        $this->service->postFree($sale->user, $sale);
        $this->assertSame('in_review', $sale->refresh()->status);
        $this->get($this->url($sale))->assertNotFound();

        $this->service->showWithoutBadge($this->team, $sale);
        $this->assertTrue($sale->refresh()->isLive());
        $this->assertSame('Up, not verified', $sale->statusLabel());
        $this->get($this->url($sale))->assertOk()->assertSee('Papers not checked yet')->assertSee('We have not checked the papers of this property.')
            ->assertSee('Posted by the owner')->assertDontSee('Owner ✓')->assertDontSee('✓ Verified')->assertDontSee("We checked the owner's name");
        $this->get('/'.$this->city->slug.'/property-for-sale')->assertOk()->assertSee($sale->title)->assertSee('Look for the ✓ Verified badge')
            ->assertDontSee('data-testid="verified-badge"', false)->assertDontSee('before you see a property');
    }

    public function test_with_free_posting_off_every_post_still_needs_the_papers(): void
    {
        Setting::set('propsale.free_posting', '0');
        $sale = $this->sale(null, self::NEW);
        $this->refuses('papers must be checked', fn () => $this->service->postFree($sale->user, $sale));
        $sale->update(['status' => 'in_review']);
        $this->refuses('Free posting is off', fn () => $this->service->showWithoutBadge($this->team, $sale));
        Livewire::actingAs($sale->user)->test(PropertySaleEditor::class)->call('pickRole', 'owner')->assertDontSee('Post it free');
    }

    public function test_the_badge_comes_only_from_checked_papers_and_the_post_stays_up_meanwhile(): void
    {
        $sale = $this->freePost();
        $this->refuses('not waiting', fn () => $this->service->verify($this->team, $sale, ['name_ok' => true, 'record_ok' => true], ''));

        $sale = $this->askForBadge($sale);
        $this->assertTrue($sale->isLive() && $sale->waitsForBadge());
        $this->get($this->url($sale))->assertOk()->assertSee('Papers not checked yet');
        Livewire::actingAs($this->team)->test(Manage::class)->set('statusFilter', 'badge')->assertSee($sale->title)->assertSee('Want the badge (1)');

        $sale = $this->service->verify($this->team, $sale, ['name_ok' => true, 'record_ok' => true], '');
        $this->assertTrue($sale->checkValid());
        $this->assertNull($sale->check_requested_at);
        $this->get($this->url($sale).'?x=1')->assertOk()->assertSee('✓ Verified')->assertSee('Owner ✓')->assertDontSee('Papers not checked yet');
        $this->refuses('has the Verified badge', function () use ($sale) {
            $sale->update(['status' => 'in_review']);
            $this->service->showWithoutBadge($this->team, $sale);
        });
    }

    public function test_no_papers_no_badge(): void
    {
        $sale = $this->sale(null, ['status' => 'in_review'] + self::NEW);
        $this->refuses('no ownership paper', fn () => $this->service->verify($this->team, $sale, ['name_ok' => true, 'record_ok' => true], ''));
    }

    public function test_the_badge_fee_is_asked_when_it_is_set(): void
    {
        $sale = $this->askForBadge($this->freePost());
        $sale->update(['check_requested_at' => null]);
        Setting::set('propsale.owner_check_fee', '500');
        $this->refuses('pay for the papers check', fn () => app(CheckFeeService::class)->submit($sale->user, $sale));
        $this->assertTrue($sale->fresh()->isLive(), 'the free post is not touched');
    }

    public function test_unclear_papers_keep_the_post_up_and_asking_again_is_possible(): void
    {
        $sale = $this->askForBadge($this->freePost());
        Livewire::actingAs($this->team)->test(Manage::class)->call('view', $sale->id)->call('askForPapers')->assertHasErrors('reason')
            ->set('reason', 'The passbook photo is dark')->call('askForPapers')->assertHasNoErrors();
        $sale->refresh();
        $this->assertTrue($sale->isLive() && ! $sale->waitsForBadge());
        Livewire::actingAs($sale->user)->test(PropertySaleEditor::class, ['sale' => $sale->id])->assertSee('The passbook photo is dark')->call('send')->assertHasNoErrors();
        $this->assertTrue($sale->fresh()->waitsForBadge());
    }

    public function test_when_the_check_runs_out_the_badge_goes_and_the_free_post_stays(): void
    {
        $sale = $this->askForBadge($this->freePost());
        $sale = $this->service->verify($this->team, $sale, ['name_ok' => true, 'record_ok' => true], '');
        $sale->update(['check_expires_at' => now()->subDay()]);
        $this->assertSame(0, $this->service->tidy());
        $this->get($this->url($sale))->assertOk()->assertSee('Papers not checked yet')->assertDontSee('Papers checked ✓');
    }

    public function test_an_agents_free_post_still_needs_the_owners_yes(): void
    {
        $sale = $this->sale(null, ['posted_by' => 'agent', 'owner_confirmed_at' => null, 'owner_confirmed_via' => null] + self::NEW);
        $this->service->postFree($sale->user, $sale);
        $this->refuses('has not said yes', fn () => $this->service->showWithoutBadge($this->team, $sale));
        $this->assertFalse($sale->fresh()->isLive());
        $this->service->showWithoutBadge($this->team, $sale, true, 'Lakshmi said yes at 40 lakh');
        $this->assertTrue($sale->fresh()->isLive());
        $this->refuses('your own listing', fn () => $this->service->showWithoutBadge($sale->user, $this->sale($sale->user, ['status' => 'in_review'] + self::NEW)));
    }

    public function test_the_form_has_ankanams_furnishing_and_extras(): void
    {
        $user = $this->person();
        $form = Livewire::actingAs($user)->test(PropertySaleEditor::class)->call('pickRole', 'owner')->assertSee('Ankanams')
            ->call('postFree')->assertHasErrors()->assertDispatched('sale-missing')
            ->set('kind', 'plot')->assertDontSee('Semi-furnished')->assertSee('Fencing')
            ->set('kind', 'house')->assertSee('Semi-furnished')->assertSee('Almirahs')->assertSee('Furniture included')->assertDontSee('Fencing')
            ->set('areaValue', '6')->set('areaUnit', 'ankanams')->set('bedrooms', 2)->set('furnishing', 'semi')->set('features', ['almirahs', 'lift', 'fencing', 'nonsense'])
            ->set('price', '4500000')->call('save')->assertHasNoErrors();
        $sale = PropertySale::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(['ankanams', 'semi', ['almirahs', 'lift']], [$sale->area_unit, $sale->furnishing, $sale->features]);
        $this->assertSame('6 ankanams', $sale->areaText());
        $form->call('postFree')->assertHasErrors('sale'); // photos are still needed
        $sale->update(['cover_image' => 'x/c.jpg', 'photos' => ['x/a.jpg', 'x/b.jpg']]);
        Livewire::actingAs($user)->test(PropertySaleEditor::class, ['sale' => $sale->id])->assertSet('features', ['almirahs', 'lift'])->call('postFree')->assertHasNoErrors()->assertRedirect(route('customer.property-sales'));
        $this->service->showWithoutBadge($this->team, $sale->fresh());
        auth()->logout();
        $this->get($this->url($sale))->assertSee('6 ankanams')->assertSee('Semi-furnished')->assertSee('Almirahs / wardrobes');
    }

    public function test_sorting_and_verified_first(): void
    {
        $this->freePost(['title' => 'Free cheap', 'price' => 1000000]);
        $this->sale(null, ['title' => 'Checked mid', 'price' => 2000000]);
        $this->freePost(['title' => 'Free dear', 'price' => 3000000]);
        $list = fn (array $set = []) => tap(Livewire::test(Home::class, ['city' => $this->city->slug]), fn ($t) => collect($set)->each(fn ($v, $k) => $t->set($k, $v)))->viewData('sales')->pluck('title')->all();

        $this->assertSame('Checked mid', $list()[0]);
        $this->assertSame(['Free cheap', 'Checked mid', 'Free dear'], $list(['sort' => 'cheap']));
        $this->assertSame(['Free dear', 'Checked mid', 'Free cheap'], $list(['sort' => 'high']));
        $this->assertSame(['Free dear', 'Checked mid', 'Free cheap'], $list(['sort' => 'new']));
        $this->assertSame(['Checked mid'], $list(['verified' => '1']));
        $this->assertCount(3, $list(['sort' => "x' or 1"]));
    }
}
