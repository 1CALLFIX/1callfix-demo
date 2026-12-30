<?php

namespace Tests\Feature\Partners;

use App\Livewire\Accommodations\Manage as HotelsManage;
use App\Livewire\Events\Manage as EventsManage;
use App\Livewire\Providers\Show as ProviderShow;
use App\Livewire\Stores\Manage as StoresManage;
use App\Livewire\Workers\Show as WorkerShow;
use App\Models\Accommodation;
use App\Models\AccommodationType;
use App\Models\EventOrganiser;
use App\Models\FieldWorker;
use App\Models\Hall;
use App\Models\Setting;
use App\Notifications\KycNotification;
use App\Support\Partners\ApprovedMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-29: whenever a provider, shop, restaurant ... is approved, a "Congrats ..." WhatsApp message goes to the
 * registered mobile, saying what to add next. One tap (WhatsApp opens with it typed); a business also gets an alert by itself.
 */
class ApprovedMessageTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $owner->update(['kyc_status' => 'approved', 'skills' => null]);
        $store = $this->makeStore($franchise, $zone, $owner, ['name' => 'Flower Bokey', 'approval_status' => 'pending', 'is_active' => false]);
        $this->w = ['franchise' => $franchise, 'zone' => $zone, 'owner' => $owner->fresh(), 'store' => $store];
    }

    private function wa($user): string
    {
        return 'https://wa.me/91'.substr(preg_replace('/\D/', '', $user->phone), -10).'?text=';
    }

    public function test_approving_a_shop_offers_the_message_to_the_registered_mobile_and_alerts_the_owner(): void
    {
        $page = Livewire::actingAs($this->makeSuperAdmin())->test(StoresManage::class)
            ->assertDontSeeHtml('data-testid="approved-whatsapp"')
            ->call('approveStore', $this->w['store']->id)
            ->assertSeeHtml('data-testid="approved-banner"')
            ->assertSee($this->wa($this->w['owner']->user), false)
            ->assertSee('Your shop has been approved. Please add your products to start the sales.');
        $page->assertSee(rawurlencode('Congrats "Flower Bokey"!'), false);

        Notification::assertSentToTimes($this->w['owner']->user, KycNotification::class, 1);
        Notification::assertSentTo($this->w['owner']->user, KycNotification::class, fn ($n) => $n->eventKey() === 'kyc.business_approved'
            && $n->toPush(null)['title'] === 'Your shop "Flower Bokey" is approved' && str_contains($n->toPush(null)['body'], 'Flower Bokey') && str_contains($n->toSms(null), 'products'));

        // Missed it? The button stays on the row for two weeks.
        Livewire::actingAs($this->makeSuperAdmin())->test(StoresManage::class)
            ->assertDontSeeHtml('data-testid="approved-banner"')->assertSeeHtml('data-testid="approved-whatsapp"');
        $this->w['store']->fresh()->update(['approved_at' => now()->subDays(15)]);
        Livewire::actingAs($this->makeSuperAdmin())->test(StoresManage::class)->assertDontSeeHtml('data-testid="approved-whatsapp"');
    }

    public function test_a_refused_approval_offers_nothing(): void
    {
        $this->w['owner']->update(['kyc_status' => 'pending']);
        Livewire::actingAs($this->makeSuperAdmin())->test(StoresManage::class)
            ->call('approveStore', $this->w['store']->id)->assertDontSeeHtml('data-testid="approved-whatsapp"');
        Notification::assertNothingSent();
    }

    public function test_the_words_fit_each_kind_and_carry_the_link_and_the_signature(): void
    {
        $this->w['store']->update(['approval_status' => 'approved']);
        $this->assertStringEndsWith("Open here: ".route('partner.join')."\n\nThanks.\n1CallFix", ApprovedMessage::text($this->w['store']));
        $this->w['store']->module = \App\Support\Modules::FOOD;
        $this->assertStringContainsString('Your restaurant has been approved. Please add your menu', ApprovedMessage::text($this->w['store']));
        $this->assertStringContainsString('hotel', ApprovedMessage::text(new Accommodation(['name' => 'X'])));
        $this->assertStringContainsString('function hall', ApprovedMessage::text(new Hall(['name' => 'X'])));
    }

    public function test_the_provider_page_waits_for_the_shop_but_a_service_provider_is_told_at_once(): void
    {
        Setting::updateOrCreate(['key' => 'kyc.require_verification_video', 'scope_type' => 'global', 'scope_id' => null], ['value' => '0']);
        \App\Models\KycDocumentRequirement::query()->update(['is_required' => false]);
        $admin = $this->makeSuperAdmin();
        $this->w['owner']->update(['kyc_status' => 'pending']);

        Livewire::actingAs($admin)->test(ProviderShow::class, ['providerId' => $this->w['owner']->id])->call('approve')
            ->assertSet('flashType', 'success')->assertSee('Now approve their shop')->assertDontSeeHtml('data-testid="approved-whatsapp"');

        $pro = $this->makeProviderIn($this->w['franchise'], $this->w['zone']);
        $pro->update(['kyc_status' => 'pending']);
        Livewire::actingAs($admin)->test(ProviderShow::class, ['providerId' => $pro->id])
            ->assertDontSeeHtml('data-testid="approved-whatsapp"')->call('approve')
            ->assertSeeHtml('data-testid="approved-banner"')->assertSee($this->wa($pro->user), false)->assertSee('Please add your services');

        $rider = FieldWorker::create(['user_id' => $pro->user_id, 'franchise_id' => $pro->franchise_id, 'zone_id' => $pro->zone_id, 'kyc_status' => 'pending', 'is_active' => true]);
        Livewire::actingAs($admin)->test(WorkerShow::class, ['workerId' => $rider->id])->call('approve')
            ->assertSeeHtml('data-testid="approved-banner"')->assertSee('start getting deliveries');
    }

    public function test_hotels_and_organisers_have_the_button_too(): void
    {
        $base = ['provider_id' => $this->w['owner']->id, 'franchise_id' => $this->w['franchise']->id, 'zone_id' => $this->w['zone']->id];
        $organiser = EventOrganiser::create($base + ['name' => 'Nellore Nights', 'approval_status' => 'pending', 'is_active' => false]);
        Livewire::actingAs($this->makeSuperAdmin())->test(EventsManage::class)->call('setTab', 'organisers')->call('approveOrganiser', $organiser->id)
            ->assertSeeHtml('data-testid="approved-banner"')->assertSee('Please add your events');
        Notification::assertSentTo($this->w['owner']->user, KycNotification::class, fn ($n) => $n->eventKey() === 'kyc.business_approved');

        $type = AccommodationType::firstOrCreate(['slug' => 'hotel'], ['name' => 'Hotel', 'is_active' => true]);
        Accommodation::create($base + ['accommodation_type_id' => $type->id, 'name' => 'Sea View', 'address_line' => 'Trunk Road', 'lat' => 14.4, 'lng' => 79.9,
            'approval_status' => 'approved', 'approved_at' => now(), 'is_active' => true]);
        Livewire::actingAs($this->makeSuperAdmin())->test(HotelsManage::class)->assertSeeHtml('data-testid="approved-whatsapp"')->assertSee(rawurlencode('Sea View'), false);
    }

    public function test_no_usable_mobile_says_so_instead_of_a_dead_button(): void
    {
        $this->w['owner']->user->update(['phone' => 'ext-1']);
        Livewire::actingAs($this->makeSuperAdmin())->test(StoresManage::class)->call('approveStore', $this->w['store']->id)
            ->assertSee('no usable mobile number')->assertDontSeeHtml('data-testid="approved-whatsapp"');
    }
}
