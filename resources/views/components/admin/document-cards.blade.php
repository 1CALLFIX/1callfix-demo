{{-- One set of document cards for a partner and a rider (owner 2026-12-28: "when a wrong document is uploaded, how to
     point it out"). Tap a reason, tap "Ask them to upload again": the partner sees it in their app and gets a message;
     the WhatsApp button sends the same words. Works before and after approval, so a mistake found later is put right. --}}
@props(['subject', 'route'])
@php
    $kyc = app(\App\Services\Kyc\KycDocumentService::class);
    $docs = $subject->currentDocuments;
    $same = $kyc->sameFileGroups($docs);
    $labels = $kyc->requirementsForSubject($subject, $subject->franchise?->country_id)->pluck('label', 'document_type');
    $name = fn (string $type) => $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
@endphp
<div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($docs as $doc)
        @php
            $twins = array_map($name, $same[$doc->id] ?? []);
            $url = route($route, $doc->id);
        @endphp
        <div class="overflow-hidden rounded-xl border text-center" wire:key="doc-{{ $doc->id }}-{{ $doc->status }}">
            <a href="{{ $url }}" target="_blank" class="block transition hover:bg-gray-50">
                @if (str_starts_with($doc->mime_type ?? '', 'image/'))
                    <img data-zoom src="{{ $url }}" alt="{{ $name($doc->type) }} document preview" class="h-32 w-full bg-gray-100 object-cover" loading="lazy">
                @else
                    <div class="flex h-32 w-full items-center justify-center bg-gray-50 text-gray-300"><x-icon name="document-text" class="h-8 w-8" /></div>
                @endif
            </a>
            <div class="p-3">
                <div class="mb-1 text-sm font-semibold">{{ $name($doc->type) }}</div>
                <x-ui.status-badge type="document" :status="$doc->status" />
                @if ($twins)
                    <p class="mt-2 rounded-lg bg-amber-100 px-2 py-1.5 text-xs font-semibold text-amber-900" data-testid="same-photo">⚠️ Same photo as {{ implode(' and ', $twins) }}. Open it and check.</p>
                @endif
                @if ($doc->status === 'rejected')
                    @if ($doc->rejection_reason) <p class="mt-1 break-words text-xs text-red-600">{{ $doc->rejection_reason }}</p> @endif
                    @if ($subject->kyc_status !== 'rejected' && ($wa = $kyc->askAgainWhatsappUrl($subject, $doc)))
                        <a href="{{ $wa }}" target="_blank" rel="noopener" data-testid="ask-again-whatsapp" class="mt-2 inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-green-600 px-3 text-sm font-semibold text-white hover:bg-green-700">📲 Tell them on WhatsApp</a>
                    @endif
                @endif
                @if ($doc->status !== 'approved')
                    <x-ui.button :variant="$doc->status === 'rejected' ? 'secondary' : 'success'" class="mt-2 min-h-11 w-full" wire:click="approveDocument({{ $doc->id }})"
                                 wire:confirm="{{ $twins ? 'This is the same photo as '.implode(' and ', $twins).'. Approve it anyway?' : 'Is this really: '.$name($doc->type).'?' }}"
                                 wire:loading.attr="disabled" wire:target="approveDocument, rejectDocument">{{ $doc->status === 'rejected' ? 'Accept it after all' : 'Approve' }}</x-ui.button>
                @endif
                @if ($doc->status !== 'rejected')
                    <details class="mt-2 text-left" wire:ignore.self>
                        <summary class="flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-red-300 px-3 text-sm font-semibold text-red-700 hover:bg-red-50">❌ Wrong or not clear</summary>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach (\App\Support\Partners\MyDocuments::reasons($doc->type, $name($doc->type)) as $chip => $reason)
                                <button type="button" wire:click="$set('documentRejectionReason.{{ $doc->id }}', {{ \Illuminate\Support\Js::from($reason) }})"
                                        class="min-h-11 rounded-full bg-gray-100 px-3 text-xs font-medium text-gray-800 hover:bg-gray-200">{{ $chip }}</button>
                            @endforeach
                        </div>
                        <textarea rows="3" wire:model="documentRejectionReason.{{ $doc->id }}" placeholder="Tap a reason above, or type one" aria-label="Reason" class="mt-2 w-full rounded-lg border px-2 py-1.5 text-sm"></textarea>
                        <x-ui.button variant="danger" class="mt-1 min-h-11 w-full" wire:click="rejectDocument({{ $doc->id }})"
                                     wire:loading.attr="disabled" wire:target="approveDocument, rejectDocument">Ask them to upload again</x-ui.button>
                    </details>
                @endif
            </div>
        </div>
    @endforeach
</div>
