{{--
    "Where is it?": the phone's location, or a place pointed at on the map (owner 2026-12-30: "user will be not at the
    location always"). For any Livewire form with `lat` / `lng`; resources/js/place-picker.js does the work.

    Props: lat / lng = what the form holds now; zone = the area (id) the map opens on; hint = who sees the place.
    method = the form's own method to call with (lat, lng) instead; fill = the form's address field to fill when empty
    (or still holding `replace`, words the form put there itself).
    Without a Google Maps key only the first button is drawn.
--}}
@props(['lat' => '', 'lng' => '', 'zone' => null, 'hint' => null, 'method' => null, 'fill' => null, 'replace' => ''])

@php
    $key = config('services.google_maps.key');
    $area = $zone ? \App\Models\Zone::find((int) $zone, ['id', 'center_lat', 'center_lng']) : null;
    $button = 'flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border-2 px-4 py-2 font-semibold';
@endphp
<div x-data="cfPlacePicker" {{ $attributes }}
     data-key="{{ $key }}" data-region="{{ config('services.google_maps.places_region') ?: 'IN' }}"
     @if ($method) data-method="{{ $method }}" @endif @if ($fill && $key) data-fill="{{ $fill }}" data-replace="{{ $replace }}" @endif
     data-lat="{{ $area?->center_lat ?? 14.4426 }}" data-lng="{{ $area?->center_lng ?? 79.9865 }}">
    <div @class(['grid gap-2', 'sm:grid-cols-2' => $key])>
        @if ($key)
            <button type="button" x-on:click="openMap()" data-testid="place-map" class="{{ $button }} border-sky-300 bg-sky-50 text-sky-900 hover:border-sky-500">🗺️ Choose on the map</button>
        @endif
        <button type="button" x-on:click="hereNow()" x-bind:disabled="busy" data-testid="place-here" class="{{ $button }} border-amber-300 bg-amber-50 text-amber-900 hover:border-amber-500">
            📍 <span x-show="busy" x-cloak>Finding you…</span><span x-show="! busy">Use my current location</span>
        </button>
    </div>
    @if ((string) $lat !== '' && (string) $lng !== '')
        <p class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800" data-testid="place-saved">✓ Location saved. Tap a button to change it.</p>
    @endif
    <p class="mt-1.5 text-xs text-slate-500">{{ $key ? 'Not there now? Choose it on the map.' : 'Stand there and tap.' }} {{ $hint }}</p>
    <p x-show="err" x-cloak x-text="err" role="alert" class="mt-1.5 text-sm text-red-700"></p>

    @if ($key)
        <div wire:ignore>
            <dialog x-ref="sheet" x-on:close="closed()" aria-label="Choose the place on the map" data-testid="place-sheet"
                    class="m-0 h-dvh max-h-none w-full max-w-none bg-white p-0 text-slate-900 backdrop:bg-slate-900/60 sm:m-auto sm:h-[85vh] sm:max-w-2xl sm:rounded-2xl">
                <div class="flex h-full flex-col">
                    <div class="flex items-center justify-between gap-3 px-4 pt-3" style="padding-top: max(0.75rem, env(safe-area-inset-top, 0px))">
                        <h2 class="text-lg font-semibold">Choose the place</h2>
                        <button type="button" x-on:click="$refs.sheet.close()" aria-label="Close" class="flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-xl">✕</button>
                    </div>
                    <div class="flex gap-2 px-4 py-2">
                        <input type="search" x-ref="search" enterkeyhint="search" x-on:keydown.enter.prevent="search()" placeholder="Search area, street or landmark" aria-label="Search area, street or landmark"
                               class="min-h-11 w-full min-w-0 rounded-lg border border-slate-300 px-3 text-base">
                        <button type="button" x-on:click="search()" class="min-h-11 shrink-0 rounded-lg bg-sky-600 px-4 font-semibold text-white">Find</button>
                    </div>
                    <p x-show="notFound" x-cloak role="alert" class="px-4 pb-2 text-sm text-red-700">Could not find that place. Try a landmark nearby, or move the map.</p>
                    <div class="relative min-h-0 flex-1 bg-slate-100">
                        <div x-ref="canvas" class="absolute inset-0"></div>
                        <p x-show="! ready" class="absolute inset-0 flex items-center justify-center text-sm text-slate-500">Opening the map…</p>
                        {{-- Drawn over the map's centre; its tip marks the spot. --}}
                        <svg x-show="ready" aria-hidden="true" class="pointer-events-none absolute left-1/2 top-1/2 h-12 w-12 -translate-x-1/2 -translate-y-full drop-shadow" viewBox="0 0 24 24">
                            <path fill="#dc2626" d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7z"/>
                            <circle cx="12" cy="9" r="2.6" fill="#fff"/>
                        </svg>
                        <button type="button" x-show="ready" x-on:click="goToMe()" x-bind:disabled="busy" class="absolute left-3 top-3 min-h-11 rounded-full bg-white px-4 text-sm font-semibold text-slate-800 shadow-md">📍 <span x-text="busy ? 'Finding you…' : 'Where I am'"></span></button>
                    </div>
                    <div class="space-y-2 border-t border-slate-200 px-4 py-3" style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom, 0px))">
                        <p x-show="err" x-cloak x-text="err" role="alert" class="text-sm text-red-700"></p>
                        <p class="min-h-10 text-sm text-slate-700" aria-live="polite" x-text="chosen ? (place || 'The red pin marks the place.') : 'Move the map until the red pin is on the place, or tap the place.'"></p>
                        <button type="button" x-on:click="useThis()" x-bind:disabled="! ready || ! chosen" data-testid="place-use" class="min-h-12 w-full rounded-xl bg-blue-600 px-4 text-base font-semibold text-white disabled:bg-slate-300">Use this place ✓</button>
                    </div>
                </div>
            </dialog>
        </div>
    @endif
</div>
