<?php

namespace App\Livewire\Partner;

use App\Models\FieldWorker;
use App\Models\Provider;
use App\Services\Kyc\KycDocumentService;
use App\Support\Partners\MyDocuments;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * "Go live" (owner 2026-11-12: "every business should feel very easy to join"). A partner applies in about two
 * minutes (mobile code, name, business, address); this page is the one checklist for the rest, for every kind of
 * partner: 1. applied ✓  2. documents (upload here, any time)  3. set up (menu / products / rooms / services)
 * 4. approval. Approval still needs every required document (ReviewProviderKycAction / ReviewFieldWorkerKycAction);
 * documents go through the one KycDocumentService, so admins review them exactly as before.
 */
class Join extends Component
{
    use WithFileUploads;

    /** Staged uploads keyed "provider.id_proof" / "rider.id_proof". */
    public array $files = [];

    public string $notice = '';

    public string $error = '';

    /** Shown right under the "help me" button (it sits at the bottom of the page). */
    public string $helpNotice = '';

    public function mount(): void
    {
        abort_unless($this->provider() || $this->rider(), 404);
    }

    private function provider(): ?Provider
    {
        return MyDocuments::provider(auth()->user());
    }

    private function rider(): ?FieldWorker
    {
        return MyDocuments::rider(auth()->user());
    }

    /** Upload one document as soon as it is picked: no separate save button. */
    public function updatedFiles($value, string $key): void
    {
        $this->reset('notice', 'error');
        [$who, $type] = array_pad(explode('.', $key, 2), 2, '');
        $subject = $who === 'rider' ? $this->rider() : ($who === 'provider' ? $this->provider() : null);
        $kyc = app(KycDocumentService::class);
        $allowed = $subject ? $kyc->requirementsForSubject($subject, $subject->franchise?->country_id)->pluck('document_type') : collect();
        if (! $subject || ! $allowed->contains($type)) {
            $this->error = 'That document is not on your list.';

            return;
        }
        // Owner 2026-11-26: the ID card photo goes on a card, so a picture only (no PDF).
        $mimes = $type === \App\Services\Partners\IdCardService::PHOTO ? 'mimes:jpg,jpeg,png' : 'mimes:jpg,jpeg,png,pdf';
        $this->validate(["files.$who.$type" => ['file', $mimes, 'max:20480']], [
            "files.$who.$type.mimes" => $type === \App\Services\Partners\IdCardService::PHOTO ? 'Please send a photo (JPG or PNG).' : 'Please send a photo (JPG or PNG) or a PDF.',
            "files.$who.$type.max" => 'This file is too big. Take a new photo, or send a smaller file.',
        ], ["files.$who.$type" => $type === \App\Services\Partners\IdCardService::PHOTO ? 'photo' : 'document']);
        $before = $subject->currentDocuments()->where('type', $type)->first();
        if ($before?->status === 'approved') {
            $this->error = 'That document is already approved.';

            return;
        }
        if ($problem = $kyc->sameFileProblem($subject, $type, $this->files[$who][$type])) {
            unset($this->files[$who][$type]);
            $this->addError("files.$who.$type", $problem);

            return;
        }
        $missingBefore = count($kyc->missingRequiredForSubmission($subject, $subject->franchise?->country_id));
        try {
            $kyc->upload($subject, $type, $this->files[$who][$type], auth()->user(), 'self');
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }
        unset($this->files[$who][$type]);
        $this->notice = 'Uploaded. We check it and tell you if anything is wrong.';

        $allIn = count($kyc->missingRequiredForSubmission($subject, $subject->franchise?->country_id)) === 0;
        // Already approved and asked to send one again: only the team needs to know.
        if ($subject->kyc_status === 'approved') {
            if ($allIn && ($missingBefore > 0 || $before?->status === 'rejected')) {
                app(\App\Services\AdminInbox::class)->partnerDocumentsIn($subject);
            }

            return;
        }

        // The last required document just arrived: "We have your documents" (once — only on this transition).
        if ($missingBefore > 0 && $allIn) {
            $this->notice = 'All your documents are in. We are checking them now.';
            rescue(fn () => auth()->user()->notify(new \App\Notifications\KycNotification('documents_in',
                \App\Notifications\Support\ChannelResolver::resolve(array_filter(['franchise_id' => $subject->franchise_id])),
                $subject instanceof FieldWorker ? ['app' => 'rider'] : [])));
            app(\App\Services\AdminInbox::class)->partnerDocumentsIn($subject);
        }
    }

