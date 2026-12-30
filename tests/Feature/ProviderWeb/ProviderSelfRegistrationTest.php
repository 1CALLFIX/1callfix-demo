<?php

namespace Tests\Feature\ProviderWeb;

use App\Actions\ReviewProviderKycAction;
use App\Livewire\Provider\Auth\Register;
use App\Livewire\Providers\Index as ProvidersIndex;
use App\Models\Provider;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\RebuiltAuthHelpers;
use Tests\TestCase;

/**
 * PHASE PSR — the public provider self-registration form. The account
 * write is the shared RegisterProviderAction (the CSV importer's is pinned
 * unchanged by ProviderPreRegisterTest); documents go through the real
 * KycDocumentService; the admin review queue and ReviewProviderKycAction
 * are exercised as-is to prove a self-registered provider is approved with
 * the same mechanism a CSV one is.
 */
class ProviderSelfRegistrationTest extends TestCase
{
    use BookingFixtureHelpers;
    use RbacTestHelpers;
    use RebuiltAuthHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bindFakeFirebase();
    }

    /** A franchise + a zone with a real centre coordinate so nearestCoveringZone() resolves. */
    private function coveredZone(): Zone
    {
        [, , , $zone] = $this->makeFranchiseTree();
        $zone->update(['center_lat' => 12.9000000, 'center_lng' => 77.6000000]);

        return $zone->fresh();
    }

    private function verifyPhone(Testable $c, string $national): void
    {
        $token = $this->firebase->issuePhoneToken($this->e164($national));
        $c->call('requestPhoneCode')->call('phoneTokenReceived', $token)->assertSet('step', 'details');
    }

    private function attachRequiredDocs(Testable $c, array $only = ['id_proof', 'address_proof', 'bank_details']): void
    {
        $files = [
            'id_proof' => UploadedFile::fake()->image('id.jpg'),
            'address_proof' => UploadedFile::fake()->image('addr.png'),
            'bank_details' => UploadedFile::fake()->create('bank.pdf', 120, 'application/pdf'),
        ];

        foreach ($only as $type) {
            $c->set("documents.$type", $files[$type]);
        }
    }

    /** Drive the form from a verified phone through to a filled, ready-to-submit 'details' step. */
    private function readyToSubmit(string $phone, float $lat = 12.9, float $lng = 77.6): Testable
    {
        $c = Livewire::test(Register::class)->set('phone', $phone);
        $this->verifyPhone($c, $phone);

        $c->call('useCurrentLocationForNewAddress', $lat, $lng)
            ->set('name', 'Ramesh Fixer')
            ->set('password', 'longenough1')
            ->set('password_confirmation', 'longenough1')
            ->set('address', '4th Cross, Indiranagar')
            ->set('terms', true);

        return $c;
    }

    public function test_public_route_is_reachable_by_a_guest(): void
    {
        $this->get('/provider/register')->assertOk()->assertSee('Become a');
    }

    public function test_the_whole_form_is_visible_before_the_phone_is_verified(): void
    {
        // One-page restructure: name, password, address, KYC uploads and the
        // terms box are all on screen from the first paint — the applicant
        // fills them while the OTP is still in flight, no step gate.
        // (Password and documents on this page are Super Admin switches since 2026-11-12; both on here.)
        $this->coveredZone();
        \App\Models\Setting::set(\App\Support\SiteControls::SIGNUP_ASK_PASSWORD, '1');
        \App\Models\Setting::set(\App\Support\SiteControls::SIGNUP_DOCS_PREFIX.'service', '1');

        Livewire::test(Register::class)
            ->assertSet('step', 'phone')
            ->assertSeeHtml('wire:model="name"')
            ->assertSeeHtml('wire:model="password"')
            ->assertSeeHtml('wire:model="address"')
            ->assertSeeHtml('wire:model="terms"')
            ->assertSeeHtml('data-testid="place-here"')
            ->assertSeeHtml('wire:model="documents.id_proof"')
            ->assertSeeHtml('wire:submit="submitApplication"');
    }

    public function test_submit_before_verification_is_refused_on_the_number_not_the_step(): void
    {
        // The details form can be fully filled with no verified phone; submit
        // is gated on verifiedPhoneE164 alone (the $step !== 'details' check
        // is gone), so it returns the "verify first" error, not a crash.
        $this->coveredZone();

        Livewire::test(Register::class)
            ->set('name', 'Eager Applicant')
            ->set('password', 'longenough1')
            ->set('password_confirmation', 'longenough1')
            ->set('address', '4th Cross, Indiranagar')
            ->set('terms', true)
            ->call('submitApplication')
            ->assertSet('submitted', false)
            ->assertSet('error', 'Verify your mobile number first.');

        $this->assertSame(0, Provider::count());
    }

    public function test_otp_step_waits_for_a_real_send_and_never_shows_code_sent_beside_an_error(): void
    {
        $c = Livewire::test(Register::class)->set('phone', $this->randomPhone());

        // requestPhoneCode holds on the phone step until the browser
        // confirms the SMS actually went out.
        $c->call('requestPhoneCode')
            ->assertSet('step', 'phone')
            ->assertSet('status', fn ($s) => str_contains($s, 'Sending'));

        // A Firebase config failure: one error, no lingering "code sent"
        // line, still on the phone step.
        $c->dispatch('firebase-error', message: 'Mobile / Google sign-in is not configured for this site yet.')
            ->assertSet('step', 'phone')
            ->assertSet('status', '')
            ->assertSet('error', 'Mobile / Google sign-in is not configured for this site yet.');

        // The real send confirmation is what advances to code entry.
        $c->call('requestPhoneCode')
            ->dispatch('firebase-phone-otp-sent')
            ->assertSet('step', 'verify_phone')
            ->assertSet('error', '')
            ->assertSet('status', fn ($s) => str_contains($s, 'Enter the code'));
    }

    public function test_an_authenticated_user_is_redirected_away_from_the_public_form(): void
    {
        $zone = $this->coveredZone();
        $provider = $this->makeProviderIn($zone->franchise, $zone);
        $provider->user->update(['password' => Hash::make('secret-pw-1234')]);

        // The `guest` middleware bounces any authenticated visitor before
        // the component mounts — the form is never public to a session.
        $this->actingAs($provider->user->fresh())
            ->get('/provider/register')
            ->assertRedirect();
    }

    public function test_happy_path_creates_a_pending_provider_shell_with_documents_and_no_session(): void
    {
        $zone = $this->coveredZone();
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone);
        $c->assertSet('outOfCoverage', false)->set('email', 'ramesh@example.com');
        $this->attachRequiredDocs($c);

        $c->call('submitApplication')->assertHasNoErrors()->assertSet('submitted', true);

        // Join in 2 minutes (2026-11-12): signed in, with a "Finish joining" button; still pending until approved.
        $this->assertAuthenticated();
        $c->assertSee(route('partner.join'), false);

        $user = User::where('phone', $phone)->sole();
        $this->assertSame('provider', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertTrue(Hash::check('longenough1', $user->password));
        $this->assertSame('ramesh@example.com', $user->email);

        $provider = $user->providerProfile;
        $this->assertSame('pending', $provider->kyc_status);
        $this->assertSame('independent', $provider->provider_type);
        $this->assertSame($zone->id, $provider->zone_id);
        $this->assertSame($zone->franchise_id, $provider->franchise_id);
        $this->assertSame('4th Cross, Indiranagar', $provider->registration_address);
        $this->assertEquals(12.9, (float) $provider->registration_lat);
        $this->assertNotNull($provider->kyc_deadline_at);

        $this->assertSame(3, $provider->documents()->count());
        foreach ($provider->documents as $doc) {
            $this->assertSame('pending', $doc->status);
            $this->assertTrue((bool) $doc->is_current);
            $this->assertSame('self', $doc->upload_source);
            $this->assertSame($user->id, $doc->uploaded_by);
        }
    }

    public function test_self_registered_provider_appears_in_the_admin_pending_queue(): void
    {
        $this->coveredZone();
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone);
        $c->set('name', 'Queue Tester');
        $this->attachRequiredDocs($c);
        $c->call('submitApplication')->assertHasNoErrors();

        $admin = $this->makeUserWithPermission('providers.view', 'global');

        // The list opens on "All" (1CF-ADMIN-TABS-001); the Pending Review tab still shows the queue.
        Livewire::actingAs($admin)->test(ProvidersIndex::class)
            ->assertSet('statusFilter', '')
            ->assertSee('Queue Tester')
            ->set('statusFilter', 'pending')
            ->assertSee('Queue Tester');
    }

    public function test_self_registered_provider_is_approvable_via_the_unchanged_review_action(): void
    {
        $this->coveredZone();
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone);
        $c->set('name', 'Approvable One');
        $this->attachRequiredDocs($c);
        $c->call('submitApplication')->assertHasNoErrors();

        $provider = User::where('phone', $phone)->sole()->providerProfile;

        // Reviewer approves every submitted document, then the provider.
        $provider->documents()->update(['status' => 'approved']);

        $approved = app(ReviewProviderKycAction::class)->approve($provider->id);

        // Reaching 'approved' proves the verification-video gate is waived
        // globally (D9) — otherwise approve() throws before this point.
        $this->assertSame('approved', $approved->kyc_status);
    }

    public function test_an_already_registered_phone_is_rejected_right_after_otp_never_reaching_the_details_form(): void
    {
        $zone = $this->coveredZone();
        $provider = $this->makeProviderIn($zone->franchise, $zone);
        $phone = $provider->user->phone;

        $c = Livewire::test(Register::class)->set('phone', $phone);
        $token = $this->firebase->issuePhoneToken($this->e164($phone));

        // OTP verifies fine — but the number is already taken, so the
        // applicant is bounced straight back with "sign in instead" the
        // moment the number is proven: no details step, no uploads.
        $c->call('requestPhoneCode')
            ->dispatch('firebase-phone-otp-sent')
            ->call('phoneTokenReceived', $token)
            ->assertSee('sign in instead')
            ->assertSet('step', 'phone')
            ->assertSet('verifiedPhoneE164', '');

        $this->assertSame(1, Provider::count());
        $this->assertSame(1, User::where('phone', $phone)->count());
    }

    public function test_out_of_coverage_pin_still_registers_and_is_flagged_for_manual_placement(): void
    {
        // A covered zone exists but far away — the pin lands outside every radius.
        $this->coveredZone();
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone, -33.8688, 151.2093); // Sydney — nowhere near
        $c->assertSet('outOfCoverage', true)->set('name', 'Remote Applicant');
        $this->attachRequiredDocs($c);

        $c->call('submitApplication')->assertHasNoErrors()->assertSet('submitted', true);

        $provider = User::where('phone', $phone)->sole()->providerProfile;
        $this->assertSame('pending', $provider->kyc_status);
        $this->assertNotNull($provider->franchise_id); // placed on the nearest team for review
        $this->assertEquals(-33.8688, (float) $provider->registration_lat);
    }

    public function test_missing_a_required_document_blocks_submission_when_documents_are_asked_at_sign_up(): void
    {
        \App\Models\Setting::set(\App\Support\SiteControls::SIGNUP_DOCS_PREFIX.'service', '1');
        $this->coveredZone();
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone);
        $c->set('name', 'No Bank');
        $this->attachRequiredDocs($c, ['id_proof', 'address_proof']); // no bank_details

        $c->call('submitApplication')
            ->assertHasErrors('documents.bank_details')
            ->assertSet('submitted', false);

        $this->assertSame(0, Provider::count());
    }

    public function test_terms_must_be_accepted(): void
    {
        $this->coveredZone();
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone);
        $c->set('name', 'No Terms')->set('terms', false);
        $this->attachRequiredDocs($c);

        $c->call('submitApplication')
            ->assertHasErrors('terms')
            ->assertSet('submitted', false);
    }

    public function test_submit_is_rate_limited_per_verified_number(): void
    {
        $this->coveredZone();
        $phone = $this->randomPhone();

        $fill = function (Testable $c): void {
            $c->set('name', 'Rate Limited')
                ->set('password', 'longenough1')
                ->set('password_confirmation', 'longenough1')
                ->set('address', '4th Cross, Indiranagar')
                ->set('terms', true);
            $this->attachRequiredDocs($c);
        };

        // The per-mobile submit limit is a Super Admin setting; pin it to 3 for this test.
        \App\Models\Setting::set(\App\Support\SiteControls::LIMIT_SUBMIT, '3');

        // Phone is free at OTP time, so the fail-fast check passes and the
        // details step is reachable.
        $c = Livewire::test(Register::class)->set('phone', $phone);
        $this->verifyPhone($c, $phone);
        $c->call('useCurrentLocationForNewAddress', 12.9, 77.6);

        // Now the number gets taken — someone else registering it in the
        // window between OTP verify and submit. Every submit from here
        // clears validation, increments the submit throttle, then fails on
        // RegisterProviderAction's race-backstop check. The 4th is stopped
        // by the per-mobile limit (set to 3 above) before it runs.
        User::create([
            'uuid' => (string) Str::uuid(), 'name' => 'Raced In', 'phone' => $phone,
            'role' => 'customer', 'status' => 'active', 'password' => Hash::make('whatever12'),
        ]);

        foreach (range(1, 3) as $ignored) {
            $fill($c);
            $c->call('submitApplication')
                ->assertSet('submitted', false)
                ->assertSet('error', fn ($e) => str_contains((string) $e, 'already exists'));
        }

        $fill($c);
        $c->call('submitApplication')
            ->assertSet('error', fn ($e) => str_contains((string) $e, 'Too many attempts'));
    }

    public function test_a_taken_number_is_rejected_before_any_otp_is_sent(): void
    {
        $zone = $this->coveredZone();
        $phone = $this->makeProviderIn($zone->franchise, $zone)->user->phone;

        // requestPhoneCode() refuses the number itself: no 'firebase-send-
        // phone-otp' dispatch, no advance off the phone step, no lingering
        // "sending…" line — the applicant is told to sign in immediately
        // instead of after a full Firebase OTP round-trip.
        Livewire::test(Register::class)
            ->set('phone', $phone)
            ->call('requestPhoneCode')
            ->assertNotDispatched('firebase-send-phone-otp')
            ->assertHasErrors('phone')
            ->assertSee('sign in instead')
            ->assertSet('step', 'phone')
            ->assertSet('status', '');
    }

    public function test_submitting_with_a_typed_address_and_no_pin_is_allowed_and_flagged_for_manual_placement(): void
    {
        // An active zone exists for the application to be held against, but
        // the applicant never drops a pin — geolocation failed or was
        // declined and they only typed a work address (D3: never block).
        $this->coveredZone();
        $phone = $this->randomPhone();

        $c = Livewire::test(Register::class)->set('phone', $phone);
        $this->verifyPhone($c, $phone);

        $c->set('name', 'Typed Address Only')
            ->set('password', 'longenough1')
            ->set('password_confirmation', 'longenough1')
            ->set('address', 'Stall 12, KR Market, Bengaluru')
            ->set('terms', true);
        $this->attachRequiredDocs($c);

        $c->call('submitApplication')
            ->assertHasNoErrors()
            ->assertSet('submitted', true)
            ->assertSet('outOfCoverage', true);

        $provider = User::where('phone', $phone)->sole()->providerProfile;
        $this->assertSame('pending', $provider->kyc_status);
        $this->assertNotNull($provider->franchise_id);
        $this->assertContains($provider->zone_id, Zone::where('is_active', true)->pluck('id')->all());
        $this->assertSame('Stall 12, KR Market, Bengaluru', $provider->registration_address);
        $this->assertNull($provider->registration_lat);
        $this->assertNull($provider->registration_lng);
    }

    public function test_submit_names_the_missing_pieces_when_there_is_no_service_area_to_route_to(): void
    {
        // The one hard stop left: the platform has no active zone at all, so
        // there is nowhere to hold the application. The message must name
        // what is missing rather than return one generic line.
        Zone::query()->update(['is_active' => false]);
        $phone = $this->randomPhone();

        $c = Livewire::test(Register::class)->set('phone', $phone);
        $this->verifyPhone($c, $phone);

        $c->set('name', 'No Coverage Anywhere')
            ->set('password', 'longenough1')
            ->set('password_confirmation', 'longenough1')
            ->set('address', 'Somewhere the platform has not launched')
            ->set('terms', true);
        $this->attachRequiredDocs($c);

        $c->call('submitApplication')
            ->assertSet('submitted', false)
            ->assertSet('error', fn ($e) => str_contains((string) $e, 'location pin')
                && str_contains((string) $e, 'matching service area')
                && ! str_contains((string) $e, 'work address'));

        $this->assertSame(0, Provider::count());
    }

    public function test_the_place_can_be_pinned_by_phone_or_on_the_map_and_the_address_box_fills(): void
    {
        // Owner 2026-12-30: the person signing up is not always at the place (x-place-picker).
        config(['services.google_maps.key' => 'k']);
        $this->coveredZone();
        $phone = $this->randomPhone();

        $c = Livewire::test(Register::class)->set('phone', $phone);
        $this->verifyPhone($c, $phone);

        $c->assertSeeHtml('data-testid="place-map"')->assertSeeHtml('data-testid="place-here"')
            ->assertSeeHtml('data-method="useCurrentLocationForNewAddress"')->assertSeeHtml('data-fill="address"')
            ->assertSee('Or just type the address above.');
    }

    // ── REF 1CF-PROVIDER-SIGNUP-SERVICES-001: "Services you offer" ───────────

    private function category(string $name, bool $active = true): \App\Models\ServiceCategory
    {
        return \App\Models\ServiceCategory::create([
            'module' => 'service', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4),
            'sort_order' => 1, 'is_active' => $active,
        ]);
    }

    public function test_the_form_lists_active_categories_to_choose_from(): void
    {
        $this->category('AC Repair');
        $this->category('Hidden Old', active: false);

        Livewire::test(Register::class)
            ->assertSee('Services you offer')
            ->assertSee('AC Repair')
            ->assertDontSee('Hidden Old');
    }

    public function test_required_by_default_when_categories_exist(): void
    {
        $this->coveredZone();
        $this->category('AC Repair');

        $c = $this->readyToSubmit($this->randomPhone());
        $this->attachRequiredDocs($c);

        $c->call('submitApplication')->assertHasErrors('skills')->assertSet('submitted', false);
        $this->assertSame(0, Provider::count());
    }

    public function test_chosen_services_are_saved_as_the_providers_dispatch_skills(): void
    {
        $this->coveredZone();
        $ac = $this->category('AC Repair');
        $plumbing = $this->category('Plumbing');
        $inactive = $this->category('Retired', active: false);
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone);
        $this->attachRequiredDocs($c);
        // An inactive id and a made-up id (client-editable state) are silently dropped.
        $c->set('skills', [$ac->id, $plumbing->id, $inactive->id, 999999])
            ->call('submitApplication')->assertHasNoErrors()->assertSet('submitted', true);

        $skills = User::where('phone', $phone)->sole()->providerProfile->skills;
        sort($skills);
        $this->assertSame([$ac->id, $plumbing->id], $skills);
    }

    public function test_optional_mode_lets_an_applicant_skip_it(): void
    {
        \App\Models\Setting::set(\App\Support\SiteControls::SIGNUP_SERVICES, 'optional');
        $this->coveredZone();
        $this->category('AC Repair');
        $phone = $this->randomPhone();

        $c = $this->readyToSubmit($phone);
        $this->attachRequiredDocs($c);
        $c->call('submitApplication')->assertHasNoErrors()->assertSet('submitted', true);

        $this->assertNull(User::where('phone', $phone)->sole()->providerProfile->skills);
    }

    public function test_hidden_mode_removes_the_step(): void
    {
        \App\Models\Setting::set(\App\Support\SiteControls::SIGNUP_SERVICES, 'hidden');
        $this->category('AC Repair');

        Livewire::test(Register::class)->assertDontSee('Services you offer');
    }

    public function test_the_admin_maximum_is_enforced(): void
    {
        \App\Models\Setting::set(\App\Support\SiteControls::SIGNUP_SERVICES_MAX, '1');
        $this->coveredZone();
        $a = $this->category('AC Repair');
        $b = $this->category('Plumbing');

        $c = $this->readyToSubmit($this->randomPhone());
        $this->attachRequiredDocs($c);
        $c->set('skills', [$a->id, $b->id])->call('submitApplication')->assertHasErrors('skills');
        $this->assertSame(0, Provider::count());
    }
}
