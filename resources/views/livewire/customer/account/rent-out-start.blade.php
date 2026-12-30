{{-- Rent out a property, hall or vehicle (owner 2026-12-30): one tap on the area, then the add form. --}}
<?php
    [$emoji, $title, $what, $colour] = [
        'properties' => ['🏠', 'Rent out your property', 'Where is the property?', 'bg-emerald-600 hover:bg-emerald-700'],
        'vehicles' => ['🚗', 'Rent out your vehicle', 'Where is the vehicle?', 'bg-sky-600 hover:bg-sky-700'],
        'halls' => ['🏛️', 'List your function hall', 'Where is the hall?', 'bg-blue-600 hover:bg-blue-700'],
    ][$kind];
?>
<div class="mb-bottom-nav">
<div class="mx-auto max-w-3xl space-y-5 px-4 py-8 sm:px-6">
    <h1 class="text-2xl font-bold tracking-tight text-slate-900">{{ $emoji }} {{ $title }}</h1>
    <p class="text-sm text-slate-600">✅ No documents needed now. Add photos and the price, we check it, then people near you see it.</p>

    @if ($blocked)
        <div role="alert" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" data-testid="rent-out-blocked">
            <p>{{ $blocked }}</p>
            @if ($needsPhone)
                <a href="{{ route('customer.partners', ['role' => ['properties' => 'homes', 'vehicles' => 'vehicles', 'halls' => 'halls'][$kind]]) }}#formCard" class="mt-3 inline-flex min-h-11 items-center rounded-full bg-amber-600 px-5 font-semibold text-white">Verify my mobile</a>
            @endif
        </div>
    @elseif ($zones->isEmpty())
        <div role="status" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">This is not open in your area yet. Please check again soon.</div>
    @else
        <section class="space-y-4 rounded-2xl border-2 border-slate-200 bg-white p-4 sm:p-6">
            @if ($kind === 'halls')
                <div>
                    <label for="hallName" class="text-base font-semibold text-slate-900">Name of the hall</label>
                    <input id="hallName" type="text" wire:model="hallName" maxlength="120" placeholder="Sri Lakshmi Function Hall" class="mt-1.5 block min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base">
                    @error('hallName') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            @endif
            <h2 class="text-lg font-semibold">📍 {{ $what }}</h2>
            <div class="space-y-3">
                @foreach ($zones as $zone)
                    <button type="button" wire:click="start({{ $zone->id }})" wire:loading.attr="disabled" data-zone="{{ $zone->id }}"
                        class="flex min-h-14 w-full items-center justify-between gap-2 rounded-2xl px-5 text-base font-semibold text-white {{ $colour }}">
                        <span>{{ $zone->name }}</span><span aria-hidden="true">→</span>
                    </button>
                @endforeach
            </div>
            @error('zone') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
            <p class="text-sm text-slate-600">Tap the area to start. By starting you agree to the partner terms.</p>
        </section>
    @endif
</div>
</div>
