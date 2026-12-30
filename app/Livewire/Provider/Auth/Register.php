<?php

namespace App\Livewire\Provider\Auth;

use App\Actions\CreateParcelRiderAction;
use App\Actions\RegisterProviderAction;
use App\Actions\RegisterHotelAction;
use App\Actions\RegisterHallAction;
use App\Actions\RegisterHomeOwnerAction;
use App\Actions\RegisterVehicleOwnerAction;
use App\Actions\RegisterOrganiserAction;
use App\Actions\RegisterSellerAction;
use App\Contracts\FirebaseTokenVerifier;
use App\Exceptions\AccountAlreadyExistsException;
use App\Exceptions\FirebaseAuthException;
use App\Livewire\Customer\Auth\Concerns\InteractsWithAuthThrottle;
use App\Models\City;
use App\Models\PartnerLead;
use App\Models\User;
use App\Models\Zone;
use App\Services\Customer\CustomerLocationContext;
use App\Services\Catalog\ServiceCatalogQuery;
use App\Services\DispatchService;
use App\Services\Kyc\KycDocumentService;
use App\Support\Acquisition\AcquisitionContext;
use App\Support\PartnerPage\PartnerPageSettings as P;
use App\Support\PhoneNumber;
use App\Support\SiteControls;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * PHASE PSR — public, unauthenticated provider self-registration.
 *
 * Structural sibling of App\Livewire\Customer\Auth\Signup: the same
 * #[Locked] $step machine, the same Firebase phone-OTP sub-flow, the same
 * InteractsWithAuthThrottle (Livewire actions all share /livewire/update,
 * so route-level throttling never sees them). It is NOT a second
 * onboarding engine — the account write is the shared
 * RegisterProviderAction the CSV importer also calls, and documents go
 * through the existing KycDocumentService against requirement rows from
 * `kyc_document_requirements`. Nothing here can approve a provider; the
 * row lands at kyc_status = 'pending' for the same admin review queue a
 * CSV-imported provider goes through.
 *
 * Trust boundary: the browser only ever posts a Firebase ID token; it is
 * re-verified server-side and the resulting E.164 number is held in a
 * #[Locked] property. Submit refuses unless that is set.
 *
 * Confirmed decisions: users.status = active (D7); password is set at
 * signup; an out-of-coverage pin queues for manual placement, never blocks
 * (D3) — and neither does a missing pin: a typed work address alone is
 * enough, the row is flagged out-of-coverage for an operator to place; the
 * optional email is stored unverified (D4); the applicant picks the
 * service categories they offer (D2 reversed by the owner 2026-10-15 —
 * required / optional / hidden is a Super Admin setting, SiteControls);
 * no applicant notification (D8); an existing customer applies with the
 * same account (D10, owner 2026-10-27): once the OTP proves the number, the
 * partner profile is added to that account and its password stays; any
 * other taken phone is refused with "sign in instead".
 */
class Register extends Component
{
    use InteractsWithAuthThrottle;
    use WithFileUploads;

    /**
     * Display state of the phone/OTP widget at the top of the one-page form
     * only — NOT a gate on the rest of the form, which is always visible and
     * fillable. phone = number entry; verify_phone = code entry; details =
     * number proven, widget shows a "verified" confirmation. Submit is gated
     * on verifiedPhoneE164, never on this.
     */
    #[Locked]
    public string $step = 'phone';

    public string $phone = '';

    public string $name = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $email = '';

    public string $address = '';

    /** Seller sign-up only: the shop's name as customers will see it. */
    public string $storeName = '';

    /** Food F5, restaurant sign-up only: the 14-digit FSSAI licence number (optional unless Food Settings → "FSSAI number must be given at sign-up" is on). */
    public string $fssaiNumber = '';

    /** Hotels H1: kind of stay (accommodation_types.slug); the hotel's name is $storeName. */
    public string $hotelType = '';

    public bool $terms = false;

    /**
     * Parcel Stage 3 (goods vehicles, 2026-11-23), delivery riders only: the vehicle they drive (a
     * ParcelSettings::VEHICLES key, tapped as a chip) and its number plate (needed for a goods vehicle, shown to the
     * customer). Drivers can join before their vehicle is priced in the city: they get offers once it is.
     */
    public string $riderVehicle = 'two_wheeler';

    public string $vehicleNumber = '';

    /** Service category ids the applicant offers — saved to providers.skills (what dispatch matches on). */
    public array $skills = [];

    /** Staged uploads keyed by kyc_document_requirements.document_type. */
    public array $documents = [];

    public string $error = '';

    public string $status = '';

    public bool $submitted = false;

    #[Locked]
    public string $verifiedPhoneE164 = '';

    #[Locked]
    public string $phoneFirebaseUid = '';

    /** The city name put in the address box for them (from /partners): the pin's full address may replace it. */
    #[Locked]
    public string $cityPrefill = '';

    #[Locked]
    public ?float $lat = null;

    #[Locked]
    public ?float $lng = null;

    #[Locked]
    public ?int $resolvedZoneId = null;

    #[Locked]
    public ?string $resolvedZoneName = null;

    #[Locked]
    public bool $outOfCoverage = false;

    /** The customer account the OTP-proven number already belongs to (D10): the application joins it, no new password. */
    #[Locked]
    public ?int $existingUserId = null;

    #[Locked]
    public string $existingUserName = '';

    /** REF 1CF-PARTNER-PAGE-001: the /partners lead this sign-up continues (id only; its name and phone only prefill the form — the phone is still OTP-verified). */
    #[Locked]
    public ?int $leadId = null;