    /** The file never reached us (weak internet, or far too big): plain words under that document, not "files.provider.id_proof failed". */
    public function _uploadErrored($name, $errorsInJson, $isMultiple)
    {
        $this->dispatch('upload:errored', name: $name)->self();

        throw \Illuminate\Validation\ValidationException::withMessages([$name => $errorsInJson
            ? 'This file is too big. Take a new photo, or send a smaller file.'
            : 'The upload stopped. Check your internet and tap Upload again.']);
    }

    /** @return list<array{key: string, title: string, subject: Provider|FieldWorker, rows: \Illuminate\Support\Collection, missing: int, status: string}> */
    private function groups(): array
    {
        return MyDocuments::groups(auth()->user());
    }

    /**
     * "Help me join" (partners part B): the partner asks for a call; it lands in Admin → Partner leads as a new lead
     * ("Asked for a call"), where the team already calls applicants. One request a day is enough.
     */
    public function helpMe(): void
    {
        $this->reset('notice', 'error');
        $u = auth()->user();
        $role = match (true) {
            $u->holdsPartnerRole('hotel') => 'hotel', $u->holdsPartnerRole('events') => 'events', $u->holdsPartnerRole('halls') => 'halls', $u->holdsPartnerRole('homes') => 'homes', $u->holdsPartnerRole('vehicles') => 'vehicles', $u->holdsPartnerRole('food') => 'food', $u->holdsPartnerRole('commerce') => 'commerce',
            default => $this->joiningAsRider() ? 'parcel' : 'service',
        };
        $phone = \App\Support\PhoneNumber::national((string) $u->phone);
        $recent = \App\Models\PartnerLead::where('phone', $phone)->where('role', $role)->where('source', 'help_me_join')
            ->where('status', \App\Models\PartnerLead::STATUS_NEW)->where('updated_at', '>', now()->subDay())->exists();
        if (! $recent) {
            $franchise = $this->provider()?->franchise ?? $this->rider()?->franchise;
            $lead = \App\Models\PartnerLead::capture([
                'name' => (string) $u->name, 'phone' => $phone, 'city' => (string) ($franchise?->city?->name ?? ''), 'role' => $role,
                'status' => \App\Models\PartnerLead::STATUS_NEW, 'consent_text' => 'Asked for a call from Go live', 'acquisition' => null, 'source' => 'help_me_join',
            ]);
            // A converted lead asking again is a fresh request for the team to call.
            $lead->forceFill(['status' => \App\Models\PartnerLead::STATUS_NEW, 'source' => 'help_me_join'])->save();
            app(\App\Services\AdminInbox::class)->partnerLead($lead);
        }
        $this->helpNotice = 'Thank you. Our team will call you on '.$u->phone.' to help you go live.';
    }

    /**
     * Owner 2026-11-20: a service partner turning into a delivery rider asked for a call and it was filed as "Service".
     * The call is about what the person is joining now: the one still waiting for approval, else the newest.
     */
    private function joiningAsRider(): bool
    {
        $rider = $this->rider();
        $provider = $this->provider();
        if (! $rider || ! $provider) {
            return (bool) $rider;
        }
        $riderWaiting = $rider->kyc_status !== 'approved';
        $providerWaiting = $provider->kyc_status !== 'approved';

        return $riderWaiting !== $providerWaiting ? $riderWaiting : $rider->created_at >= $provider->created_at;
    }

