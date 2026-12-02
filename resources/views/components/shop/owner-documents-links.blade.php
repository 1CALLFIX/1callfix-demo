{{-- Admin → Stores (owner 2026-12-02): "Documents: Pending" and "Approve documents first" now lead somewhere. "Open
     documents" goes to the owner's documents on their Providers page (needs providers.view); "Send upload link" opens
     WhatsApp with the owner's Go live link typed, so the team sends it in one tap. --}}
@props(['store', 'canSeeProviders' => false])
@php
    $owner = $store->provider;
    $place = $store->isRestaurant() ? 'restaurant' : 'shop';
    $wa = $owner && $owner->kyc_status !== 'approved' ? \App\Support\Partners\GoLiveLink::whatsappUrl($owner->user?->phone, $store->name, $place) : null;
@endphp
@if ($owner && ($canSeeProviders || $wa))
    <span {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }}>
        @if ($canSeeProviders)
            <a href="{{ route('admin.providers.show', $owner->id) }}#documents" data-testid="open-owner-documents"
               class="inline-flex min-h-9 items-center rounded border border-blue-600 px-2.5 text-xs font-medium text-blue-700 hover:bg-blue-50">📄 Open documents</a>
        @endif
        @if ($wa)
            <a href="{{ $wa }}" target="_blank" rel="noopener" data-testid="send-upload-link"
               class="inline-flex min-h-9 items-center rounded bg-green-600 px-2.5 text-xs font-medium text-white hover:bg-green-700">📲 Send upload link</a>
        @endif
    </span>
@endif
