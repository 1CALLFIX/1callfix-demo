<?php

namespace Tests\Feature\Partners;

use App\Livewire\Partner\Join;
use App\Livewire\Stores\Manage as StoresManage;
use App\Models\Provider;
use App\Models\Store;
use App\Models\User;
use App\Notifications\KycNotification;
use App\Services\Kyc\KycDocumentService;
use App\Support\Partners\GoLiveLink;
use App\Support\Partners\MyDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * "My documents" (owner 2026-12-02: a seller could not find where to upload; "Documents: Pending" had no button, More
 * had no Documents entry, and admin's "Approve documents first" led nowhere). Each partner app shows its documents as
 * ✅ Approved / ⏳ Checking / ❌ Re-upload / ➕ Missing with one big button to Go live; admin links straight to the
 * owner's documents and sends the Go live link by WhatsApp in one tap; a shop made in Admin → Stores tells its owner.
 */
class MyDocumentsTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->activateMarketplaceModuleFor($franchise);
        $owner = $this->makeStoreOwner($franchise, $zone);
        $owner->update(['kyc_status' => 'pending']);
        $store = $this->makeStore($franchise, $zone, $owner, ['approval_status' => 'pending', 'is_active' => false]);
        $this->w = ['franchise' => $franchise, 'zone' => $zone, 'owner' => $owner->fresh(), 'store' => $store];
    }

    private function seller(): User
    {
        return $this->w['owner']->user;
    }

    private function upload(string $type): void
    {
        app(KycDocumentService::class)->upload($this->w['owner'], $type, UploadedFile::fake()->image($type.'.jpg'), $this->seller(), 'self');
    }

    /** @return list<string> the owner's required document types */
    private function required(): array
    {
        return app(KycDocumentService::class)->requirementsForSubject($this->w['owner'])->where('is_required', true)->pluck('document_type')->values()->all();
    }

    public function test_each_document_shows_approved_checking_reupload_or_missing(): void
    {
        $types = $this->required();
        $this->assertGreaterThanOrEqual(2, count($types), 'a shop owner has at least two required documents');

        $this->assertSame(count($types), MyDocuments::summary($this->seller())['missing']);
        Livewire::actingAs($this->seller())->test(Join::class)
            ->assertSeeHtml('data-testid="doc-state-missing"')->assertSee('➕ Missing');

        $this->upload($types[0]);
        $this->upload($types[1]);
        $this->w['owner']->currentDocuments()->where('type', $types[0])->update(['status' => 'approved']);
        $this->w['owner']->currentDocuments()->where('type', $types[1])->update(['status' => 'rejected', 'rejection_reason' => 'Blurred photo']);

        $sum = MyDocuments::summary($this->seller());
        $this->assertSame(1, $sum['approved']);
        $this->assertSame(1, $sum['reupload']);
        $this->assertSame(count($types) - 2, $sum['missing']);
        $this->assertSame(count($types) - 1, $sum['todo']);
        $this->assertFalse($sum['allApproved']);

        Livewire::actingAs($this->seller())->test(Join::class)
            ->assertSeeHtml('data-testid="doc-state-approved"')->assertSee('✅ Approved')
            ->assertSeeHtml('data-testid="doc-state-reupload"')->assertSee('❌ Re-upload')->assertSee('Blurred photo');
    }

    public function test_the_waiting_for_approval_card_has_a_big_upload_button(): void
    {
        $this->actingAs($this->seller())->get(route('seller.dashboard'))->assertOk()
            ->assertSee('Your shop is waiting for approval.')
            ->assertSeeHtml('data-testid="upload-documents"')->assertSee('📄 Upload documents')
            ->assertSee(route('partner.join'), false);
    }

    public function test_more_shows_my_documents_in_the_seller_provider_and_rider_apps(): void
    {
        $this->actingAs($this->seller())->get(route('seller.more'))->assertOk()
            ->assertSeeHtml('data-testid="my-documents"')->assertSee('📄 My documents')->assertSee('➕ '.count($this->required()).' Missing');

        // Everything uploaded: nothing to do, the button now just shows them.
        foreach ($this->required() as $type) {
            $this->upload($type);
        }
        $this->actingAs($this->seller())->get(route('seller.more'))->assertOk()
            ->assertSee('⏳ '.count($this->required()).' Checking')->assertSee('📄 See my documents')->assertDontSee('📄 Upload documents');

        // Approved: one quiet green line, still one tap away.
        $this->w['owner']->currentDocuments()->update(['status' => 'approved']);
        $this->w['owner']->update(['kyc_status' => 'approved']);
        $this->actingAs($this->seller())->get(route('seller.more'))->assertOk()
            ->assertSeeHtml('data-state="approved"')->assertSee('all approved');

        // The provider and rider More screens use the same menu, so they show it too.
        foreach (['provider', 'rider'] as $app) {
            $this->assertStringContainsString('<x-partner.more-menu', file_get_contents(resource_path("views/partner/more/{$app}.blade.php")));
        }
    }

    public function test_hotel_events_and_rentals_homes_show_my_documents(): void
    {
        // These apps have no More screen: the card sits on their home, under the certificate.
        foreach (['hotel', 'organiser', 'venue'] as $app) {
            $this->assertStringContainsString('<x-partner.my-documents />', file_get_contents(resource_path("views/livewire/{$app}/dashboard.blade.php")), $app);
        }
    }

    public function test_nothing_shows_for_someone_with_no_documents_to_give(): void
    {
        $this->assertNull(MyDocuments::summary($this->makeCustomer()));
        $this->assertNull(MyDocuments::summary(null));
    }

    public function test_admin_stores_link_to_the_owners_documents_and_send_the_upload_link_on_whatsapp(): void
    {
        $admin = $this->makeSuperAdmin();
        $digits = '91'.substr(preg_replace('/\D/', '', $this->seller()->phone), -10);

        Livewire::actingAs($admin)->test(StoresManage::class)
            ->assertSeeHtml('data-testid="open-owner-documents"')
            ->assertSee(route('admin.providers.show', $this->w['owner']->id).'#documents', false)
            ->assertSeeHtml('data-testid="send-upload-link"')
            ->assertSee('https://wa.me/'.$digits.'?text=', false)
            ->assertSee(rawurlencode(GoLiveLink::url()), false)
            // "Approve" before the documents: the red message now carries the same two buttons.
            ->call('approveStore', $this->w['store']->id)
            ->assertSet('docsStoreId', $this->w['store']->id)
            ->assertSee('documents first, then the shop');
        $this->assertSame('pending', $this->w['store']->fresh()->approval_status);

        // The owner's Providers page opens on the documents and has the same WhatsApp button.
        $this->actingAs($admin)->get(route('admin.providers.show', $this->w['owner']->id))->assertOk()
            ->assertSeeHtml('id="documents"')->assertSeeHtml('data-testid="send-upload-link"');

        // Approved owner: no "send upload link" (nothing left to upload).
        $this->w['owner']->update(['kyc_status' => 'approved']);
        Livewire::actingAs($admin)->test(StoresManage::class)->assertDontSeeHtml('data-testid="send-upload-link"');
    }

    public function test_a_shop_made_in_admin_sends_its_owner_the_go_live_link(): void
    {
        Notification::fake();
        $admin = $this->makeSuperAdmin();

        $c = Livewire::actingAs($admin)->test(StoresManage::class)
            ->set('providerId', $this->w['owner']->id)->set('zoneId', $this->w['zone']->id)->set('module', 'commerce')
            ->set('name', 'Sri Balaji Stores')->set('addressLine', 'Trunk Road')->set('lat', 14.44)->set('lng', 79.98)
            ->call('createStore')->assertHasNoErrors();
        $store = Store::where('name', 'Sri Balaji Stores')->sole();
        $c->assertSet('newStoreId', $store->id)->assertSee('We sent')->assertSeeHtml('data-testid="send-upload-link"');

        Notification::assertSentTo($this->seller(), KycNotification::class, function (KycNotification $n) {
            $sms = $n->toSms($this->seller());

            return $n->eventKey() === 'kyc.store_added' && str_contains($sms, 'Sri Balaji Stores') && str_contains($sms, GoLiveLink::url());
        });

        // An owner already approved has nothing to upload: no message.
        Notification::fake();
        $approved = $this->makeStoreOwner($this->w['franchise'], $this->w['zone']);
        Livewire::actingAs($admin)->test(StoresManage::class)
            ->set('providerId', $approved->id)->set('zoneId', $this->w['zone']->id)->set('module', 'commerce')
            ->set('name', 'Approved Owner Shop')->set('addressLine', 'Main Road')->set('lat', 14.44)->set('lng', 79.98)
            ->call('createStore')->assertHasNoErrors();
        Notification::assertNothingSentTo($approved->user);
    }

    public function test_the_welcome_text_message_carries_the_go_live_link(): void
    {
        $n = new KycNotification('joined', ['mail']);
        $this->assertStringContainsString(GoLiveLink::url(), $n->toSms($this->seller()));
        $this->assertStringNotContainsString(GoLiveLink::url(), (new KycNotification('kyc_approved', ['mail']))->toSms($this->seller()));
    }
}