    /** "3. Set up" is done once customers would see something: a room with a price, a product or dish, or services. */
    private function setUpDone(): bool
    {
        $u = auth()->user();
        $p = $this->provider();
        $done = [];
        if ($u->holdsPartnerRole('hotel')) {
            $done[] = \App\Models\HotelRoomType::whereHas('accommodation', fn ($q) => $q->where('provider_id', $p?->id))->where('is_active', true)->whereHas('ratePlans', fn ($q) => $q->where('is_active', true))->exists();
        }
        if ($u->holdsPartnerRole('halls')) {
            $done[] = \App\Models\Hall::where('provider_id', $p?->id)->whereIn('status', ['in_review', 'approved'])->exists();
        }
        if ($u->holdsPartnerRole('homes')) {
            $done[] = \App\Models\HouseListing::where('provider_id', $p?->id)->whereIn('status', ['in_review', 'approved'])->exists();
        }
        if ($u->holdsPartnerRole('vehicles')) {
            $done[] = \App\Models\VehicleListing::where('provider_id', $p?->id)->whereIn('status', ['in_review', 'approved'])->exists();
        }
        if ($u->holdsPartnerRole('events')) {
            $done[] = \App\Models\Event::whereHas('organiser', fn ($q) => $q->where('provider_id', $p?->id))->whereHas('ticketTypes')->exists();
        }
        if ($u->holdsPartnerRole('commerce')) {
            $done[] = \App\Models\Product::whereHas('store', fn ($q) => $q->where('provider_id', $p?->id))->where('is_active', true)->exists();
        }
        if ($u->holdsPartnerRole('service')) {
            $done[] = ! empty($p?->skills);
        }

        return $done === [] || ! in_array(false, $done, true);
    }

    /** Where this partner sets up what customers will see. @return list<array{label: string, url: string}> */
    private function setUpLinks(): array
    {
        $u = auth()->user();
        $links = [];
        if ($u->holdsPartnerRole('hotel')) {
            $links[] = ['label' => 'Add your rooms, prices and photos', 'url' => route('hotel.rooms')];
            $links[] = ['label' => 'Hotel details, check-in times and facilities', 'url' => route('hotel.details')];
        }
        if ($u->holdsPartnerRole('halls')) {
            $links[] = ['label' => 'Add your slots, prices and photos, then send your hall for review', 'url' => route('venue.dashboard')];
        }
        if ($u->holdsPartnerRole('vehicles')) {
            $links[] = ['label' => 'Add the price, photos and features, then send your vehicle for review', 'url' => route('venue.dashboard')];
        }
        if ($u->holdsPartnerRole('homes')) {
            $links[] = ['label' => 'Add rent, photos and facilities, then send your property for review', 'url' => route('venue.dashboard')];
        }
        if ($u->holdsPartnerRole('events')) {
            $links[] = ['label' => 'Create your first event and its tickets', 'url' => route('organiser.events')];
            $links[] = ['label' => 'Organiser details', 'url' => route('organiser.details')];
        }
        if ($u->holdsPartnerRole('food')) {
            $links[] = ['label' => 'Add your menu', 'url' => route('seller.products')];
        } elseif ($u->holdsPartnerRole('commerce')) {
            $links[] = ['label' => 'Add your products', 'url' => route('seller.products')];
        }
        if ($u->holdsPartnerRole('service')) {
            $links[] = ['label' => 'Open your partner dashboard', 'url' => route('provider.dashboard')];
        }
        if ($u->holdsPartnerRole('parcel')) {
            $links[] = ['label' => 'Open the rider app', 'url' => route('rider.dashboard')];
        }

        return $links;
    }

    public function render()
    {
        $groups = $this->groups();
        $allDocs = collect($groups)->every(fn ($g) => $g['missing'] === 0);
        $approved = collect($groups)->every(fn ($g) => $g['status'] === 'approved');
        $setUp = $this->setUpDone();

        return view('livewire.partner.join', [
            'groups' => $groups,
            'links' => $this->setUpLinks(),
            'allDocs' => $allDocs,
            'approved' => $approved,
            'setUp' => $setUp,
            'done' => 1 + (int) $allDocs + (int) $setUp + (int) $approved,
            // Owner 2026-12-02: "▶ Watch how", the joining / documents video from Admin → How-to videos (YouTube, loads on tap).
            'howVideo' => $approved ? null : \App\Support\HelpVideos::first($this->provider() ? 'partner' : 'rider', ['documents', 'join']),
        ])->layout($this->portalLayout(), ['title' => 'Go live']);
    }

    /** The partner's own portal frame (hotel, shop / restaurant, rider), never another role's tabs. */
    private function portalLayout(): string
    {
        return \App\Support\Partners\PortalLayout::for(auth()->user());
    }
}
