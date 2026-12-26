@props(['booking', 'note' => true])
{{-- What the customer tapped and wrote while booking, for the professional and staff (2026-12-26: both were saved or
     asked, but nobody who does the job could see them). Nothing is drawn when there is neither. --}}
@php
    $note = $note && filled($booking->customer_note);
    $answers = $booking->options()->with('option.group')->get()->filter(fn ($o) => $o->option?->group);
@endphp
@if ($answers->isNotEmpty() || $note)
    <dl {{ $attributes->class(['space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm']) }} data-testid="booking-answers">
        @foreach ($answers as $a)
            <div><dt class="text-xs text-amber-900">{{ $a->option->group->name }}</dt><dd class="font-semibold text-slate-900">{{ $a->option->name }}</dd></div>
        @endforeach
        @if ($note)
            <div><dt class="text-xs text-amber-900">📝 Customer's note</dt><dd class="whitespace-pre-line font-semibold text-slate-900">{{ $booking->customer_note }}</dd></div>
        @endif
    </dl>
@endif