    /**
     * One page instead of two (owner 2026-12-30): opened by a "+ Add your shop / hotel / ..." button (?as=hotel, see
     * App\Support\AddYours), without the short form on /partners. The lead that form would have saved is saved here
     * once the mobile is proven, so the team can still call someone who stops halfway.
     */
    #[Locked]
    public bool $direct = false;

    /**
     * Which partner this sign-up makes (owner rule 2026-10-25: every partner joins through /partners, then this one
     * page; since 2026-12-30 also straight from an "+ Add your ..." button — OTP, documents, admin approval). 'service' = a provider (the default, and the only role reachable without
     * a /partners hand-off or an "+ Add your ..." button); 'parcel' = a delivery rider (a field worker with the parcel_rider capability, documents
     * from the `field_worker` requirement list, no services step); 'commerce' = a seller (E-commerce Phase 1: a
     * provider account plus a shop that waits for admin approval; provider documents, no services step). Set only in
     * mount(), from the server-side session or a ?as= value that is on the list and open for sign-ups.
     */
    #[Locked]
    public string $partnerRole = 'service';

    /**
     * Field associates (owner 2026-11-23): the associate whose link / QR opened this sign-up (/fa/{code} puts the id in the
     * session). Shops and restaurants only; the new store is credited to them. Read from the session, never the browser.
     */
    #[Locked]
    public ?int $fieldAssociateId = null;

    #[Locked]
    public string $fieldAssociateLabel = '';

    /**
     * Field associates release A (owner 2026-11-24): the signed-in associate signs up a shop or restaurant on their own
     * phone ("Sign up a shop now", FieldAssociateAssistController) and stays signed in. The owner's own mobile gets the
     * code, so the new account is the owner's; no password and no documents here: the owner signs in with a code and
     * uploads their own KYC from their own phone. Set only in mount() from the server session.
     */
    #[Locked]
    public bool $assisted = false;

    /** Partner roles this page can finish. */
    private const SIGNUP_ROLES = ['service', 'parcel', 'commerce', 'food', 'hotel', 'events', 'halls', 'homes', 'vehicles'];

    public function mount(): void
    {
        $asked = (string) request()->query('as', '');
        if ($asked === '' && is_array($assist = session(\App\Http\Controllers\FieldAssociateAssistController::SESSION_KEY)) && auth()->guard('web')->check()) {
            $role = in_array($assist['role'] ?? null, ['commerce', 'food'], true) ? $assist['role'] : null;
            $associate = $role ? \App\Models\FieldAssociate::with('user:id,name')->where('is_active', true)
                ->where('user_id', auth()->id())->find((int) ($assist['associate_id'] ?? 0)) : null;
            if ($associate && $this->roleTakesSignUps($role)) {
                $this->assisted = true;
                $this->partnerRole = $role;
                $this->fieldAssociateId = $associate->id;
                $this->fieldAssociateLabel = trim(($associate->user?->name ?? '').' ('.$associate->code.')');

                return;
            }
            // Paused, not this user's, or that kind of business is not taking sign-ups: back to their page.
            session()->forget(\App\Http\Controllers\FieldAssociateAssistController::SESSION_KEY);
            $this->redirectRoute('customer.field-work', navigate: true);

            return;
        }

        $lead = session('partner_lead');
        if (in_array($asked, self::SIGNUP_ROLES, true) && ($lead['role'] ?? null) !== $asked) {
            if (! $this->roleTakesSignUps($asked)) {
                $this->redirectRoute('customer.partners', ['role' => $asked]); // closed since the button was drawn: its waiting list

                return;
            }
            $this->direct = true;
            $this->partnerRole = $asked;
            $lead = null; // left over from another kind of business
            $this->address = $this->cityPrefill = (string) City::query()->whereKey(app(CustomerLocationContext::class)->zone()?->franchise?->city_id)->value('name');
        }
        if (is_array($lead) && in_array($lead['role'] ?? null, self::SIGNUP_ROLES, true) && is_int($lead['id'] ?? null)
            && $this->roleTakesSignUps($lead['role'])) {
            $this->leadId = $lead['id'];
            $this->partnerRole = $lead['role'];
            // Prefill the name and mobile typed on /partners so the applicant does not type them twice. Read from the
            // lead row by its server-held id, never from the browser; the number is still proven by OTP before submit.
            $row = \App\Models\PartnerLead::query()->where('id', $lead['id'])->where('role', $this->partnerRole)->first(['name', 'phone']);
            if ($row !== null) {
                $this->name = (string) $row->name;
                $this->phone = (string) $row->phone;
            }
            // A listed city's slug prefills the address (its stored name); a typed city sends no slug and prefills
            // nothing. The applicant confirms or replaces it, and the pin still decides the service area.
            $slug = (string) ($lead['city'] ?? '');
            if (preg_match('/^[a-z0-9-]{1,80}$/', $slug) === 1) {
                $name = \App\Livewire\Partner\ApplyForm::citySlugColumnExists() ? \App\Models\City::query()->where('slug', $slug)->value('name') : null;
                $this->address = $this->cityPrefill = (string) ($name ?? \Illuminate\Support\Str::headline($slug));
            }
        }

        if ($this->isSeller() && ($associateId = session(\App\Http\Controllers\FieldAssociateLinkController::SESSION_KEY))) {
            $associate = \App\Models\FieldAssociate::with('user:id,name')->where('is_active', true)->find((int) $associateId);
            if ($associate) {
                $this->fieldAssociateId = $associate->id;
                $this->fieldAssociateLabel = trim(($associate->user?->name ?? '').' ('.$associate->code.')');
            }
        }

        if (auth()->guard('web')->check()) {
            $this->mountSignedIn(auth()->user());
        }
    }

