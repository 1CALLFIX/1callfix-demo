{{-- "My documents" (owner 2026-12-02: a seller could not find where to upload; the only way in was a banner that hides
     once everything is uploaded). Every partner app shows it: the More screen (seller, service partner, rider), the
     hotel, events and rentals home, and inside each "waiting for approval" card. One tap opens "Go live", where each
     document uploads. Counts come from App\Support\Partners\MyDocuments; nothing shows for someone with no documents.
     variant: card (own box) | inline (inside another card, no box). --}}
@props(['variant' => 'card'])
@php
    $sum = \App\Support\Partners\MyDocuments::summary(auth()->user());
    $labels = \App\Support\Partners\MyDocuments::LABELS;
@endphp
@if ($sum)
    @php
        $chips = array_filter([
            'missing' => $sum['missing'], 'reupload' => $sum['reupload'], 'checking' => $sum['checking'], 'approved' => $sum['approved'],
        ]);
    @endphp
    @if ($sum['allApproved'] && $variant === 'card')
        {{-- All done: one quiet green line, still one tap away. --}}
        <a href="{{ route('partner.join') }}" wire:navigate data-testid="my-documents" data-state="approved"
           {{ $attributes->merge(['class' => 'flex min-h-12 items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 text-sm font-semibold text-emerald-900 hover:bg-emerald-100']) }}>
            <span>📄 My documents · ✅ all approved</span><span aria-hidden="true">→</span>
        </a>
    @else
        <div data-testid="my-documents" data-state="{{ $sum['todo'] ? 'todo' : 'checking' }}"
             {{ $attributes->class([$variant === 'card' ? 'rounded-2xl border-2 border-blue-200 bg-white p-4' : 'mt-3']) }}>
            @if ($variant === 'card')<p class="text-base font-bold text-slate-900">📄 My documents</p>@endif
            <ul class="mt-2 flex flex-wrap gap-1.5" aria-label="Your documents">
                @foreach ($chips as $state => $n)
                    <li class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $labels[$state][2] }}">{{ $labels[$state][0] }} {{ $n }} {{ $labels[$state][1] }}</li>
                @endforeach
            </ul>
            <a href="{{ route('partner.join') }}" wire:navigate data-testid="upload-documents"
               @class(['mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl px-4 text-base font-semibold',
                   'bg-blue-600 text-white hover:bg-blue-700' => $sum['todo'],
                   'border border-blue-600 bg-white text-blue-700 hover:bg-blue-50' => ! $sum['todo']])>
                {{ $sum['todo'] ? '📄 Upload documents' : '📄 See my documents' }}
            </a>
        </div>
    @endif
@endif
