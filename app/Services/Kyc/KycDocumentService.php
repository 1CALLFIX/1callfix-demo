<?php

namespace App\Services\Kyc;

use App\Models\FieldWorker;
use App\Models\FieldWorkerDocument;
use App\Models\KycDocumentRequirement;
use App\Models\Provider;
use App\Models\ProviderDocument;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Document security overhaul (mission Phase 2). Every upload is validated
 * (MIME + extension whitelist, size cap), stored on the PRIVATE disk under
 * a generated, non-guessable filename (never the original filename — closes
 * the path-traversal/disguised-executable surface at the storage-path
 * level, on top of the MIME/extension whitelist), and creates a NEW row
 * rather than overwriting one — is_current flags which row is the live
 * submission for its type, so resubmission never erases history.
 */
class KycDocumentService
{
    /** Owner 2026-12-28: 10 MB refused ordinary photos of new phones (12 MB); the phone now shrinks them, this is the ceiling. */
    public const DEFAULT_MAX_MB = '20';

    /** The only documents one photo may prove together (an Aadhaar shows both who you are and where you live). */
    private const MAY_SHARE = [['id_proof', 'address_proof'], ['business_proof', 'tax_document', 'trade_licence']];

    /** Whitelist, not a blacklist -- executables/scripts are never reachable regardless of what a client claims its MIME type is. */
    private const ALLOWED_MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    /**
     * @param  Provider|FieldWorker  $subject
     */
    public function upload(
        Provider|FieldWorker $subject,
        string $documentType,
        UploadedFile $file,
        User $actor,
        string $uploadSource = 'self',
        ?User $franchiseStaff = null,
        array $scope = [],
    ): ProviderDocument|FieldWorkerDocument {
        $this->assertValidFile($file, $scope);

        $extension = self::ALLOWED_MIME_TO_EXTENSION[$file->getMimeType()] ?? null;
        if (! $extension) {
            throw new \RuntimeException('Unsupported document file type. Only JPG, PNG, and PDF are accepted.');
        }

        $modelClass = $subject instanceof Provider ? ProviderDocument::class : FieldWorkerDocument::class;
        $ownerColumn = $subject instanceof Provider ? 'provider_id' : 'field_worker_id';
        $folder = $subject instanceof Provider ? 'providers' : 'field-workers';

        $filename = Str::uuid().'.'.$extension;
        $path = "kyc/{$folder}/{$subject->id}/{$documentType}/{$filename}";

        Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));

        // Supersede, never delete — the previous current row for this exact
        // type stays in the table, just no longer "current".
        $modelClass::where($ownerColumn, $subject->id)->where('type', $documentType)->where('is_current', true)
            ->update(['is_current' => false]);

        $document = $modelClass::create([
            $ownerColumn => $subject->id,
            'type' => $documentType,
            'disk_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => filesize($file->getRealPath()) ?: $file->getSize(),
            'status' => 'pending',
            'is_current' => true,
            'uploaded_by' => $actor->id,
            'upload_source' => $uploadSource,
            'franchise_staff_id' => $franchiseStaff?->id,
        ]);

        // A rejected partner who has now sent everything again goes back to the review list (it was a dead end before).
        if ($subject->kyc_status === 'rejected' && $this->missingRequiredForSubmission($subject, $subject->franchise?->country_id) === []) {
            $subject->update(['kyc_status' => 'pending']);
        }

        return $document;
    }

    /**
     * Why this file cannot be this document, or null: the photo we already refused, or the photo already sent as another
     * document (owner 2026-12-28: one Aadhaar photo came in as ID, address and bank proof).
     */
    public function sameFileProblem(Provider|FieldWorker $subject, string $type, UploadedFile $file): ?string
    {
        $hash = null;
        $documents = $subject->currentDocuments()->where('size_bytes', filesize($file->getRealPath()))->get();
        foreach ($documents->sortByDesc(fn ($d) => $d->type === $type) as $doc) {
            if (! $doc->disk_path || ! Storage::disk('local')->exists($doc->disk_path)) {
                continue;
            }
            $hash ??= hash_file('sha256', $file->getRealPath());
            if (hash('sha256', (string) Storage::disk('local')->get($doc->disk_path)) !== $hash) {
                continue;
            }
            if ($doc->type === $type) {
                if ($doc->status === 'rejected') {
                    return 'This is the same photo we could not accept. '.$doc->rejection_reason.' Please send a different one.';
                }
            } elseif ($doc->status !== 'rejected' && ! $this->mayShare($doc->type, $type)) {
                $labels = $this->requirementsForSubject($subject, $subject->franchise?->country_id)->pluck('label', 'document_type');

                return 'You already sent this photo as "'.($labels[$doc->type] ?? str_replace('_', ' ', $doc->type)).'". Please send a photo of: '
                    .(\App\Support\Partners\MyDocuments::hint($type, (string) ($labels[$type] ?? $type)) ?? $labels[$type] ?? str_replace('_', ' ', $type));
            }
        }

        return null;
    }

    private function mayShare(string $a, string $b): bool
    {
        return collect(self::MAY_SHARE)->contains(fn ($set) => in_array($a, $set, true) && in_array($b, $set, true));
    }

    /**
     * For the reviewer: document id => the other document types that are the very same file. Only files of equal size are read.
     *
     * @return array<int, list<string>>
     */
    public function sameFileGroups(\Illuminate\Support\Collection $documents): array
    {
        $out = [];
        foreach ($documents->filter(fn ($d) => $d->size_bytes && $d->disk_path)->groupBy('size_bytes')->filter(fn ($g) => $g->count() > 1) as $group) {
            $byHash = $group->filter(fn ($d) => Storage::disk('local')->exists($d->disk_path))
                ->groupBy(fn ($d) => hash('sha256', (string) Storage::disk('local')->get($d->disk_path)));
            foreach ($byHash as $same) {
                foreach ($same as $doc) {
                    $others = $same->where('id', '!=', $doc->id)->pluck('type')->values()->all();
                    if ($others !== []) {
                        $out[$doc->id] = $others;
                    }
                }
            }
        }

        return $out;
    }

    /** The partner or rider hears straight away which document to upload again, and why. */
    public function tellRejected(Provider|FieldWorker $subject, ProviderDocument|FieldWorkerDocument $document): void
    {
        if (! $subject->user) {
            return;
        }
        rescue(fn () => $subject->user->notify(new \App\Notifications\KycNotification('document_rejected',
            \App\Notifications\Support\ChannelResolver::resolve(array_filter(['franchise_id' => $subject->franchise_id])),
            ['document' => $this->labelFor($subject, $document->type), 'reason' => rtrim((string) $document->rejection_reason, '. ') ?: 'it was not clear']
                + ($subject instanceof FieldWorker ? ['app' => 'rider'] : []))));
    }

    /** WhatsApp with the same words typed, for partners with no email and no app alerts. */
    public function askAgainWhatsappUrl(Provider|FieldWorker $subject, ProviderDocument|FieldWorkerDocument $document): ?string
    {
        $text = 'Hello '.trim((string) $subject->user?->name).', this is '.Setting::get('branding.platform_name', '1CallFix').'. Please upload one document again: '
            .$this->labelFor($subject, $document->type).".\nReason: ".($document->rejection_reason ?: 'The photo is not clear.')
            ."\nSign in with your mobile number (we send you a code) and upload it here: ".\App\Support\Partners\GoLiveLink::url();

        return \App\Support\ProviderContactMessage::whatsappUrl($subject->user?->phone, $text);
    }

    /** WhatsApp for a whole application that was turned down. A reason about a franchise carries the franchise page link. */
    public function turnedDownWhatsappUrl(Provider|FieldWorker $subject): ?string
    {
        $reason = trim((string) $subject->currentDocuments()->where('status', 'rejected')->whereNotNull('rejection_reason')->latest('updated_at')->value('rejection_reason'));
        $text = 'Hello '.trim((string) $subject->user?->name).', this is '.Setting::get('branding.platform_name', '1CallFix').'. We could not approve your partner application.'
            .($reason !== '' ? "\nReason: ".$reason : '')
            .(str_contains(strtolower($reason), 'franchise') ? "\nApply for a franchise here: ".route('customer.franchise') : '')
            ."\nReply here if you need help.";

        return \App\Support\ProviderContactMessage::whatsappUrl($subject->user?->phone, $text);
    }

    private function labelFor(Provider|FieldWorker $subject, string $type): string
    {
        return $this->requirementsForSubject($subject, $subject->franchise?->country_id)->firstWhere('document_type', $type)?->label
            ?? str_replace('_', ' ', $type);
    }

    private function assertValidFile(UploadedFile $file, array $scope): void
    {
        if (! $file->isValid()) {
            throw new \RuntimeException('The uploaded file could not be read.');
        }

        if (! array_key_exists($file->getMimeType(), self::ALLOWED_MIME_TO_EXTENSION)) {
            throw new \RuntimeException('Unsupported document file type. Only JPG, PNG, and PDF are accepted.');
        }

        // Extension check too, not just MIME -- a MIME sniff can be spoofed
        // in some environments, so both must independently agree.
        $extension = strtolower($file->getClientOriginalExtension());
        $allowedExtensions = array_unique(array_values(self::ALLOWED_MIME_TO_EXTENSION));
        if (! in_array($extension, $allowedExtensions, true)) {
            throw new \RuntimeException('Unsupported file extension.');
        }

        // A pure technical/security safety cap, not a commercial decision —
        // admin-tunable, defaulted to a conservative, honest engineering
        // value (DEFAULT_MAX_MB) rather than an invented business number.
        $maxMb = (float) Setting::get('kyc.max_document_size_mb', self::DEFAULT_MAX_MB, $scope);
        if ($file->getSize() > $maxMb * 1024 * 1024) {
            throw new \RuntimeException("This file is too big (over {$maxMb} MB). Take a new photo, or send a smaller file.");
        }
    }

    /** Merges global (country_id null) requirements with country-specific overrides of the same document_type. */
    public function requirementsFor(string $applicableType, ?int $countryId): \Illuminate\Support\Collection
    {
        $global = KycDocumentRequirement::where('applicable_type', $applicableType)
            ->whereNull('country_id')->where('is_active', true)->get()->keyBy('document_type');

        if ($countryId) {
            $overrides = KycDocumentRequirement::where('applicable_type', $applicableType)
                ->where('country_id', $countryId)->where('is_active', true)->get()->keyBy('document_type');

            foreach ($overrides as $type => $row) {
                $global->put($type, $row);
            }
        }

        return $global->sortBy('sort_order')->values();
    }

    /**
     * Partners part B (owner 2026-11-12): which document lists apply to this partner — its own kind of business, not the
     * service-provider list for everyone. A rider is `field_worker`; a provider account can be a hotel, a restaurant,
     * a shop and / or a service provider at once, and then needs every list it belongs to.
     *
     * @return list<string>
     */
    public function applicableTypesFor(Provider|FieldWorker $subject): array
    {
        if ($subject instanceof FieldWorker) {
            return ['field_worker'];
        }
        $types = [];
        if (\App\Models\Accommodation::where('provider_id', $subject->id)->exists()) {
            $types[] = 'hotel';
        }
        if (\App\Models\EventOrganiser::where('provider_id', $subject->id)->exists()) {
            $types[] = 'organiser';
        }
        if (\App\Models\Hall::where('provider_id', $subject->id)->exists()) {
            $types[] = 'hall';
        }
        // Property and vehicles for rent: their own lists (owner documents, RC book), not the service-provider list.
        if (\App\Models\HouseListing::where('provider_id', $subject->id)->exists()) {
            $types[] = 'home';
        }
        if (\App\Models\VehicleListing::where('provider_id', $subject->id)->exists()) {
            $types[] = 'vehicle';
        }
        $modules =$subject->stores()->pluck('module')->unique();
        if ($modules->contains(\App\Support\Modules::FOOD)) {
            $types[] = 'restaurant';
        }
        if ($modules->contains(fn ($m) => $m !== \App\Support\Modules::FOOD)) {
            $types[] = 'shop';
        }
        if ($types === [] || ! empty($subject->skills)) {
            $types[] = 'provider';
        }

        return $types;
    }

    /**
     * Every document this partner is asked for: the lists of all its kinds merged by document type (required when any
     * list requires it; the first list's wording wins).
     */
    public function requirementsForSubject(Provider|FieldWorker $subject, ?int $countryId = null): \Illuminate\Support\Collection
    {
        $merged = collect();
        foreach ($this->applicableTypesFor($subject) as $type) {
            foreach ($this->requirementsFor($type, $countryId) as $req) {
                $have = $merged->get($req->document_type);
                if (! $have) {
                    $merged->put($req->document_type, clone $req);
                } elseif ($req->is_required && ! $have->is_required) {
                    $have->is_required = true;
                }
            }
        }

        return $merged->values();
    }

    /** @param  Provider|FieldWorker  $subject */
    public function missingRequiredForSubmission(Provider|FieldWorker $subject, ?int $countryId = null): array
    {
        $required = $this->requirementsForSubject($subject, $countryId)->where('is_required', true)->pluck('document_type');
        $submittedTypes = $subject->currentDocuments()->where('status', '!=', 'rejected')->pluck('type');

        return $required->diff($submittedTypes)->values()->all();
    }

    /** @param  Provider|FieldWorker  $subject */
    public function missingApprovedRequirements(Provider|FieldWorker $subject, ?int $countryId = null): array
    {
        $required = $this->requirementsForSubject($subject, $countryId)->where('is_required', true)->pluck('document_type');
        $approvedTypes = $subject->currentDocuments()->where('status', 'approved')->pluck('type');

        return $required->diff($approvedTypes)->values()->all();
    }
}
