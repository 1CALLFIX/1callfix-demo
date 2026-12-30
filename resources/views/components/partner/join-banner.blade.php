{{-- Join in 2 minutes (owner 2026-11-12): while a partner still has required documents to upload, every portal home
     shows one line pointing to "Go live". Nothing shows once they are all in, or once 1CallFix approved the partner
     (owner 2026-11-26: an approved shop saw "so we can approve you" right above its Verified Partner certificate). --}}
@php
    $user = auth()->user();
    $kyc = app(\App\Services\Kyc\KycDocumentService::class);
    $missing = 0;
    $again = 0; // approved, but we asked for a document again (owner 2026-12-28)
    if ($user) {
        foreach ([$user->providerProfile()->where('kyc_status', 'approved')->first(), $user->fieldWorkerProfile()->where('kyc_status', 'approved')->first()] as $done) {
            $again += $done ? $done->currentDocuments()->where('status', 'rejected')->count() : 0;
        }
        if (($p = $user->providerProfile()->with('franchise')->first()) && $p->kyc_status !== 'approved' && \App\Support\RentalDocuments::askedOf($p)) {
            $missing += count($kyc->missingRequiredForSubmission($p, $p->franchise?->country_id));
        }
        if (($fw = $user->fieldWorkerProfile()->with('franchise')->first()) && $fw->kyc_status !== 'approved' && $fw->hasCapability('parcel_rider')) {
            $missing += count($kyc->missingRequiredForSubmission($fw, $fw->franchise?->country_id));
        }
    }
@endphp
@if ($again > 0)
    <a href="{{ route('partner.join') }}" wire:navigate {{ $attributes->merge(['class' => 'flex min-h-12 items-center justify-between gap-3 rounded-2xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-900 hover:bg-red-100']) }} data-testid="upload-again-banner">
        <span>❌ Please upload {{ $again }} {{ \Illuminate\Support\Str::plural('document', $again) }} again. Tap to see why.</span>
        <span aria-hidden="true">→</span>
    </a>
@endif
@if ($missing > 0)
    <a href="{{ route('partner.join') }}" wire:navigate {{ $attributes->merge(['class' => 'flex min-h-12 items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900 hover:bg-amber-100']) }} data-testid="join-banner">
        <span>Go live: upload {{ $missing }} {{ \Illuminate\Support\Str::plural('document', $missing) }} so we can approve you.</span>
        <span aria-hidden="true">→</span>
    </a>
@endif
