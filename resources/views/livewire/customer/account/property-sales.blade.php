{{-- Account → Sell land or a house (owner 2026-12-12): the person's property posts, one main action. --}}
<div class="mb-bottom-nav">
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Sell land or a house</h1>
        <p class="mt-1 text-sm text-slate-600">{{ $free ? 'Post it free. Buyers call you directly. No commission.' : 'Buyers trust checked papers. We check yours once, then buyers call you directly. No commission.' }}</p>

        @if ($notice) <div role="status" class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-testid="sales-notice">{{ $notice }}</div> @endif
        @error('sales') <div role="alert" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" data-testid="sales-error">{{ $message }}</div> @enderror

        @if (! $open)
            <div role="status" class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700" data-testid="sales-not-open">Posting property is not open in your area yet. Please check again soon.</div>
        @elseif ($verify)
            <div role="status" class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Please verify your mobile number first. It keeps everyone safe.</div>
        @else
            <a href="{{ route('customer.property-sales.create') }}" wire:navigate class="mt-6 flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-lime-700 px-5 text-base font-semibold text-white shadow-sm hover:bg-lime-800" data-testid="sales-new">➕ Sell a property</a>
        @endif
        @if ($namesMe)
            <a href="{{ route('customer.properties-for-me') }}" wire:navigate class="mt-3 flex min-h-12 items-center justify-center gap-2 rounded-2xl border-2 border-blue-200 bg-blue-50 px-5 font-semibold text-blue-900">🤝 See agents selling for you</a>
        @endif

        <ul class="mt-6 space-y-3">
            @foreach ($sales as $sale)
                @php
                    [$label, $colour] = match (true) {
                        $sale->isSold() => ['Sold', 'bg-violet-100 text-violet-800'],
                        $sale->status === 'refused' => ['Refused', 'bg-red-100 text-red-700'],
                        $sale->status === 'rejected' => ['Needs changes', 'bg-red-100 text-red-700'],
                        $sale->status === 'in_review' => [$free && ! $sale->check_requested_at ? 'Being looked at' : 'Waiting for check', 'bg-amber-100 text-amber-800'],
                        $sale->status === 'draft' => ['Draft', 'bg-slate-100 text-slate-700'],
                        $sale->owner_withdrew_at !== null => ['Stopped by the owner', 'bg-red-100 text-red-700'],
                        $sale->checkExpired() => ['Needs a new check', 'bg-amber-100 text-amber-800'],
                        $sale->hidden_for_reports_at !== null => ['Being checked', 'bg-amber-100 text-amber-800'],
                        $sale->isExpired() => ['Ran out', 'bg-slate-200 text-slate-700'],
                        ! $sale->is_active => ['Hidden by you', 'bg-slate-200 text-slate-700'],
                        default => ['Up', 'bg-emerald-100 text-emerald-800'],
                    };
                    $edit = route('customer.property-sales.edit', $sale->id);
                @endphp
                <li class="cf-card flex gap-3 p-3" wire:key="ps-{{ $sale->id }}" data-testid="sales-row">
                    <a href="{{ $edit }}" wire:navigate class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                        @if ($sale->coverUrl()) <img src="{{ $sale->coverUrl() }}" alt="" class="h-full w-full object-cover"> @else <span class="grid h-full place-items-center text-2xl">{{ \App\Models\PropertySale::KIND_ICONS[$sale->kind] ?? '🏡' }}</span> @endif
                    </a>
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap gap-2">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colour }}" data-testid="sales-badge">{{ $label }}</span>
                            @if ($sale->checkValid() && $sale->status === 'approved' && ! $sale->isSold()) <x-customer.verified-badge :label="\App\Support\SiteText::get('propsale.badge.verified')" /> @endif
                            @if ($sale->isAgent()) <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800">Agent</span> @endif
                        </p>
                        <a href="{{ $edit }}" wire:navigate class="mt-1 block font-semibold text-slate-900 hover:underline">{{ $sale->title }}</a>
                        <p class="text-sm text-slate-600">{{ \App\Models\PropertySale::money($sale->price) ?? 'No price yet' }}@if ($sale->isLive() && $sale->expires_at) · up until {{ $sale->expires_at->format('j M Y') }}@endif</p>
                        @if ($sale->pending_price && ! $sale->isSold()) <p class="mt-1 text-sm font-medium text-amber-800">⏳ Waiting for the owner's OK on {{ \App\Models\PropertySale::money($sale->pending_price) }}</p> @endif
                        @if ($sale->isAgent() && $sale->owner_confirmed_at === null && in_array($sale->status, ['draft', 'rejected', 'in_review', 'approved'], true)) <p class="mt-1 text-sm font-medium text-amber-800">⏳ The owner has not said yes yet.</p> @endif
                        @if (in_array($sale->id, $waiting, true)) <p class="mt-1 text-sm font-medium text-sky-800">💳 Waiting for your payment to reach us. If you paid, refresh in a minute.</p> @endif
                        @if (in_array($sale->status, ['rejected', 'refused'], true) && $sale->rejection_reason) <p class="mt-1 text-sm text-red-700">{{ $sale->rejection_reason }}</p> @endif

                        @if ($sale->waitsForBadge()) <p class="mt-1 text-sm font-medium text-sky-800">⏳ We are checking your papers for the ✓ Verified badge.</p>
                        @elseif ($sale->status === 'approved' && ! $sale->isSold() && ! $sale->checkValid() && $sale->rejection_reason) <p class="mt-1 text-sm text-amber-800">For the ✓ badge: {{ $sale->rejection_reason }}</p> @endif

                        <div class="mt-2 flex flex-wrap gap-2">
                            @if ($sale->isAgent() && $sale->owner_confirm_token && ! $sale->isSold() && $sale->owner_phone && in_array($sale->status, ['draft', 'rejected', 'in_review', 'approved'], true) && (! $sale->ownerConfirmed() || $sale->pending_price !== null))
                                <a href="{{ \App\Services\PropertySales\PropertySaleService::ownerWhatsApp($sale) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white" data-testid="sales-owner-link">💬 {{ $sale->ownerConfirmed() ? 'Ask the owner to OK the price' : 'Send the owner the link' }}</a>
                            @endif
                            @if (in_array($sale->status, ['draft', 'rejected'], true))
                                <a href="{{ $edit }}" wire:navigate class="inline-flex min-h-11 items-center rounded-xl bg-lime-700 px-4 text-sm font-semibold text-white">{{ $sale->status === 'draft' ? 'Finish and send' : 'Change and send again' }}</a>
                            @elseif ($sale->status === 'approved' && ! $sale->isSold())
                                @if ($sale->checkExpired())
                                    <a href="{{ $edit }}" wire:navigate class="inline-flex min-h-11 items-center rounded-xl bg-lime-700 px-4 text-sm font-semibold text-white">Send for a new check</a>
                                @elseif ($sale->isExpired())
                                    <button type="button" wire:click="renew({{ $sale->id }})" class="min-h-11 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white" data-testid="sales-renew">🔄 Renew, free</button>
                                @elseif ($sale->ownerConfirmed())
                                    @if ($sale->is_active)
                                        <button type="button" wire:click="notAvailable({{ $sale->id }})" class="min-h-11 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800" data-testid="sales-off">⏸️ Not available now</button>
                                    @else
                                        <button type="button" wire:click="availableAgain({{ $sale->id }})" class="min-h-11 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white" data-testid="sales-on">Show again</button>
                                    @endif
                                @endif
                                @if (! $sale->checkExpired()) <a href="{{ $edit }}" wire:navigate class="inline-flex min-h-11 items-center rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white" data-testid="sales-change">✏️ Change price or details</a> @endif
                                @if (! $sale->checkValid() && ! $sale->checkExpired() && ! $sale->waitsForBadge()) <a href="{{ $edit }}" wire:navigate class="inline-flex min-h-11 items-center rounded-xl bg-sky-600 px-4 text-sm font-semibold text-white" data-testid="sales-badge-ask">🛡️ Get the ✓ Verified badge</a> @endif
                                <button type="button" wire:click="markSold({{ $sale->id }})" wire:confirm="Mark this property as sold? It stops showing to buyers and cannot be undone." class="min-h-11 rounded-xl bg-violet-600 px-4 text-sm font-semibold text-white" data-testid="sales-sold">✅ Mark as sold</button>
                                @if ($sale->isLive() && $sale->franchise?->city)
                                    <a href="{{ route('customer.propsale.show', [$sale->franchise->city->slug, $sale->slug]) }}" wire:navigate class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800">👁️ See the page</a>
                                @endif
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
