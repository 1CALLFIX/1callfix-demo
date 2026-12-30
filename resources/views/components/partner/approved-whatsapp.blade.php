{{-- Owner 2026-12-29: once a partner is approved, one tap opens WhatsApp to their registered mobile with "Congrats ..."
     typed (App\Support\Partners\ApprovedMessage). `banner`: the big one shown straight after "Approve". --}}
@props(['subject' => null, 'banner' => false])
@php $wa = $subject ? \App\Support\Partners\ApprovedMessage::whatsappUrl($subject) : null; @endphp
@if ($wa && $banner)
    <div {{ $attributes->merge(['class' => 'mb-4 rounded-xl border-2 border-green-300 bg-green-50 p-4']) }} data-testid="approved-banner">
        <p class="text-sm font-semibold text-green-900">🎉 Approved. Now tell them on WhatsApp:</p>
        <p class="mt-1 whitespace-pre-line break-words text-sm text-green-900">{{ \App\Support\Partners\ApprovedMessage::text($subject) }}</p>
        <a href="{{ $wa }}" target="_blank" rel="noopener" data-testid="approved-whatsapp"
           class="mt-3 flex min-h-11 w-full items-center justify-center rounded-lg bg-green-600 px-4 text-base font-semibold text-white hover:bg-green-700 sm:inline-flex sm:w-auto">📲 Send on WhatsApp</a>
    </div>
@elseif ($wa)
    <a href="{{ $wa }}" target="_blank" rel="noopener" data-testid="approved-whatsapp"
       {{ $attributes->merge(['class' => 'inline-flex min-h-11 items-center rounded bg-green-600 px-3 text-xs font-medium text-white hover:bg-green-700']) }}>📲 {{ app(\App\Services\Partners\IdentityQr::class)->link($subject) ? 'Send approval + QR ID' : 'Send approval message' }}</a>
@elseif ($subject && $banner && \App\Support\Partners\ApprovedMessage::isApproved($subject))
    <p class="mb-4 rounded bg-amber-50 px-4 py-2 text-sm text-amber-900">There is no usable mobile number for this partner, so WhatsApp cannot open.</p>
@endif
