<?php

namespace Tests\Feature\Partners;

use App\Models\PartnerIdCard;
use App\Models\User;
use App\Services\Partners\IdCardService;
use App\Services\Partners\IdentityQr;
use App\Support\Partners\ApprovedMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/** Owner 2026-12-30: the approval message carries the partner's own QR; a person first needs an approved face photo. */
class IdentityQrTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private $store;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->activateMarketplaceModuleFor($franchise);
        $this->store = $this->makeStore($franchise, $zone, null, ['name' => 'Flower Bokey', 'approval_status' => 'approved', 'is_active' => true]);
    }

    private function link($subject): string
    {
        return (string) app(IdentityQr::class)->link($subject);
    }

    public function test_an_approved_shop_gets_its_qr_first_in_the_message_and_the_page_shows_the_picture(): void
    {
        $link = $this->link($this->store);
        $text = ApprovedMessage::text($this->store);
        $this->assertStringContainsString($link, $text);
        $this->assertLessThan(strpos($text, 'Open here:'), strpos($text, $link), 'WhatsApp previews the first link');
        $this->assertSame($link, $this->link($this->store->fresh()), 'the same QR every time');

        $page = $this->get($link)->assertOk()->assertSee('data-testid="save-qr"', false)->assertSee('og:image', false)->assertSee('noindex', false);
        $files = Storage::disk('public')->files('partners/qr');
        $this->assertCount(1, $files);
        $this->assertSame([1200, 630], array_slice(getimagesizefromstring(Storage::disk('public')->get($files[0])), 0, 2));
        $this->assertLessThan(300000, Storage::disk('public')->size($files[0]), 'WhatsApp drops big preview pictures');
        $page->assertSee(basename($files[0]), false);

        // A customer who scans it sees the check only.
        $this->get(strtok($link, '?'))->assertOk()->assertSee('data-status="active"', false)->assertDontSee('data-testid="save-qr"', false);
    }

    public function test_a_switched_off_shop_has_no_qr_and_its_old_link_gives_no_picture(): void
    {
        $link = $this->link($this->store);
        $this->store->update(['is_active' => false]);
        $this->assertSame('', $this->link($this->store->fresh()));
        $this->get($link)->assertOk()->assertSee('data-status="not_active"', false)->assertDontSee('save-qr', false)->assertDontSee('og:image', false);
    }

    public function test_a_provider_and_a_rider_get_it_only_with_an_approved_face_photo(): void
    {
        [$category] = $this->makeCategoryAndService();
        $this->artisan('test-accounts', ['action' => 'create', '--password' => 'test-pass-123', '--franchise' => $this->store->franchise_id])->assertSuccessful();
        foreach (['test.provider' => 'provider', 'test.rider' => 'rider'] as $login => $type) {
            $user = User::where('email', $login.'@1callfix.test')->firstOrFail();
            $cards = app(IdCardService::class);
            $holder = $cards->holder($user, $type);
            $this->assertStringContainsString('/verify/', ApprovedMessage::text($holder), $login);
            $this->get($this->link($holder))->assertOk()->assertSee('data-testid="save-qr"', false);

            $cards->photo($holder)->delete();
            PartnerIdCard::query()->delete();
            $text = ApprovedMessage::text($holder->fresh());
            $this->assertStringContainsString('Add your face photo', $text);
            $this->assertStringNotContainsString('/verify/', $text);
            $this->assertSame(0, PartnerIdCard::count(), 'no card is made without the photo');
        }
    }

    public function test_a_name_in_another_script_still_makes_a_picture(): void
    {
        $this->store->update(['name' => 'పూల దుకాణం']);
        $this->get($this->link($this->store->fresh()))->assertOk()->assertSee('data-testid="save-qr"', false);
    }
}
