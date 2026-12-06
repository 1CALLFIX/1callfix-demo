{{-- Owner 2026-12-06: one tap, "What do you sell?", so the form asks only what that kind of shop needs. --}}
@php
    $tile = [
        'emerald' => 'border-emerald-300 bg-emerald-50 hover:border-emerald-500', 'pink' => 'border-pink-300 bg-pink-50 hover:border-pink-500',
        'blue' => 'border-blue-300 bg-blue-50 hover:border-blue-500', 'fuchsia' => 'border-fuchsia-300 bg-fuchsia-50 hover:border-fuchsia-500',
        'amber' => 'border-amber-300 bg-amber-50 hover:border-amber-500', 'violet' => 'border-violet-300 bg-violet-50 hover:border-violet-500',
        'teal' => 'border-teal-300 bg-teal-50',
    ];
@endphp
<div class="mt-3" data-testid="shop-type-picker">
    <p class="text-base font-semibold">What do you sell? <span class="font-normal text-slate-500">(మీరు ఏం అమ్ముతారు?)</span></p>
    <p class="mt-1 text-sm text-slate-600">Tap one. The form then asks only what your kind of shop needs. You can change it later in Shop details.</p>
    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
        @foreach ($shopTypes as $key => $t)
            @if ($t['open'])
                <button type="button" wire:click="chooseShopType('{{ $key }}')" data-testid="shop-type-{{ $key }}"
                        class="flex min-h-24 flex-col items-center justify-center gap-1 rounded-2xl border-2 p-3 text-center transition {{ $tile[$t['colour']] ?? $tile['violet'] }}">
                    <span class="text-3xl" aria-hidden="true">{{ $t['icon'] }}</span>
                    <span class="text-sm font-bold text-slate-900">{{ $t['label'] }}</span>
                    <span class="text-xs text-slate-600">{{ $t['te'] }}</span>
                </button>
            @else
                <div class="flex min-h-24 flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed border-slate-300 bg-slate-50 p-3 text-center opacity-70" data-testid="shop-type-{{ $key }}-soon">
                    <span class="text-3xl grayscale" aria-hidden="true">{{ $t['icon'] }}</span>
                    <span class="text-sm font-bold text-slate-600">{{ $t['label'] }}</span>
                    <span class="text-xs font-semibold text-slate-500">Opening soon</span>
                </div>
            @endif
        @endforeach
    </div>
</div>
