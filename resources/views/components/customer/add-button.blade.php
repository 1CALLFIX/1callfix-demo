{{-- The one look of every "+ Add your ..." button (owner 2026-12-30): solid colour (the page's module colour unless one is given), a white circle with a plus.
     `light` is for a coloured header, where a solid colour would not stand out. --}}
@props(['href', 'colour' => null, 'light' => false, 'plus' => true])
@php
    $solid = [
        'blue' => 'bg-blue-600 hover:bg-blue-700', 'emerald' => 'bg-emerald-600 hover:bg-emerald-700', 'sky' => 'bg-sky-600 hover:bg-sky-700',
        'violet' => 'bg-violet-600 hover:bg-violet-700', 'lime' => 'bg-lime-700 hover:bg-lime-800',
    ][$colour] ?? '';
    $module = $colour === null ? 'background-color: var(--mod-ink, #1D4ED8)' : null;
@endphp
<a href="{{ $href }}" @if ($module && ! $light) style="{{ $module }}" @endif {{ $attributes->class(['inline-flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap rounded-full pl-2 pr-4 text-sm font-semibold shadow-sm transition', $light ? 'bg-white text-slate-900 hover:bg-slate-100' : $solid.' text-white hover:brightness-110']) }}>
    <span @class(['grid h-7 w-7 shrink-0 place-items-center rounded-full', $light ? $solid.' text-white' : 'bg-white text-slate-900']) @if ($module && $light) style="{{ $module }}" @endif aria-hidden="true">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">@if ($plus)<path d="M12 5v14M5 12h14"/>@else<path d="M5 12h14M13 6l6 6-6 6"/>@endif</svg>
    </span>
    {{ $slot }}
</a>