    /**
     * Header "Become a partner" (owner 2026-10-27): a signed-in customer or partner applies with their own account
     * for a role they do not hold yet — same mobile, same password. A fresh code to the account's own number is
     * always required (owner: verification is a must for a partner — a phone left signed in is not proof enough).
     * Already holding this role, or staff: sent away as before.
     */
    private function mountSignedIn(User $user): void
    {
        if (! $user->canApplyAsPartner($this->partnerRole)) {
            $this->redirectRoute(
                $this->isHotel() ? 'hotel.dashboard' : ($this->isOrganiser() ? 'organiser.dashboard' : ($this->isHallOwner() || $this->isHomeOwner() || $this->isVehicleOwner() ? 'venue.dashboard' : ($this->isSeller() && ! $user->canApplyAsPartner($this->partnerRole) ? 'seller.dashboard'
                    : ($user->providerProfile()->exists() ? 'provider.dashboard'
                    : ($user->fieldWorkerProfile?->hasCapability('parcel_rider') ? 'rider.dashboard' : 'customer.home'))))),
                navigate: true,
            );

            return;
        }

        $this->existingUserName = (string) $user->name;
        $this->phone = (string) $user->phone;
    }

    /** Signed in: the application is for this account, so the number is always the account's own. */
    private function signedInPhone(): ?string
    {
        return ! $this->assisted && auth()->guard('web')->check() ? (string) auth()->user()->phone : null;
    }

    /** Assisted sign-up: the number typed is the associate's own (it must be the owner's). */
    private function isAssociatesOwnNumber(string $national): bool
    {
        return $this->assisted && PhoneNumber::national((string) auth()->user()?->phone) === $national;
    }

    public function isRider(): bool
    {
        return $this->partnerRole === 'parcel';
    }

    /** A shop or a restaurant: both are a Store on the seller portal (Food F5). */
    public function isSeller(): bool
    {
        return in_array($this->partnerRole, ['commerce', 'food'], true);
    }

    public function isRestaurant(): bool
    {
        return $this->partnerRole === 'food';
    }

    /** Hotels H1: a hotel, lodge or stay host (an Accommodation waiting for approval). */
    public function isHotel(): bool
    {
        return $this->partnerRole === 'hotel';
    }

    /** Events E1: an event organiser (an EventOrganiser waiting for approval). */
    public function isOrganiser(): bool
    {
        return $this->partnerRole === 'events';
    }

    /** Function halls R1: a hall owner (a Hall as a draft until sent for review). */
    public function isHallOwner(): bool
    {
        return $this->partnerRole === 'halls';
    }

    /** Property for rent (2026-11-14): a property owner (a HouseListing as a draft until sent for review). */
    public function isHomeOwner(): bool
    {
        return $this->partnerRole === 'homes';
    }

    /** Vehicles for rent (2026-11-18): a vehicle owner (a VehicleListing as a draft until sent for review). */
    public function isVehicleOwner(): bool
    {
        return $this->partnerRole === 'vehicles';
    }

    /** The /partners card for this role still hands off to sign-up (it can close again, e.g. parcel prices cleared). */
    private function roleTakesSignUps(string $role): bool
    {
        return (bool) (collect(\App\Support\PartnerPage\PartnerPageData::roles())->firstWhere('code', $role)['hands_off'] ?? false);
    }

    /** kyc_document_requirements.applicable_type for this sign-up. */
    /** The document list for the business being signed up (partners part B: each kind of business has its own). */
    private function documentsFor(): string
    {
        return match (true) {
            $this->isRider() => 'field_worker',
            $this->isHotel() => 'hotel',
            $this->isOrganiser() => 'organiser',
            $this->isHallOwner() => 'hall',
            $this->isHomeOwner() => 'home',
            $this->isVehicleOwner() => 'vehicle',
            $this->isRestaurant() => 'restaurant',
            $this->isSeller() => 'shop',
            default => 'provider',
        };
    }

    // ─────────────────────────── Phone step ──────────────────────────────

    public function requestPhoneCode(): void
    {
        $this->reset('error', 'status');

        $this->phone = $this->signedInPhone() ?? $this->phone;
        $this->validate([
            'phone' => ['required', 'string', 'min:6', 'max:20', 'regex:/^[0-9+][0-9 \-]*$/'],
        ], ['phone.regex' => 'Enter a valid mobile number.']);

        if (! PhoneNumber::looksValid($this->phone)) {
            $this->addError('phone', 'Enter a valid 10-digit mobile number.');

            return;
        }

        // Cheap pre-send guard: a number that already belongs to an account
        // is refused by phoneTokenReceived() anyway (and by
        // RegisterProviderAction after that), but only once a full Firebase
        // OTP round-trip has been spent to reach it. Check the typed number
        // here, before any SMS goes out, so an already-registered applicant
        // is told to sign in immediately. Same national-digit shape those
        // later checks use.
        if ($this->isAssociatesOwnNumber(PhoneNumber::national($this->phone))) {
            $this->addError('phone', 'Enter the owner\'s mobile number, not yours.');

            return;
        }
        if ($this->takenByAnotherPartner(PhoneNumber::national($this->phone))) {
            $this->addError('phone', $this->assisted ? 'This number already has a shop or partner account. The owner can sign in with it.' : 'An account with this mobile number already exists. Please sign in instead.');

            return;
        }

        if ($this->isThrottled('provider-reg-phone', $this->phone, maxPerIdentifier: SiteControls::otpPerMobile())) {
            return;
        }
        $this->hitThrottle('provider-reg-phone', $this->phone, SiteControls::windowSeconds());

        // Ask the browser to run Firebase signInWithPhoneNumber. The step
        // advances to code entry only once the SMS has really gone out
        // (#[On('firebase-phone-otp-sent')]); a failure comes back as
        // 'firebase-error' and leaves the user here with one honest error
        // instead of a "code sent" banner sitting next to it. In tests
        // (no JS) phoneTokenReceived() is called directly and this
        // handshake is bypassed.
        $this->dispatch('firebase-send-phone-otp', phone: PhoneNumber::e164($this->phone));
        $this->status = 'Sending a verification code to '.PhoneNumber::e164($this->phone).'…';
    }

