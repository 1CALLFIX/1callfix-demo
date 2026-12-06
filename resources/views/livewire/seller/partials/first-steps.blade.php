{{--
    Owner 2026-12-06: "register, add products and receive their first local order without needing a computer expert".
    Numbered, one colour each, one button for the next step; shown until the first order arrives. Steps come from
    App\Livewire\Seller\Dashboard::firstSteps().
--}}
@php
    $tone = [
        'violet' => ['ring' => 'border-violet-200 bg-violet-50', 'dot' => 'bg-violet-600', 'btn' => 'bg-violet-700'],
        'blue' => ['ring' => 'border-blue-200 bg-blue-50', 'dot' => 'bg-blue-600', 'btn' => 'bg-blue-700'],
        'emerald' => ['ring' => 'border-emerald-200 bg-emerald-50', 'dot' => 'bg-emerald-600', 'btn' => 'bg-emerald-700'],
        'amber' => ['ring' => 'border-amber-200 bg-amber-50', 'dot' => 'bg-amber-500', 'btn' => 'bg-amber-600'],
        'teal' => ['ring' => 'border-teal-200 bg-teal-50', 'dot' => 'bg-teal-600', 'btn' => 'bg-teal-700'],
        'pink' => ['ring' => 'border-pink-200 bg-pink-50', 'dot' => 'bg-pink-600', 'btn' => 'bg-pink-700'],
    ];
    $done = collect($firstSteps)->where('done', true)->count();
    $nextKey = collect($firstSteps)->firstWhere('done', false)['key'] ?? null;
@endphp
<section class="rounded-2xl border-2 border-slate-200 bg-white p-4" data-testid="first-steps">
    <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-bold">Your first order in {{ count($firstSteps) }} steps</h2>
        <span class="shrink-0 rounded-full bg-slate-900 px-3 py-1 text-xs font-bold text-white">{{ $done }} of {{ count($firstSteps) }} done</span>
    </div>
    <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
        <div class="h-full rounded-full bg-emerald-500" style="width: {{ (int) round($done / max(1, count($firstSteps)) * 100) }}%"></div>
    </div>
    <ol class="mt-4 space-y-2">
        @foreach ($firstSteps as $i => $s)
            @php $t = $tone[$s['colour']] ?? $tone['blue']; $isNext = $s['key'] === $nextKey; @endphp
            <li @class(['flex items-center gap-3 rounded-xl border p-3', $t['ring'] => ! $s['done'], 'border-emerald-200 bg-white' => $s['done']]) data-testid="step-{{ $s['key'] }}">
                <span @class(['grid h-9 w-9 shrink-0 place-items-center rounded-full text-sm font-bold text-white', $t['dot'] => ! $s['done'], 'bg-emerald-500' => $s['done']])>
                    {{ $s['done'] ? '✓' : $i + 1 }}
                </span>
                <div class="min-w-0 flex-1">
                    <p @class(['font-semibold', 'text-slate-500 line-through decoration-emerald-400' => $s['done']])><span aria-hidden="true">{{ $s['icon'] }}</span> {{ $s['title'] }}</p>
                    @if (! $s['done'] && $isNext)<p class="text-sm text-slate-700">{{ $s['hint'] }}</p>@endif
                </div>
                @if (! $s['done'] && $isNext && $s['url'])
                    <a href="{{ $s['url'] }}" @if (! str_starts_with($s['url'], '#')) wire:navigate @endif
                       class="inline-flex min-h-11 shrink-0 items-center rounded-lg px-4 text-sm font-bold text-white {{ $t['btn'] }}">{{ $s['button'] }}</a>
                @endif
            </li>
        @endforeach
    </ol>
</section>
