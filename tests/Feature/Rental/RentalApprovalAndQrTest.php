<?php

namespace Tests\Feature\Rental;

use App\Livewire\Homes\Manage as HomesManage;
use App\Livewire\RentalItems\Manage as ItemsManage;
use App\Livewire\VehicleListings\Manage as VehiclesManage;
use App\Livewire\Venue\Certificate as CertificateScreen;
use App\Models\Hall;
use App\Models\HouseListing;
use App\Models\RentalItem;
use App\Models\Setting;
use App\Models\User;
use App\Models\VehicleListing;
use App\Notifications\KycNotification;
use App\Services\Partners\CertificateService;
use App\Services\Partners\IdentityQr;
use App\Support\Partners\ApprovedMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/** Owner 2026-12-30: "everyone should get message", and rental vehicles have a QR like function halls, to rent again. */
class RentalApprovalAndQrTest extends TestCase
{
    use BookingFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        [, , $franchise] = $this->makeFranchiseTree();
        $this->artisan('test-accounts', ['action' => 'create', '--password' => 'test-pass-123', '--franchise' => $franchise->id])->assertSuccessful();
        Notification::fake();
    }

    private function login(string $name): User
    {
        return User::where('email', $name.'@1callfix.test')->firstOrFail();
    }

    private function vehicle(array $change = []): VehicleListing
    {
        $vehicle = VehicleListing::whereHas('provider', fn ($q) => $q->where('user_id', $this->login('test.vehicleowner')->id))->oldest('id')->firstOrFail();
        $vehicle->update($change);

        return $vehicle->fresh();
    }

    private function noDocuments(string $login): void
    {
        $this->login($login)->providerProfile->update(['kyc_status' => 'pending']);
    }

    private function told(User $user, string $title, string $words): void
    {
        Notification::assertSentToTimes($user, KycNotification::class, 1);
        Notification::assertSentTo($user, KycNotification::class, fn ($n) => $n->toPush(null)['title'] === $title && $n->toMail(null)->subject === $title && str_contains($n->toPush(null)['body'], $words)
            && str_contains($n->toSms(null), '/venue') && ! str_contains($n->toSms(null), 'partner'));
    }

    public function test_approving_a_vehicle_tells_the_owner_and_offers_whatsapp_with_the_qr(): void
    {
        $vehicle = $this->vehicle(['status' => 'in_review', 'approved_at' => null, 'is_active' => false]);
        Livewire::actingAs($this->makeSuperAdmin())->test(VehiclesManage::class)->call('view', $vehicle->id)
            ->assertDontSeeHtml('data-testid="approved-whatsapp"')
            ->call('approve', $vehicle->id)->assertSeeHtml('data-testid="approved-banner"')->assertSeeHtml('data-testid="approved-whatsapp"');
        $this->told($this->login('test.vehicleowner'), 'Your '.\Illuminate\Support\Str::before($vehicle->title, ' for rent').' is approved for rent', '"'.$vehicle->title.'" has been approved. Customers can see it now.');
        $this->assertStringContainsString('/verify/', ApprovedMessage::text($vehicle->fresh()));
    }

    public function test_an_unpaid_listing_fee_is_said_and_there_is_no_qr_yet(): void
    {
        Setting::set('vehicles.listing_fee', '99');
        $vehicle = $this->vehicle(['status' => 'in_review', 'is_active' => false]);
        Livewire::actingAs($this->makeSuperAdmin())->test(VehiclesManage::class)->call('approve', $vehicle->id);
        $text = ApprovedMessage::text($vehicle->fresh());
        $this->assertStringContainsString('Please pay the listing fee', $text);
        $this->assertStringNotContainsString('Customers can see it now', $text);
        $this->assertStringNotContainsString('/verify/', $text);
    }

    public function test_approving_a_property_tells_the_owner(): void
    {
        $user = $this->login('test.homeowner');
        $home = HouseListing::whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->oldest('id')->firstOrFail();
        $home->update(['title' => '1 BHK portion of a house for rent in Nellore Main', 'status' => 'in_review', 'approved_at' => null, 'is_active' => false]);
        Livewire::actingAs($this->makeSuperAdmin())->test(HomesManage::class)->call('view', $home->id)
            ->call('approve', $home->id)->assertSeeHtml('data-testid="approved-banner"');
        $this->told($user, 'Your 1 BHK portion of a house is approved for rent', 'Congrats! "1 BHK portion of a house for rent in Nellore Main" has been approved.');
        $this->assertNull(app(IdentityQr::class)->link($home->fresh()));
    }

    public function test_approving_a_posted_item_tells_the_person_who_posted_it(): void
    {
        $vehicle = $this->vehicle();
        $user = $this->login('test.vehicleowner');
        $item = RentalItem::create(['user_id' => $user->id, 'franchise_id' => $vehicle->franchise_id, 'zone_id' => $vehicle->zone_id, 'deal' => 'rent', 'name' => 'Camera',
            'title' => 'Camera for rent', 'slug' => 'camera-for-rent', 'category' => 'Cameras', 'price' => 300, 'price_unit' => 'day', 'status' => 'in_review', 'submitted_at' => now()]);
        Livewire::actingAs($this->makeSuperAdmin())->test(ItemsManage::class)->call('view', $item->id)
            ->call('approve', $item->id)->assertSeeHtml('data-testid="approved-banner"');
        Notification::assertSentTo($user, KycNotification::class, fn ($n) => $n->toPush(null)['title'] === 'Your Camera is approved for rent' && str_contains($n->toSms(null), 'Camera') && str_contains($n->toSms(null), route('customer.rent-items')));
    }

    public function test_the_heading_names_the_thing_whatever_it_is(): void
    {
        foreach ([
            'Your laptop is approved for rent' => new RentalItem(['name' => 'laptop', 'title' => 'Laptop for rent in Kovur', 'deal' => 'rent']),
            'Your Godrej almirah is approved for sale' => new RentalItem(['name' => 'Godrej almirah', 'title' => 'Second-hand Godrej almirah in Kovur', 'deal' => 'sell']),
            'Your Maruti Swift car is approved for rent' => new VehicleListing(['make' => 'Maruti', 'model' => 'Swift', 'title' => 'Maruti Swift car for rent in Kovur']),
            'Your car is approved for rent' => new VehicleListing(['title' => 'Car for rent']),
            'Your shop room is approved for rent' => new HouseListing(['title' => 'Shop room for rent in Kovur']),
            'Your function hall "Sri Lakshmi" is approved' => new Hall(['name' => 'Sri Lakshmi']),
        ] as $title => $subject) {
            $this->assertSame($title, ApprovedMessage::title($subject));
        }
    }

    public function test_a_vehicle_qr_is_checked_live_and_leads_back_to_the_vehicle(): void
    {
        $vehicle = $this->vehicle();
        $link = app(IdentityQr::class)->link($vehicle);
        $page = route('customer.vehicles.show', [$vehicle->franchise->city->slug, $vehicle->slug]);
        $this->get($link)->assertOk()->assertSee('data-status="active"', false)->assertSee('Verified 1CallFix partner')->assertSee($page, false)->assertSee('data-testid="save-qr"', false);

        foreach ([['is_active' => false], ['is_active' => true, 'expires_at' => now()->subDay()], ['expires_at' => now()->addDay(), 'status' => 'rejected']] as $gone) {
            $vehicle->update($gone);
            $this->get($link)->assertOk()->assertSee('data-status="not_active"', false)->assertDontSee($page, false);
        }
    }

    public function test_the_sticker_of_a_vehicle_out_on_rent_opens_the_other_vehicles(): void
    {
        $vehicle = $this->vehicle();
        $city = $vehicle->franchise->city->slug;
        $page = route('customer.vehicles.show', [$city, $vehicle->slug]);
        \App\Models\Setting::set(\App\Support\RentalKinds::key(\App\Support\RentalKinds::VEHICLES), '1');
        app(\App\Services\ModuleActivationService::class)->setActive(\App\Support\Modules::RENTAL, 'franchise', $vehicle->franchise_id, true);
        $vehicle->update(['is_active' => false]);
        $this->get($page)->assertRedirect(route('customer.vehicles.home', $city));
        $vehicle->update(['status' => 'rejected']);
        $this->get($page)->assertNotFound();
        $this->get(route('customer.vehicles.show', [$city, 'never-existed']))->assertNotFound();
    }

    public function test_nothing_says_verified_before_the_owners_documents_are_checked(): void
    {
        $this->noDocuments('test.vehicleowner');
        $this->noDocuments('test.hall');
        $hall = Hall::whereHas('provider', fn ($q) => $q->where('user_id', $this->login('test.hall')->id))->firstOrFail();
        foreach (['test.vehicleowner' => [$this->vehicle(), 'venue.vehicle-certificate.print'], 'test.hall' => [$hall, 'venue.certificate.print']] as $login => [$listing, $print]) {
            $this->assertStringNotContainsStringIgnoringCase('verified', ApprovedMessage::text($listing));
            $this->get(app(IdentityQr::class)->link($listing))->assertOk()->assertSee('data-status="active"', false)
                ->assertSee('documents are not checked yet')->assertDontSee('Verified 1CallFix')->assertDontSee('verified since');
            $this->actingAs($this->login($login))->get(route('venue.certificate'))->assertOk()
                ->assertSee('data-testid="certificate-needs-documents"', false)->assertSee('data-certificate-sticker=', false)
                ->assertDontSee('CERTIFICATE OF VERIFICATION')->assertDontSee('Verified 1CallFix Partner</span>', false);
            $this->get(route($print, $listing->id))->assertOk();
            auth()->logout();
        }
    }

    public function test_the_rental_app_shows_and_prints_vehicle_certificates_for_their_owner_only(): void
    {
        $vehicle = $this->vehicle();
        $owner = $this->login('test.vehicleowner');
        $this->actingAs($owner)->get(route('venue.dashboard'))->assertOk()->assertSee('data-testid="certificate-card"', false);
        $this->actingAs($owner)->get(route('venue.certificate'))->assertOk()->assertSee('data-certificate="vehicle"', false)
            ->assertSee(route('venue.vehicle-certificate.print', $vehicle->id), false)->assertSee('Scan to rent this vehicle');
        $this->assertSame('application/pdf', $this->actingAs($owner)->get(route('venue.vehicle-certificate.print', $vehicle->id))->assertOk()->headers->get('Content-Type'));
        $this->actingAs($this->login('test.hall'))->get(route('venue.vehicle-certificate.print', $vehicle->id))->assertNotFound();
    }

    public function test_an_expired_vehicle_qr_is_renewed_and_never_a_hall_with_the_same_number(): void
    {
        $vehicle = $this->vehicle();
        $owner = $this->login('test.vehicleowner');
        $certificate = app(CertificateService::class)->certificateFor($owner, $vehicle);
        $certificate->update(['valid_until' => now()->subDay()]);
        $old = $certificate->token;
        Livewire::actingAs($owner)->test(CertificateScreen::class)->call('renew', $vehicle->id, 'venue')->assertForbidden();
        Livewire::actingAs($owner)->test(CertificateScreen::class)->call('renew', $vehicle->id, 'seller')->assertForbidden();
        Livewire::actingAs($owner)->test(CertificateScreen::class)->call('renew', $vehicle->id, 'vehicle')->assertSee('Your new certificate is ready');
        $this->assertNotSame($old, $certificate->fresh()->token);
    }
}
