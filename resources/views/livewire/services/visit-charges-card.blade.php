<div>
    @if (auth()->user()?->role === 'super_admin')
        <section class="mb-6 rounded-2xl border-2 border-amber-300 bg-amber-50 p-4" data-testid="visit-charges-card">
            <h2 class="font-bold text-amber-900">🛵 Small jobs and far places</h2>
            <p class="mt-1 text-sm text-amber-900">Added once per booking. The customer sees it before booking. Offers never reduce it.</p>
            @if ($saved)<p role="status" class="mt-2 rounded-lg bg-green-100 px-3 py-2 text-sm text-green-800">{{ $saved }}</p>@endif
            <div class="mt-3 space-y-3">
                <form wire:submit="saveMinimum">
                    <label for="minimum-bill" class="text-sm font-semibold text-gray-800">Smallest bill for one booking (₹)</label>
                    <div class="mt-1 flex gap-2">
                        <input id="minimum-bill" type="number" inputmode="numeric" min="0" wire:model="minimum" placeholder="Off" class="min-h-11 w-32 rounded-lg border border-amber-300 bg-white px-3 text-base font-semibold">
                        <button class="min-h-11 rounded-full bg-amber-600 px-5 text-sm font-semibold text-white">Save</button>
                    </div>
                    <p class="mt-1 text-xs text-amber-900">Leave empty to switch it off.</p>
                    @error('minimum')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </form>
                @foreach ($choices as $key => [$label, $amounts])
                    @php $now = (int) \App\Services\VisitCharges::amount($key); @endphp
                    <div>
                        <p class="text-sm font-semibold text-gray-800">{{ $label }}</p>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @foreach ($amounts as $amount)
                                <button type="button" wire:click="choose('{{ $key }}', {{ $amount }})"
                                    @class(['min-h-11 rounded-full px-4 text-sm font-semibold', 'bg-amber-600 text-white' => $now === $amount, 'border border-amber-300 bg-white text-gray-800' => $now !== $amount])>
                                    {{ $now === $amount ? '✓ ' : '' }}{{ $amount === 0 ? 'Off' : '₹'.$amount }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-amber-900">Up to 5 km is always free. Distance is from the nearest approved partner of that trade. Partners get jobs only inside their area's limit, so "more than 10 km" works only where that limit is above 10 km.</p>
        </section>
    @endif
</div>
