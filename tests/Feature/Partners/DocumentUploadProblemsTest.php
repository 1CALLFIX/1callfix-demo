<?php

namespace Tests\Feature\Partners;

use App\Livewire\Partner\Join;
use App\Livewire\Providers\Show as ProviderShow;
use App\Livewire\Workers\Show as WorkerShow;
use App\Models\FieldWorker;
use App\Models\Provider;
use App\Notifications\KycNotification;
use App\Services\Kyc\KycDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-28: three partners joined and their documents would not upload (12 MB phone photos against a 10 MB
 * limit); one sent the same Aadhaar photo as ID, address and bank proof; and nobody could ask for a document again
 * after approval.
 */
class DocumentUploadProblemsTest extends TestCase
{
    use BookingFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->provider = $this->makeProviderIn($franchise, $zone);
        $this->provider->update(['kyc_status' => 'pending']);
    }

    /** A JPG that is different for every $n, padded to $kb. */
    private function photo(int $n, int $kb = 0): UploadedFile
    {
        $f = UploadedFile::fake()->image("p{$n}.jpg", 20 + $n, 20);
        if ($kb) {
            file_put_contents($f->getRealPath(), str_repeat("\0", $kb * 1024), FILE_APPEND);
        }

        return $f;
    }

    private function send(string $type, UploadedFile $file)
    {
        return app(KycDocumentService::class)->upload($this->provider, $type, $file, $this->provider->user, 'self');
    }

    private function sendAll(string $status = 'approved'): void
    {
        foreach (['id_proof', 'address_proof', 'bank_details'] as $i => $type) {
            $this->send($type, $this->photo($i + 1));
        }
        $this->provider->documents()->update(['status' => $status]);
    }

    private function admin()
    {
        $a = $this->makeUserWithPermission('providers.review_kyc', 'franchise', $this->provider->franchise_id);
        $this->grantPermission($a, 'providers.view');

        return $a;
    }

    public function test_a_12_mb_phone_photo_is_accepted_and_the_phone_shrinks_it_first(): void
    {
        Livewire::actingAs($this->provider->user)->test(Join::class)
            ->assertSeeHtml('data-shrink')->assertSee('Take photo')->assertSee('Choose file')
            ->set('files.provider.id_proof', $this->photo(1, 12_400))
            ->assertHasNoErrors()->assertSee('⏳ Checking');
        $this->assertSame(1, $this->provider->currentDocuments()->count());

        $this->assertContains('max:30720', FileUploadConfiguration::rules());
        $this->assertSame(20, FileUploadConfiguration::maxUploadTime());
        $this->assertStringContainsString("import './photo-shrink'", file_get_contents(resource_path('js/app.js')));
    }

    public function test_a_failed_upload_says_so_in_plain_words(): void
    {
        Livewire::actingAs($this->provider->user)->test(Join::class)
            ->call('_uploadErrored', 'files.provider.id_proof', null, false)
            ->assertHasErrors('files.provider.id_proof')
            ->assertSee('Check your internet and tap Upload again')->assertDontSee('files.provider.id_proof failed');
    }

    public function test_the_same_photo_cannot_be_the_bank_proof_too(): void
    {
        $c = Livewire::actingAs($this->provider->user)->test(Join::class)
            ->assertSee('Not your Aadhaar')
            ->set('files.provider.id_proof', $this->photo(1))
            ->set('files.provider.address_proof', $this->photo(1))->assertHasNoErrors() // one Aadhaar shows both
            ->set('files.provider.bank_details', $this->photo(1))
            ->assertHasErrors('files.provider.bank_details')->assertSee('You already sent this photo as');
        $this->assertSame(0, $this->provider->currentDocuments()->where('type', 'bank_details')->count());

        $c->set('files.provider.bank_details', $this->photo(2))->assertHasNoErrors();
        $this->assertSame(3, $this->provider->currentDocuments()->count());
    }

    public function test_a_wrong_pick_can_be_changed_until_it_is_approved(): void
    {
        $this->send('id_proof', $this->photo(1));
        Livewire::actingAs($this->provider->user)->test(Join::class)->assertSee('Change')
            ->set('files.provider.id_proof', $this->photo(2))->assertHasNoErrors();
        $this->assertSame(2, $this->provider->documents()->where('type', 'id_proof')->count());
        $this->assertSame(1, $this->provider->currentDocuments()->count());

        $this->provider->currentDocuments()->update(['status' => 'approved']);
        Livewire::actingAs($this->provider->user)->test(Join::class)
            ->set('files.provider.id_proof', $this->photo(3))->assertSet('error', 'That document is already approved.');
        $this->assertSame(2, $this->provider->documents()->count());
    }

    public function test_admin_is_warned_about_the_same_photo_and_can_ask_again_after_approval(): void
    {
        Notification::fake();
        foreach (['id_proof', 'address_proof', 'bank_details'] as $type) {
            $this->send($type, $this->photo(1));
        }
        $this->provider->documents()->update(['status' => 'approved']);
        $this->provider->update(['kyc_status' => 'approved']);
        $bank = $this->provider->currentDocuments()->where('type', 'bank_details')->sole();

        Livewire::actingAs($this->admin())->test(ProviderShow::class, ['providerId' => $this->provider->id])
            ->assertSeeHtml('data-testid="same-photo"')->assertSee('Wrong document')
            ->set("documentRejectionReason.{$bank->id}", 'This is an Aadhaar card, not a bank passbook.')
            ->call('rejectDocument', $bank->id)
            ->assertSeeHtml('data-testid="ask-again-whatsapp"')->assertSeeHtml('https://wa.me/')
            ->assertSeeHtml(rawurlencode('This is an Aadhaar card, not a bank passbook.'));

        $this->assertSame('approved', $this->provider->fresh()->kyc_status, 'they keep working meanwhile');
        Notification::assertSentTo($this->provider->user, KycNotification::class, fn ($n) => $n->eventKey() === 'kyc.document_rejected'
            && str_contains($n->toMail(null)->introLines[0], 'not a bank passbook. Please upload it again'));

        // Partner: red line on the home screen, the reason on Go live, and the refused photo is not taken twice.
        $this->actingAs($this->provider->user->fresh());
        $this->assertStringContainsString('upload-again-banner', Blade::render('<x-partner.join-banner />'));
        Livewire::test(Join::class)->assertSee('This is an Aadhaar card')
            ->set('files.provider.bank_details', $this->photo(1))->assertSee('same photo we could not accept')
            ->set('files.provider.bank_details', $this->photo(5))->assertHasNoErrors();
        $this->assertStringNotContainsString('upload-again-banner', Blade::render('<x-partner.join-banner />'));
    }

    public function test_the_team_is_told_when_an_approved_partner_sends_it_again(): void
    {
        $this->makeSuperAdmin();
        $this->sendAll();
        $this->provider->update(['kyc_status' => 'approved']);
        $this->provider->currentDocuments()->where('type', 'bank_details')->update(['status' => 'rejected', 'rejection_reason' => 'x']);

        Livewire::actingAs($this->provider->user)->test(Join::class)->set('files.provider.bank_details', $this->photo(9));
        $row = DB::table('admin_inbox')->where('kind', 'partner_documents')->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertStringContainsString('sent a document again', $row->title);
        $this->assertStringContainsString('/providers/'.$this->provider->id, $row->url);
    }

    public function test_a_rejected_partner_returns_to_the_review_list_once_everything_is_sent_again(): void
    {
        $this->sendAll('rejected');
        $this->provider->update(['kyc_status' => 'rejected']);

        $c = Livewire::actingAs($this->provider->user)->test(Join::class)->assertSee('Not approved yet');
        $c->set('files.provider.id_proof', $this->photo(11))->set('files.provider.address_proof', $this->photo(12));
        $this->assertSame('rejected', $this->provider->fresh()->kyc_status);
        $c->set('files.provider.bank_details', $this->photo(13));
        $this->assertSame('pending', $this->provider->fresh()->kyc_status);
    }

    /** Owner 2026-12-28: "apply on the franchise page" never reached the person: email down, and only the main app on the phone. */
    public function test_a_turned_down_application_can_be_told_on_whatsapp_and_reaches_the_app_they_have(): void
    {
        $this->sendAll('pending');
        Notification::fake();
        Livewire::actingAs($this->admin())->test(ProviderShow::class, ['providerId' => $this->provider->id])
            ->assertDontSeeHtml('data-testid="turned-down"')
            ->set('rejectionReason', 'Please apply separately for a Franchise')->call('reject')
            ->assertSeeHtml('data-testid="turned-down"')
            ->assertSeeHtml(rawurlencode('Reason: Please apply separately for a Franchise'))
            ->assertSeeHtml(rawurlencode(route('customer.franchise')));

        $user = $this->provider->user;
        \App\Models\UserPushToken::create(['user_id' => $user->id, 'app' => 'customer', 'token' => 'main-app']);
        $n = new KycNotification('kyc_rejected', ['push'], ['reason' => 'x']);
        $this->assertSame('main-app', \App\Support\PushApp::tokenFor($user, $n));
        \App\Models\UserPushToken::create(['user_id' => $user->id, 'app' => 'partner', 'token' => 'partner-app']);
        $this->assertSame('partner-app', \App\Support\PushApp::tokenFor($user, $n));
    }

    public function test_a_rider_is_told_too(): void
    {
        Notification::fake();
        $user = $this->provider->user;
        $rider = FieldWorker::create(['user_id' => $user->id, 'franchise_id' => $this->provider->franchise_id, 'zone_id' => $this->provider->zone_id, 'kyc_status' => 'pending', 'is_active' => true]);
        $doc = app(KycDocumentService::class)->upload($rider, 'id_proof', $this->photo(1), $user, 'self');

        Livewire::actingAs($this->makeSuperAdmin())->test(WorkerShow::class, ['workerId' => $rider->id])
            ->set("documentRejectionReason.{$doc->id}", 'Not clear')->call('rejectDocument', $doc->id)
            ->assertSeeHtml('data-testid="ask-again-whatsapp"');
        Notification::assertSentTo($user, KycNotification::class, fn ($n) => $n->eventKey() === 'kyc.document_rejected' && $n->pushApp() === 'rider');
    }
}