    /** customer-auth.js confirms signInWithPhoneNumber actually sent the SMS. */
    #[On('firebase-phone-otp-sent')]
    public function phoneOtpSent(): void
    {
        if (blank($this->verifiedPhoneE164)) {
            $this->step = 'verify_phone';
            $this->error = '';
            $this->status = 'Enter the code we sent to '.PhoneNumber::e164($this->phone).'.';
        }
    }

    #[On('firebase-error')]
    public function firebaseError(string $message): void
    {
        $this->error = $message;
        // Clear any optimistic "sending…" / "code sent" line so the user
        // sees a single failure, not a green confirmation beside a red error.
        $this->status = '';
    }

    /** Invoked with the Firebase ID token once the SMS code is confirmed client-side. */
    #[On('firebase-phone-token')]
    public function phoneTokenReceived(string $idToken, FirebaseTokenVerifier $firebase): void
    {
        $this->reset('error');

        try {
            $identity = $firebase->verify($idToken);
        } catch (FirebaseAuthException $e) {
            report($e);
            $this->error = 'Could not verify that code. Request a new one.';

            return;
        }

        if (! $identity->isPhoneProvider() || blank($identity->phoneNumber)) {
            $this->error = 'That verification did not include a mobile number.';

            return;
        }

        // Fail fast: a number that already belongs to an account cannot be
        // registered again (RegisterProviderAction rejects it at submit
        // with AccountAlreadyExistsException). Catch it here, the moment
        // the number is proven, so the applicant never fills in a detail or
        // uploads a document against a number they can't use. Same
        // `phone` shape the Action checks — national digits.
        $national = PhoneNumber::national($identity->phoneNumber);
        if (($own = $this->signedInPhone()) !== null && PhoneNumber::national($own) !== $national) {
            $this->error = 'Verify the mobile number of the account you are signed in with.';
            $this->step = 'phone';

            return;
        }
        if ($this->isAssociatesOwnNumber($national)) {
            $this->error = 'Enter the owner\'s mobile number, not yours.';
            $this->step = 'phone';

            return;
        }
        if ($this->takenByAnotherPartner($national)) {
            $this->error = 'An account with this mobile number already exists. Please sign in instead.';
            $this->step = 'phone';

            return;
        }

        $existing = User::where('phone', $national)->first();
        $this->existingUserId = $existing?->id;
        $this->existingUserName = (string) $existing?->name;

        $this->verifiedPhoneE164 = $identity->phoneNumber;
        $this->phoneFirebaseUid = $identity->uid;
        $this->step = 'details';
        $this->status = $existing
            ? 'Mobile number verified. It already has a customer account, so your application joins that account. Fill in the rest to finish.'
            : 'Mobile number verified. Fill in your details to finish.';
        $this->saveLead($national);
    }

    /** The lead /partners would have saved: a proven number, so nobody can leave someone else's. Never stops the sign-up. */
    private function saveLead(string $national): void
    {
        if (! $this->direct) {
            return;
        }
        rescue(function () use ($national) {
            $before = PartnerLead::query()->where('phone', $national)->where('role', $this->partnerRole)->first(['name', 'city']);
            $lead = PartnerLead::capture([
                'name' => mb_substr(trim($this->name) ?: ($this->existingUserName ?: ($before?->name ?: 'Name not given yet')), 0, 120),
                'phone' => $national,
                'city' => $this->cityPrefill ?: (string) $before?->city,
                'role' => $this->partnerRole,
                'status' => PartnerLead::STATUS_HANDED_OFF,
                'consent_text' => P::text('form.consent_text'), // shown under the "Send verification code" button
                'acquisition' => AcquisitionContext::current(),
                'source' => 'add_button',
            ]);
            $this->leadId = $lead->id;
            if ($lead->wasRecentlyCreated) {
                app(\App\Services\AdminInbox::class)->partnerLead($lead);
            }
        });
    }

    /** The name is typed after the code: put it on the lead, so the team knows whom to call. */
    public function updatedName(): void
    {
        $name = mb_substr(trim($this->name), 0, 120);
        if ($this->direct && $this->leadId && filled($this->verifiedPhoneE164) && mb_strlen($name) >= 2) {
            PartnerLead::whereKey($this->leadId)->where('phone', PhoneNumber::national($this->verifiedPhoneE164))->update(['name' => $name]);
        }
    }

    public function changePhone(): void
    {
        if ($this->signedInPhone() !== null) {
            return;
        }

        $this->reset('error', 'status', 'verifiedPhoneE164', 'phoneFirebaseUid', 'existingUserId', 'existingUserName');
        if ($this->direct) {
            $this->leadId = null; // the next number gets its own lead
        }
        $this->step = 'phone';
    }

