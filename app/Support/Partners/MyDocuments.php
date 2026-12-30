<?php

namespace App\Support\Partners;

use App\Models\FieldWorker;
use App\Models\Provider;
use App\Models\User;
use App\Services\Kyc\KycDocumentService;

/**
 * "My documents" (owner 2026-12-02: a seller could not find where to upload). One answer, for every partner app, to
 * "which documents do I need and where is each one": ✅ Approved, ⏳ Checking, ❌ Re-upload, ➕ Missing. Go live
 * (App\Livewire\Partner\Join), the home banner, the waiting-for-approval cards and the More screens all read it.
 */
final class MyDocuments
{
    public const APPROVED = 'approved';

    public const CHECKING = 'checking';

    public const REUPLOAD = 'reupload';

    public const MISSING = 'missing';

    /** An optional document ("if you have it") that is not uploaded: never counted as missing. */
    public const OPTIONAL = 'optional';

    /** Emoji, words and colours for each state, the same everywhere. */
    public const LABELS = [
        self::APPROVED => ['✅', 'Approved', 'bg-emerald-100 text-emerald-800'],
        self::CHECKING => ['⏳', 'Checking', 'bg-amber-100 text-amber-800'],
        self::REUPLOAD => ['❌', 'Re-upload', 'bg-red-100 text-red-800'],
        self::MISSING => ['➕', 'Missing', 'bg-blue-100 text-blue-800'],
    ];

    /** What to photograph, in plain words. Shown when the document's own name does not already say it in brackets. */
    public const HINTS = [
        'id_proof' => 'Aadhaar, PAN, passport or voter ID. The side with your photo and name.',
        'address_proof' => 'Aadhaar back side, electricity bill or ration card, with your address.',
        'bank_details' => 'Bank passbook first page or a cancelled cheque: name, account number and IFSC. Not your Aadhaar.',
        'business_proof' => 'Shop licence, trade licence or business registration.',
        'tax_document' => 'GST certificate.',
    ];

    public static function hint(string $type, string $label): ?string
    {
        return str_contains($label, '(') ? null : (self::HINTS[$type] ?? null);
    }

    /** One-tap reasons for the reviewer: chip => the words the partner reads. @return array<string, string> */
    public static function reasons(string $type, string $label): array
    {
        return [
            'Wrong document' => 'This is not the right document. Please send: '.rtrim(self::hint($type, $label) ?? $label, '.').'.',
            'Not clear' => 'The photo is not clear. Please take it again in good light.',
            'Cut off' => 'A part is cut off. All four corners must be visible.',
            'Name does not match' => 'The name does not match your account. Please send the document in your own name.',
            'Expired' => 'This document is out of date. Please send a valid one.',
        ];
    }

    public static function provider(User $user): ?Provider
    {
        return $user->providerProfile()->with('franchise')->first();
    }

    /** Only a parcel rider uploads rider documents (a field worker without that capability has none). */
    public static function rider(User $user): ?FieldWorker
    {
        $fw = $user->fieldWorkerProfile()->with('franchise')->first();

        return $fw && $fw->hasCapability('parcel_rider') ? $fw : null;
    }

    /**
     * The partner's document lists: their business, and their rider documents when they also deliver.
     *
     * @return list<array{key: string, title: string, subject: Provider|FieldWorker, rows: \Illuminate\Support\Collection, missing: int, status: string}>
     */
    public static function groups(User $user): array
    {
        $kyc = app(KycDocumentService::class);
        $out = [];
        foreach (['provider' => self::provider($user), 'rider' => self::rider($user)] as $key => $subject) {
            if (! $subject) {
                continue;
            }
            $docs = $subject->currentDocuments()->get()->keyBy('type');
            $rows = $kyc->requirementsForSubject($subject, $subject->franchise?->country_id)
                ->map(fn ($req) => ['req' => $req, 'doc' => $doc = $docs->get($req->document_type), 'state' => self::state($req->is_required, $doc)]);
            $out[] = [
                'key' => $key,
                'title' => $key === 'rider' ? 'Delivery rider' : 'Your business',
                'subject' => $subject,
                'rows' => $rows,
                'missing' => count($kyc->missingRequiredForSubmission($subject, $subject->franchise?->country_id)),
                'status' => (string) $subject->kyc_status,
            ];
        }

        return $out;
    }

    public static function state(bool $required, $doc): string
    {
        return match (true) {
            ! $doc => $required ? self::MISSING : self::OPTIONAL,
            $doc->status === 'approved' => self::APPROVED,
            $doc->status === 'rejected' => self::REUPLOAD,
            default => self::CHECKING,
        };
    }

    /**
     * Counts per state, or null when this person has no documents to give (not a partner, or nothing is asked).
     *
     * @return array{approved: int, checking: int, reupload: int, missing: int, todo: int, allApproved: bool}|null
     */
    public static function summary(?User $user): ?array
    {
        if (! $user) {
            return null;
        }
        // Rental owners are not asked for documents (owner 2026-12-30), unless they already sent some.
        $groups = array_values(array_filter(self::groups($user), fn ($g) => ! $g['subject'] instanceof Provider
            || $g['rows']->contains(fn ($r) => $r['doc'] !== null) || \App\Support\RentalDocuments::askedOf($g['subject'])));
        $states = collect($groups)->flatMap(fn ($g) => $g['rows']->pluck('state'))->reject(fn ($s) => $s === self::OPTIONAL);
        if ($states->isEmpty()) {
            return null;
        }
        $count = fn (string $s) => $states->filter(fn ($x) => $x === $s)->count();
        $todo = $count(self::MISSING) + $count(self::REUPLOAD);

        return [
            self::APPROVED => $count(self::APPROVED),
            self::CHECKING => $count(self::CHECKING),
            self::REUPLOAD => $count(self::REUPLOAD),
            self::MISSING => $count(self::MISSING),
            'todo' => $todo,
            // Approved as a partner (1CallFix said yes), or every document approved.
            'allApproved' => $todo === 0 && ($count(self::CHECKING) === 0 || collect($groups)->every(fn ($g) => $g['status'] === 'approved')),
        ];
    }
}
