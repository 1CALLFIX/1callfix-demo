{{-- The link an agent sends to the real owner (owner 2026-12-12): one question, two buttons. --}}
<div class="mb-bottom-nav">
    <div class="mx-auto max-w-xl px-4 py-8 sm:px-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Is this your property?</h1>
        @error('confirm') <div role="alert" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" data-testid="confirm-error">{{ $message }}</div> @enderror

        @if (! $isOwner)
            <div role="status" class="mt-6 rounded-2xl border-2 border-amber-300 bg-amber-50 p-5 text-amber-950" data-testid="confirm-wrong-person">
                <p class="text-lg font-bold">📱 This page is for the owner</p>
                @if ($isAgent)
                    <p class="mt-1 text-sm">Send this link to the owner. They sign in with their own mobile number ending {{ $last4 }}.</p>
                @else
                    <p class="mt-1 text-sm">Please sign in with the mobile number the agent gave: ending {{ $last4 }}. The number must be verified.</p>
                @endif
            </div>
        @elseif ($done === 'no')
            <div role="status" class="mt-6 rounded-2xl border-2 border-slate-300 bg-slate-50 p-5 text-slate-800" data-testid="confirm-done">Thank you for telling us. This post is closed and buyers will not see it.</div>
        @elseif ($closed)
            <div role="status" class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-5 text-slate-700">This post is closed. There is nothing more to do.</div>
        @else
            <div class="cf-card mt-6 overflow-hidden">
                @if ($sale->coverUrl()) <img src="{{ $sale->coverUrl() }}" alt="" class="h-48 w-full object-cover"> @endif
                <div class="p-5">
                    <p class="text-lg font-bold text-slate-900">{{ $sale->title }}</p>
                    @if ($sale->landmark) <p class="text-sm text-slate-600">📍 {{ $sale->landmark }}</p> @endif
                    <div class="mt-4 rounded-2xl bg-emerald-50 p-4 ring-1 ring-emerald-200">
                        <p class="text-sm text-emerald-900">{{ $sale->ownerConfirmed() && $sale->pending_price !== null ? 'The agent wants this new price' : 'Buyers will see this price' }}</p>
                        <p class="text-3xl font-extrabold text-emerald-800">₹{{ \App\Models\PropertySale::indianNumber((int) $seenPrice) }}</p>
                        <p class="text-sm text-emerald-900">{{ \App\Models\PropertySale::money($seenPrice) }}</p>
                    </div>
                    <p class="mt-4 text-slate-800">🤝 Agent: <strong>{{ $sale->user?->name }}</strong>@if ($sale->user?->phone) · {{ \App\Models\PropertySale::phoneKey($sale->user->phone) }}@endif</p>
                </div>
            </div>

            @if ($sale->ownerConfirmed() && $sale->pending_price === null)
                <div role="status" class="mt-5 rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-5 text-emerald-950" data-testid="confirm-done">
                    <p class="text-lg font-bold">✅ Thank you. You allowed this agent.</p>
                    <p class="mt-1 text-sm">If the agent changes the price, we ask you first. You can stop this any time.</p>
                </div>
                <a href="{{ route('customer.properties-for-me') }}" wire:navigate class="mt-4 flex min-h-12 items-center justify-center rounded-2xl border border-slate-300 bg-white px-5 font-semibold text-slate-800">See all agents selling for you</a>
            @elseif ($sale->ownerConfirmed())
                <p class="mt-5 text-center text-sm text-slate-700">Buyers see <strong>₹{{ \App\Models\PropertySale::indianNumber((int) $sale->price) }}</strong> now. Is the new price OK?</p>
                <button type="button" wire:click="okPrice" wire:loading.attr="disabled" class="mt-3 min-h-14 w-full rounded-2xl bg-emerald-600 px-5 text-lg font-bold text-white shadow-sm hover:bg-emerald-700" data-testid="confirm-ok-price">✅ OK, new price</button>
                <button type="button" wire:click="keepPrice" wire:loading.attr="disabled" class="mt-3 min-h-12 w-full rounded-2xl border-2 border-slate-300 bg-white px-5 font-semibold text-slate-800" data-testid="confirm-keep-price">Keep the old price</button>
                <p class="mt-4 text-center text-sm"><a href="{{ route('customer.properties-for-me') }}" wire:navigate class="inline-flex min-h-11 items-center text-slate-600 underline">Stop this agent instead</a></p>
            @else
                <button type="button" wire:click="yes" wire:loading.attr="disabled" class="mt-5 min-h-14 w-full rounded-2xl bg-emerald-600 px-5 text-lg font-bold text-white shadow-sm hover:bg-emerald-700" data-testid="confirm-yes">✅ Yes, I allow this agent</button>
                <button type="button" wire:click="no" wire:confirm="Close this post? The agent cannot sell this property here." wire:loading.attr="disabled" class="mt-3 min-h-12 w-full rounded-2xl border-2 border-red-300 bg-white px-5 font-semibold text-red-700" data-testid="confirm-no">No, I did not allow this</button>
                <p class="mt-4 text-center text-xs text-slate-500">Saying yes is free. You do not sign or sell anything here.</p>
            @endif
        @endif
    </div>
</div>