    /** The number has an account that cannot apply here: already a partner, suspended, or staff. A plain customer can (D10). */
    private function takenByAnotherPartner(string $national): bool
    {
        $user = User::where('phone', $national)->first();

        return $user !== null && ! $user->canApplyAsPartner($this->partnerRole);
    }

    // ─────────────────────── Address / coverage ──────────────────────────

    /**
     * Wired to the shared [data-locate-address] button through
     * cfWireLocateButton (resources/js/geolocation.js) — the same contract
     * the customer add-address form uses. The franchise / zone is resolved
     * from the pin itself, never accepted from the client; an
     * out-of-coverage pin is recorded, not rejected (D3).
     *
     * A geolocation failure never reaches this method: the browser's error
     * callback restores the button and reveals a visible "type your address
     * instead" message (the same pattern as the customer location picker),
     * and submitApplication() then accepts the typed address on its own.
     */
    public function useCurrentLocationForNewAddress(float $lat, float $lng): void
    {
        $this->reset('error');

        validator(
            ['lat' => $lat, 'lng' => $lng],
            ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']],
        )->validate();

        $this->lat = $lat;
        $this->lng = $lng;
        $this->resolveZoneFromPin();
    }

    private function resolveZoneFromPin(): void
    {
        $zone = app(CustomerLocationContext::class)->nearestCoveringZone((float) $this->lat, (float) $this->lng);

        if ($zone) {
            $this->resolvedZoneId = $zone->id;
            $this->resolvedZoneName = $zone->name;
            $this->outOfCoverage = false;

            return;
        }

        // Out of coverage: keep the applicant moving (D3). Attach to the
        // nearest zone by raw distance purely so the row has a franchise to
        // land in (providers.franchise_id is NOT NULL) and flag it so the
        // reviewing operator confirms / relocates the placement — the
        // registration_lat/lng stored on submit give them the exact spot.
        $nearest = $this->nearestZoneIgnoringRadius((float) $this->lat, (float) $this->lng);
        $this->resolvedZoneId = $nearest?->id;
        $this->resolvedZoneName = $nearest?->name;
        $this->outOfCoverage = true;
    }

    private function nearestZoneIgnoringRadius(float $lat, float $lng): ?Zone
    {
        $dispatch = app(DispatchService::class);

        return Zone::query()
            ->where('is_active', true)
            ->whereNotNull('center_lat')->whereNotNull('center_lng')
            ->get()
            ->sortBy(fn (Zone $z) => $dispatch->haversineKm($lat, $lng, (float) $z->center_lat, (float) $z->center_lng))
            ->first();
    }

    /**
     * D3 fallback for when no pin resolved to a zone at all (the geolocation
     * button failed, was declined, or was never tapped). The application
     * still has to land somewhere — providers.franchise_id is NOT NULL — so
     * attach it to any active zone that has a franchise, purely as a holding
     * place. outOfCoverage is set and registration_address is stored, so the
     * reviewing operator relocates it. Null only if the platform has no
     * active, franchised zone configured at all.
     */
    private function anyActiveZoneForManualPlacement(): ?Zone
    {
        return Zone::query()
            ->where('is_active', true)
            ->whereNotNull('franchise_id')
            ->orderBy('id')
            ->first();
    }

    // ─────────────────────────── Finish ──────────────────────────────────

