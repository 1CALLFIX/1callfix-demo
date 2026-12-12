{{-- Account → Agents selling for you (owner 2026-12-12): the real owner sees and controls every agent post. --}}
<div class="mb-bottom-nav">
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Agents selling for you</h1>
        <p class="mt-1 text-sm text-slate-600">You see the same price buyers see. A new price needs your OK. Stop an agent any time.</p>

        @if ($notice) <div role="status" class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-testid="mine-notice">{{ $notice }}</div> @endif
        @error('mine') <div role="alert" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" data-testid="mine-error">{{ $message }}</div> @enderror

        @if ($needsPhone)
            <div role="status" class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Please verify your mobile number first. Then you will see any property posted in your name.</div>
        @elseif ($sales->isEmpty())
            <div class="mt-6 rounded-3xl border border-dashed border-slate-300 bg-white p-8 text-center text-slate-600" data-testid="mine-empty">
                <p class="text-3xl">🤝</p><p class="mt-2">No agent is selling a property in your name.</p>
            </div>
        @endif

        <ul class="mt-6 space-y-4">
            @foreach ($sales as $sale)
                @php
                    $closed = $sale->status === 'refused' || $sale->isSold();
                    [$label, $colour] = match (true) {
                        $sale->isSold() => ['Sold', 'bg-violet-100 text-violet-800'],
                        $sale->status === 'refused' => ['Closed', 'bg-slate-200 text-slate-700'],
                        $sale->owner_withdrew_at !== null => ['Stopped by you', 'bg-red-100 text-red-700'],
                        ! $sale->ownerConfirmed() => ['Waiting for your yes', 'bg-amber-100 text-amber-800'],
                        $sale->isLive() => ['Buyers can see it', 'bg-emerald-100 text-emerald-800'],
                        default => ['Not shown yet', 'bg-sky-100 text-sky-800'],
                    };
                    $asked = \App\Services\PropertySales\PropertySaleService::askedPrice($sale);
                    $rupees = fn ($n) => '₹'.\App\Models\PropertySale::indianNumber((int) $n);
                @endphp
                <li class="cf-card p-4" wire:key="pfm-{{ $sale->id }}" data-testid="mine-row">
                    <div class="flex gap-3">
                        <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                            @if ($sale->coverUrl()) <img src="{{ $sale->coverUrl() }}" alt="" class="h-full w-full object-cover"> @else <span class="grid h-full place-items-center text-2xl">{{ \App\Models\PropertySale::KIND_ICONS[$sale->kind] ?? '🏡' }}</span> @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colour }}" data-testid="mine-badge">{{ $label }}</span>
                            <p class="mt-1 font-semibold text-slate-900">{{ $sale->title }}</p>
                            <p class="text-sm text-slate-600">Price buyers see: <strong class="text-slate-900">{{ $rupees($sale->price) }}</strong></p>
                            <p class="text-sm text-slate-600">🤝 Agent: {{ $sale->user?->name }}</p>
                        </div>
                    </div>

                    @if (! $closed && $sale->ownerConfirmed() && $sale->pending_price !== null)
                        <div class="mt-3 rounded-2xl border-2 border-amber-300 bg-amber-50 p-3" data-testid="mine-new-price">
                            <p class="text-sm text-amber-950">The agent wants a new price: <strong class="text-lg">{{ $rupees($sale->pending_price) }}</strong></p>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                <button type="button" wire:click="okPrice({{ $sale->id }}, {{ (float) $sale->pending_price }})" class="min-h-12 rounded-xl bg-emerald-600 px-4 font-bold text-white" data-testid="mine-ok-price">✅ OK, new price</button>
                                <button type="button" wire:click="noPrice({{ $sale->id }})" class="min-h-12 rounded-xl border border-slate-300 bg-white px-4 font-semibold text-slate-800" data-testid="mine-no-price">Keep the old price</button>
                            </div>
                        </div>
                    @elseif (! $closed && ! $sale->ownerConfirmed())
                        <button type="button" wire:click="allow({{ $sale->id }}, {{ $asked }})" class="mt-3 min-h-12 w-full rounded-xl bg-emerald-600 px-4 font-bold text-white" data-testid="mine-allow">✅ Yes, I allow this agent at {{ $rupees($asked) }}</button>
                        @if ($sale->owner_withdrew_at === null)
                            <button type="button" wire:click="deny({{ $sale->id }})" wire:confirm="Close this post? The agent cannot sell this property here." class="mt-2 min-h-11 w-full rounded-xl border-2 border-red-300 bg-white px-4 font-semibold text-red-700" data-testid="mine-deny">No, I did not allow this</button>
                        @endif
                    @endif
                    @if (! $closed && $sale->ownerConfirmed())
                        <button type="button" wire:click="withdraw({{ $sale->id }})" wire:confirm="Stop this agent? Buyers will no longer see this property." class="mt-3 min-h-11 w-full rounded-xl border border-red-300 bg-white px-4 text-sm font-semibold text-red-700" data-testid="mine-stop">⛔ Stop this agent</button>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</div>