    public function submitApplication(RegisterProviderAction $register, KycDocumentService $kyc, CreateParcelRiderAction $riders, RegisterSellerAction $sellers, RegisterHotelAction $hotels, RegisterOrganiserAction $organisers, RegisterHallAction $hallOwners, RegisterHomeOwnerAction $homeOwners, RegisterVehicleOwnerAction $vehicleOwners): void
    {
        $this->reset('error', 'status');

        // One-page form: the details/address/KYC fields are filled while the
        // OTP is still in flight, so submit is gated on the *proven number*
        // alone, not on a view step. verifiedPhoneE164 is #[Locked] and only
        // ever set by phoneTokenReceived() after a server-side token verify.
        if (blank($this->verifiedPhoneE164)) {
            $this->error = 'Verify your mobile number first.';

            return;
        }

        if ($this->isThrottled('provider-reg-submit', $this->verifiedPhoneE164, maxPerIdentifier: SiteControls::submitPerMobile(), maxPerIp: 20)) {
            return;
        }

        $requirements = $kyc->requirementsFor($this->documentsFor(), $this->resolvedCountryId());
        $requiredTypes = $requirements->where('is_required', true)->pluck('document_type');

        // An existing customer keeps their account's name, email and password; only a new account needs them.
        $existing = $this->existingUserId ? User::find($this->existingUserId) : null;
        $this->validate([
            ...($existing ? [] : [
                'name' => ['required', 'string', 'min:2', 'max:255'],
                ...(SiteControls::askPasswordAtSignup() && ! $this->assisted ? ['password' =>['required', 'string', 'min:8', 'max:255', 'confirmed']] : []),
                'email' => ['nullable', 'email', 'max:255'],
            ]),
            'address' => ['required', 'string', 'min:6', 'max:500'],
            ...($this->isSeller() || $this->isHotel() || $this->isOrganiser() || $this->isHallOwner() ? ['storeName' => ['required', 'string', 'min:2', 'max:120']] : []),
            ...($this->isHotel() ? ['hotelType' => ['required', 'string', \Illuminate\Validation\Rule::in(RegisterHotelAction::joinableTypes()->pluck('slug')->all())]] : []),
            ...($this->isRestaurant() ? ['fssaiNumber' => [\App\Support\FoodSettings::on('food.fssai_at_signup') ? 'required' : 'nullable', 'regex:/^\d{14}$/']] : []),
            ...($this->isRider() ? [
                'riderVehicle' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Parcel\ParcelSettings::VEHICLES))],
                'vehicleNumber' => [\App\Services\Parcel\ParcelSettings::isGoodsVehicle($this->riderVehicle) ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 \-]{4,20}$/'],
            ] : []),
            'terms' => ['accepted'],
            'documents' => ['array'],
            'documents.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:20480'],
            'skills' => array_values(array_filter([
                'nullable',
                'array',
                SiteControls::servicesMax() > 0 ? 'max:'.SiteControls::servicesMax() : null,
            ])),
            'skills.*' => ['integer'],
        ], [
            'skills.max' => 'Choose up to '.SiteControls::servicesMax().' services.',
            'terms.accepted' => 'Please accept the partner terms to continue.',
            'password.confirmed' => 'The two passwords do not match.',
            'address.required' => $this->isVehicleOwner() ? 'Enter the area where the vehicle is parked.' : ($this->isHomeOwner() ? 'Enter the address of the property.' : ($this->isHallOwner() ? 'Enter your hall address.' : ($this->isOrganiser() ? 'Enter your office or home address.' : ($this->isHotel() ? 'Enter your hotel address.' : ($this->isRestaurant() ? 'Enter your restaurant address.' : ($this->isSeller() ? 'Enter your shop address.' : 'Enter your work address.')))))),
            'storeName.required' => $this->isHallOwner() ? 'Enter your hall name.' : ($this->isOrganiser() ? 'Enter your organiser or company name.' : ($this->isHotel() ? 'Enter your hotel name.' : ($this->isRestaurant() ? 'Enter your restaurant name.' : 'Enter your shop name.'))),
            'hotelType.required' => 'Choose the kind of stay you run.',
            'hotelType.in' => 'Choose the kind of stay you run.',
            'fssaiNumber.required' => 'Enter your FSSAI licence number. Food businesses need one by law.',
            'fssaiNumber.regex' => 'The FSSAI licence number is 14 digits.',
            'riderVehicle.required' => 'Choose the vehicle you drive.',
            'riderVehicle.in' => 'Choose the vehicle you drive.',
            'vehicleNumber.required' => 'Enter the number on your vehicle\'s number plate.',
            'vehicleNumber.regex' => 'Enter the number plate as it is written, e.g. AP 26 TA 1234.',
        ]);

        // Only real, active, customer-visible categories count — the array is client-editable state.
        // "Required" never blocks when no category is published yet — there would be nothing to tick.
        // A delivery rider offers no service categories: the step does not apply.
        $offerable = (SiteControls::servicesStep() === 'hidden' || $this->isRider() || $this->isSeller() || $this->isHotel() || $this->isOrganiser() || $this->isHallOwner() || $this->isHomeOwner() || $this->isVehicleOwner()) ? collect() : $this->offerableCategories();
        $skillIds = $offerable->whereIn('id', array_map('intval', $this->skills))->pluck('id')->values()->all();
        if (SiteControls::servicesStep() === 'required' && $offerable->isNotEmpty() && $skillIds === []) {
            $this->addError('skills', 'Choose at least one service you offer.');
        }

        // Assisted sign-up: the owner uploads their own KYC later, from their own phone.
        foreach (! $this->assisted && SiteControls::documentsAtSignup($this->partnerRole) ? $requiredTypes : [] as $type) {
            if (! isset($this->documents[$type])) {
                $this->addError('documents.'.$type, 'This document is required.');
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        // Location routing. Decision D3: a coverage problem NEVER blocks the
        // application. A resolved pin (covering, or nearest-by-distance)
        // routes it directly; anything less — the geolocation button failed,
        // was declined, or was never tapped — still goes through on the
        // typed address alone, attached to a holding zone and flagged
        // out-of-coverage for an operator to place by hand. The one hard
        // stop left is "there is no active service area at all to attach
        // to", and even then we name which piece is missing rather than
        // return one catch-all line.
        $zone = $this->resolvedZoneId
            ? Zone::where('is_active', true)->find($this->resolvedZoneId)
            : null;

        if (! $zone) {
            $zone = $this->anyActiveZoneForManualPlacement();

            if (! $zone) {
                $missing = [];
                if (blank($this->address)) {
                    $missing[] = 'a work address';
                }
                if ($this->lat === null || $this->lng === null) {
                    $missing[] = 'a location pin';
                }
                if ($this->resolvedZoneId === null) {
                    $missing[] = 'a matching service area';
                }

                $this->error = 'We can’t route your application yet — it needs '
                    .Arr::join($missing, ', ', ' and ')
                    .'. Try “Use my current location” again, or come back shortly.';

                return;
            }

            // Typed address, no usable pin: accepted, but flagged so an
            // operator confirms the placement (D3).
            $this->outOfCoverage = true;
        }

        $this->hitThrottle('provider-reg-submit', $this->verifiedPhoneE164, SiteControls::windowSeconds());

        $providerId = null;
        try {
            if ($existing === null && $this->existingUserId !== null) {
                throw new AccountAlreadyExistsException('mobile number');
            }
            if ($this->isVehicleOwner()) {
                DB::transaction(function () use ($vehicleOwners, $kyc, $zone, $requirements, $existing, &$providerId) {
                    $listing = $vehicleOwners->execute(
                        zone: $zone,
                        existing: $existing,
                        registration: ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'out_of_coverage' => $this->outOfCoverage],
                        name: $this->name,
                        nationalPhone: PhoneNumber::national($this->verifiedPhoneE164),
                        email: filled($this->email) ? $this->email : null,
                        plainPassword: filled($this->password) ? $this->password : null,
                    );
                    $provider = $listing->provider;
                    $providerId = $provider->id;

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($provider, $req->document_type, $file, $provider->user, 'self');
                        }
                    }
                });
            } elseif ($this->isHomeOwner()) {
                DB::transaction(function () use ($homeOwners, $kyc, $zone, $requirements, $existing, &$providerId) {
                    $listing = $homeOwners->execute(
                        zone: $zone,
                        existing: $existing,
                        registration: ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'out_of_coverage' => $this->outOfCoverage],
                        name: $this->name,
                        nationalPhone: PhoneNumber::national($this->verifiedPhoneE164),
                        email: filled($this->email) ? $this->email : null,
                        plainPassword: filled($this->password) ? $this->password : null,
                    );
                    $provider = $listing->provider;
                    $providerId = $provider->id;

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($provider, $req->document_type, $file, $provider->user, 'self');
                        }
                    }
                });
            } elseif ($this->isHallOwner()) {
                DB::transaction(function () use ($hallOwners, $kyc, $zone, $requirements, $existing, &$providerId) {
                    $hall = $hallOwners->execute(
                        zone: $zone,
                        hallName: trim($this->storeName),
                        existing: $existing,
                        registration: ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'out_of_coverage' => $this->outOfCoverage],
                        name: $this->name,
                        nationalPhone: PhoneNumber::national($this->verifiedPhoneE164),
                        email: filled($this->email) ? $this->email : null,
                        plainPassword: filled($this->password) ? $this->password : null,
                    );
                    $provider = $hall->provider;
                    $providerId = $provider->id;

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($provider, $req->document_type, $file, $provider->user, 'self');
                        }
                    }
                });
            } elseif ($this->isOrganiser()) {
                DB::transaction(function () use ($organisers, $kyc, $zone, $requirements, $existing, &$providerId) {
                    $organiser = $organisers->execute(
                        zone: $zone,
                        organiserName: trim($this->storeName),
                        existing: $existing,
                        registration: ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'out_of_coverage' => $this->outOfCoverage],
                        name: $this->name,
                        nationalPhone: PhoneNumber::national($this->verifiedPhoneE164),
                        email: filled($this->email) ? $this->email : null,
                        plainPassword: filled($this->password) ? $this->password : null,
                    );
                    $provider = $organiser->provider;
                    $providerId = $provider->id;

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($provider, $req->document_type, $file, $provider->user, 'self');
                        }
                    }
                });
            } elseif ($this->isHotel()) {
                DB::transaction(function () use ($hotels, $kyc, $zone, $requirements, $existing, &$providerId) {
                    $hotel = $hotels->execute(
                        zone: $zone,
                        hotelName: trim($this->storeName),
                        typeSlug: $this->hotelType,
                        existing: $existing,
                        registration: ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'out_of_coverage' => $this->outOfCoverage],
                        name: $this->name,
                        nationalPhone: PhoneNumber::national($this->verifiedPhoneE164),
                        email: filled($this->email) ? $this->email : null,
                        plainPassword: filled($this->password) ? $this->password : null,
                    );
                    $provider = $hotel->provider;
                    $providerId = $provider->id;

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($provider, $req->document_type, $file, $provider->user, 'self');
                        }
                    }
                });
            } elseif ($this->isSeller()) {
                DB::transaction(function () use ($sellers, $kyc, $zone, $requirements, $existing, &$providerId) {
                    $store = $sellers->execute(
                        zone: $zone,
                        storeName: trim($this->storeName),
                        existing: $existing,
                        registration: ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'out_of_coverage' => $this->outOfCoverage],
                        name: $this->name,
                        nationalPhone: PhoneNumber::national($this->verifiedPhoneE164),
                        email: filled($this->email) ? $this->email : null,
                        plainPassword: filled($this->password) && ! $this->assisted ? $this->password : null,
                        module: $this->isRestaurant() ? \App\Support\Modules::FOOD : \App\Support\Modules::COMMERCE,
                        fssaiNumber: $this->isRestaurant() ? trim($this->fssaiNumber) : null,
                        fieldAssociateId: $this->fieldAssociateId,
                        assistedByAssociate: $this->assisted,
                    );
                    $provider = $store->provider;
                    $providerId = $provider->id;

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($provider, $req->document_type, $file, $provider->user, 'self');
                        }
                    }
                });
            } elseif ($this->isRider()) {
                DB::transaction(function () use ($riders, $kyc, $zone, $requirements, $existing) {
                    $registration = ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'out_of_coverage' => $this->outOfCoverage,
                        'vehicle_type' => $this->riderVehicle, 'vehicle_number' => $this->vehicleNumber];
                    $rider = $existing ? $riders->registerExistingCustomer($zone, $existing, $registration) : $riders->registerApplicant(
                        zone: $zone,
                        name: $this->name,
                        nationalPhone: PhoneNumber::national($this->verifiedPhoneE164),
                        email: filled($this->email) ? $this->email : null,
                        plainPassword: filled($this->password) ? $this->password : null,
                        registration: $registration,
                    );

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($rider, $req->document_type, $file, $rider->user, 'self');
                        }
                    }
                });
            } else {
                DB::transaction(function () use ($register, $kyc, $zone, $requirements, $skillIds, $existing, &$providerId) {
                    $registration = ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng];
                    $provider = $existing ? $register->forExistingCustomer($existing, $zone->franchise_id, $zone->id, $registration, $skillIds) : $register->execute(
                        name: $this->name,
                        phone: PhoneNumber::national($this->verifiedPhoneE164),
                        franchiseId: $zone->franchise_id,
                        zoneId: $zone->id,
                        plainPassword: filled($this->password) ? $this->password : null,
                        email: filled($this->email) ? $this->email : null,
                        phoneVerified: true,
                        registration: $registration,
                        skills: $skillIds,
                    );

                    $providerId = $provider->id;

                    foreach ($requirements as $req) {
                        $file = $this->documents[$req->document_type] ?? null;
                        if ($file) {
                            $kyc->upload($provider, $req->document_type, $file, $provider->user, 'self');
                        }
                    }
                });
            }
        } catch (AccountAlreadyExistsException $e) {
            $this->error = 'An account with this mobile number already exists. Please sign in instead.';

            return;
        }

        // Field associates: one link visit credits one shop; the next shop needs the associate's link again.
        session()->forget([\App\Http\Controllers\FieldAssociateLinkController::SESSION_KEY, \App\Http\Controllers\FieldAssociateAssistController::SESSION_KEY]);

        \App\Models\PartnerLead::markConverted($this->leadId, PhoneNumber::national($this->verifiedPhoneE164), $providerId, $this->partnerRole);

        $this->clearThrottle('provider-reg-phone', $this->phone);
        $this->clearThrottle('provider-reg-submit', $this->verifiedPhoneE164);

        // Join in 2 minutes (owner 2026-11-12): the mobile number is already proven by its code, so the new partner is
        // signed in and goes straight to "Finish joining" (documents, then their menu / products / rooms / services).
        // Approval still needs every required document; nothing is offered to customers before it.
        $this->submitted = true;
        $this->reset('password', 'password_confirmation', 'documents');
        $joined = User::where('phone', PhoneNumber::national($this->verifiedPhoneE164))->first();
        // Assisted sign-up: the associate is signed in and stays signed in; the owner signs in later on their own phone.
        if (! $this->assisted && ! auth()->check() && $joined && $joined->status === 'active') {
            \Illuminate\Support\Facades\Auth::guard('web')->login($joined, \App\Support\NativeApp::inApp());
            session()->regenerate();
        }
        // Partners part B: "Welcome — go live" (email / app message). A message that cannot be sent never stops the sign-up.
        if ($joined) {
            rescue(fn () => $joined->notify(new \App\Notifications\KycNotification('joined',
                \App\Notifications\Support\ChannelResolver::resolve(array_filter(['zone_id' => $zone->id, 'franchise_id' => $zone->franchise_id])),
                $this->isRider() ? ['app' => 'rider'] : [])));
        }
    }

    /** The categories an applicant can offer: the same active service categories customers browse. */
    private function offerableCategories(): \Illuminate\Support\Collection
    {
        return app(ServiceCatalogQuery::class)->categories()->get(['id', 'name', 'slug', 'image', 'color', 'module']);
    }

    private function resolvedCountryId(): ?int
    {
        if (! $this->resolvedZoneId) {
            return null;
        }

        return Zone::with('franchise')->find($this->resolvedZoneId)?->franchise?->country_id;
    }

    public function render()
    {
        $requirements = app(KycDocumentService::class)->requirementsFor($this->documentsFor(), $this->resolvedCountryId());

        $servicesStep = ($this->isRider() || $this->isSeller() || $this->isHotel() || $this->isOrganiser() || $this->isHallOwner() || $this->isHomeOwner() || $this->isVehicleOwner()) ? 'hidden' : SiteControls::servicesStep();

        return view('livewire.provider.auth.register', [
            'requirements' => $requirements,
            'isRider' => $this->isRider(),
            'isSeller' => $this->isSeller(),
            'isRestaurant' => $this->isRestaurant(),
            'isHotel' => $this->isHotel(),
            'isOrganiser' => $this->isOrganiser(),
            'isHallOwner' => $this->isHallOwner(),
            'isHomeOwner' => $this->isHomeOwner(),
            'isVehicleOwner' => $this->isVehicleOwner(),
            'hotelTypes' => $this->isHotel() ? RegisterHotelAction::joinableTypes() : collect(),
            'fssaiRequired' => $this->isRestaurant() && \App\Support\FoodSettings::on('food.fssai_at_signup'),
            'servicesStep' => $servicesStep,
            'servicesMax' => SiteControls::servicesMax(),
            'askPassword' => SiteControls::askPasswordAtSignup() && ! $this->assisted,
            'docsAtSignup' => SiteControls::documentsAtSignup($this->partnerRole) && ! $this->assisted,
            'leadConsent' => $this->direct ? P::text('form.consent_text') : '',
            'lockPhone' => auth()->guard('web')->check() && ! $this->assisted,
            'serviceCategories' => $servicesStep === 'hidden' ? collect() : $this->offerableCategories(),
        ])
            ->layout('components.layouts.provider', ['title' => $this->isRider() ? 'Become a delivery rider' : ($this->isVehicleOwner() ? 'List your vehicle for rent' : ($this->isHomeOwner() ? 'List your property for rent' : ($this->isHallOwner() ? 'List your function hall' : ($this->isOrganiser() ? 'Sell tickets for your events' : ($this->isHotel() ? 'List your hotel' : ($this->isRestaurant() ? 'Add your restaurant' : ($this->isSeller() ? 'Open your shop' : 'Become a partner')))))))]);
    }
}
