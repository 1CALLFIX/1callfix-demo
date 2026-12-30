@php
    use App\Models\PropertySale;
    $rupees = fn ($n) => $n ? '₹'.PropertySale::indianNumber((int) $n) : '—';
    $badge = fn ($s) => $s->isAgent() ? '<span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-800">Agent</span>' : '<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Owner</span>';
@endphp
<div x-data x-on:sale-message.window="$nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }))">
    @if (session('message'))
        <div class="mb-4 rounded bg-green-50 px-4 py-2 text-sm text-green-700" data-flash>{{ session('message') }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="mb-1 text-2xl font-bold">Property for sale</h1>
            <p class="text-sm text-gray-500">Look at each post before buyers see it. The ✓ Verified badge needs the ownership papers. One check is enough. Oldest first.</p>
        </div>
        @if (\App\Support\SuperAdminGate::allows(auth()->user())) <a href="{{ route('admin.property-sales.settings') }}" class="text-sm underline">Settings →</a> @endif
    </div>

    @if ($feeMoney['count'] > 0)
        <div class="mb-4 flex flex-wrap gap-x-6 gap-y-1 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" data-testid="fee-money">
            <span>🧾 Papers checks paid this month: <strong>{{ $feeMoney['count'] }}</strong></span>
            <span>Money (held by HQ): <strong>₹{{ number_format($feeMoney['total']) }}</strong></span>
            <span>Franchise share: <strong>₹{{ number_format($feeMoney['share'], 2) }}</strong></span>
        </div>
    @endif

    @isset($sale)
        <x-ui.button variant="ghost" wire:click="backToList" class="mb-2">&larr; Back to the list</x-ui.button>
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold">{!! $badge($sale) !!} {{ $sale->title }}</h2>
                <p class="text-sm text-gray-700"><strong>{{ $rupees($sale->price) }}</strong>{{ $sale->negotiable ? ' · can be discussed' : '' }}@if ($sale->pending_price) · new price {{ $rupees($sale->pending_price) }} waits for the owner @endif</p>
                <p class="text-sm text-gray-500">{{ PropertySale::KIND_ICONS[$sale->kind] ?? '' }} {{ $sale->kindLabel() }} · {{ $sale->areaText() ?? '—' }}@if ($sale->bedrooms) · {{ $sale->bedrooms }} BHK @endif @if ($sale->built_up_sqft) · built-up {{ number_format($sale->built_up_sqft) }} sq ft @endif @if ($sale->facing) · {{ PropertySale::FACINGS[$sale->facing] ?? '' }} facing @endif @if ($sale->road_facing) · main road @endif @if ($sale->layout_approval) · {{ PropertySale::LAYOUTS[$sale->layout_approval] ?? '' }} @endif @if ($sale->furnishing) · {{ PropertySale::FURNISHINGS[$sale->furnishing] ?? '' }} @endif</p>
                @if ($sale->featureLabels()) <p class="text-sm text-gray-500">{{ implode(' · ', $sale->featureLabels()) }}</p> @endif
                <p class="text-sm text-gray-500">{{ $sale->zone?->name }} · {{ $sale->landmark ?? '—' }} · {{ $sale->franchise?->name }}@if ($sale->lat && $sale->lng) · <a href="https://www.google.com/maps?q={{ $sale->lat }},{{ $sale->lng }}" target="_blank" rel="noopener" class="underline">Open map</a>@endif</p>
                <p class="text-sm text-gray-500">Posted by {{ $sale->user?->name }} · {{ $sale->user?->phone }} · sent {{ $sale->submitted_at?->diffForHumans() ?? '—' }}</p>
            </div>
            <div class="flex flex-col items-end gap-1">
                <x-ui.badge size="lg">{{ $sale->statusLabel() }}</x-ui.badge>
                @if ($sale->hidden_for_reports_at) <span class="text-xs font-semibold text-red-700">Hidden by reports</span>
                @elseif ($sale->status === 'approved') <span class="text-xs text-gray-600">{{ $sale->isLive() ? 'Buyers see it until '.$sale->expires_at?->format('j M') : 'Not shown now' }}</span> @endif
                @if ($sale->check_requested_at) <span class="text-xs font-semibold text-sky-700">🛡️ Wants the Verified badge</span> @endif
                @if ($sale->checked_at) <span class="text-xs text-gray-600">Checked {{ $sale->checked_at->format('j M Y') }}{{ $sale->checker ? ' by '.$sale->checker->name : '' }}</span> @endif
            </div>
        </div>

        @if ($otherPosts > 0)
            <div class="mb-4 rounded-xl border-2 border-yellow-300 bg-yellow-50 px-4 py-3 text-sm text-yellow-900" data-testid="broker-warning">
                ⚠️ <strong>This person has {{ $otherPosts }} other property {{ $otherPosts === 1 ? 'post' : 'posts' }}.</strong> {{ $sale->isAgent() ? 'They post as an agent.' : 'They say they are the owner of this one. Check the name on the papers well.' }}
            </div>
        @endif

        @if ($sale->reports->isNotEmpty())
            <x-ui.card class="mb-4 border-red-200">
                <h3 class="mb-2 font-semibold text-red-800">Reports ({{ $sale->open_reports }} open)</h3>
                <ul class="space-y-1 text-sm" data-testid="sale-reports">
                    @foreach ($sale->reports->sortByDesc('id') as $r)
                        <li><x-ui.badge>{{ $r->status }}</x-ui.badge> <strong>{{ $r->reasonLabel() }}</strong>@if ($r->note) : {{ $r->note }} @endif <span class="text-gray-500">· {{ $r->user?->name }} · {{ $r->created_at->diffForHumans() }}</span></li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card class="border-sky-200">
                <h3 class="mb-2 font-semibold text-sky-900">1. Open the papers</h3>
                <p class="text-sm text-gray-700">Survey / door number: <strong>{{ $sale->survey_number ?? '—' }}</strong></p>
                @if ($sale->isAgent())
                    <p class="text-sm text-gray-700">Owner: <strong>{{ $sale->owner_name }}</strong> · <a href="tel:+91{{ $sale->owner_phone }}" class="underline">{{ $sale->owner_phone }}</a></p>
                    <p class="mt-1 text-sm font-semibold {{ $sale->ownerConfirmed() ? 'text-emerald-700' : 'text-amber-700' }}">{{ $sale->ownerConfirmed() ? '✅ The owner said yes ('.($sale->owner_confirmed_via === 'call' ? 'on a call' : 'by the link').', '.$sale->owner_confirmed_at->format('j M').')' : ($sale->owner_withdrew_at ? '⛔ The owner stopped this agent' : '⏳ The owner has not said yes yet') }}</p>
                @else
                    <p class="text-sm text-gray-700">Owner: <strong>{{ $sale->user?->name }}</strong></p>
                @endif
                <ul class="mt-3 space-y-2">
                    @forelse ($sale->documents as $doc)
                        <li><a href="{{ route('admin.property-sales.document', $doc->id) }}" target="_blank" rel="noopener" class="flex min-h-11 items-center gap-2 rounded-lg border border-sky-200 bg-sky-50 px-3 text-sm font-semibold text-sky-900">📄 {{ $doc->kindLabel() }}</a></li>
                    @empty
                        <li class="text-sm text-gray-500">No papers added.</li>
                    @endforelse
                </ul>
                <div class="mt-3 flex flex-wrap gap-2 text-sm">
                    <a href="https://meebhoomi.ap.gov.in" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 bg-white px-3 font-semibold">🌾 Open Meebhoomi</a>
                    <a href="https://registration.ap.gov.in" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 bg-white px-3 font-semibold">🏛️ Open IGRS EC</a>
                </div>
            </x-ui.card>

            <div>
                @if ($sale->coverUrl()) <img data-zoom tabindex="0" role="button" src="{{ $sale->coverUrl() }}" alt="Main photo" class="mb-2 aspect-video w-full rounded-lg object-cover"> @endif
                @if ($sale->photoUrls())
                    <div data-zoom-gallery class="mb-2 flex flex-wrap gap-2">@foreach ($sale->photoUrls() as $url) <img data-zoom tabindex="0" role="button" src="{{ $url }}" alt="Photo" class="h-20 w-28 rounded object-cover" loading="lazy"> @endforeach</div>
                @endif
                @if ($sale->about) <p class="whitespace-pre-line text-sm text-gray-700">{{ $sale->about }}</p> @endif
            </div>
        </div>

        @error('check') <div role="alert" class="mt-4 rounded bg-red-50 px-4 py-3 text-sm text-red-700" data-testid="check-error">{{ $message }}</div> @enderror

        @php $needsCall = $sale->isAgent() && ! $sale->ownerConfirmed(); @endphp
        @if ($free && $sale->status === 'in_review' && ! $sale->checkValid())
            <x-ui.card class="mt-4 border-blue-200">
                <h3 class="mb-2 font-semibold text-blue-900">Does the post look real?</h3>
                <p class="text-sm text-gray-700">Photos, price and place make sense, and nothing in the words is wrong. It goes up marked "Papers not checked yet", without the ✓ badge.</p>
                @if ($needsCall)
                    <label class="mt-2 flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input type="checkbox" wire:model="ticks.owner_called" class="h-5 w-5 rounded border-gray-300"> I called the owner and they said yes to this agent and this price</label>
                    <input type="text" wire:model="note" maxlength="1000" placeholder="What the owner said on the call" class="mt-2 w-full rounded border px-3 py-2 text-sm">
                @endif
                <button type="button" wire:click="showWithoutBadge" wire:loading.attr="disabled" class="mt-3 min-h-12 w-full rounded-xl bg-blue-600 px-5 font-bold text-white hover:bg-blue-700 sm:w-auto" data-testid="sale-show-free">👍 Looks fine, show to buyers</button>
            </x-ui.card>
        @endif
        @if (($sale->status === 'in_review' || $sale->waitsForBadge()) && ($sale->documents->isNotEmpty() || ! $free))
            <x-ui.card class="mt-4 border-emerald-200">
                <h3 class="mb-2 font-semibold text-emerald-900">{{ $free ? '✓ Verified badge: tick what you checked' : '2. Tick what you checked' }}</h3>
                @foreach (['name_ok' => 'The name on the papers is the owner\'s name', 'record_ok' => 'I checked the government record'.($sale->isBuilding() ? ' (sale deed or tax receipt)' : ' (1-B / Adangal on Meebhoomi)'), 'ec_ok' => 'I checked the EC too (optional)'] + ($sale->isAgent() && ! $sale->ownerConfirmed() ? ['owner_called' => 'I called the owner and they said yes to this agent and this price'] : []) as $key => $label)
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input type="checkbox" wire:model="ticks.{{ $key }}" class="h-5 w-5 rounded border-gray-300" data-testid="tick-{{ $key }}"> {{ $label }}</label>
                @endforeach
                <input type="text" wire:model="note" maxlength="1000" placeholder="Note for the team{{ $sale->isAgent() && ! $sale->ownerConfirmed() ? ' (what the owner said on the call)' : ' (optional)' }}" class="mt-2 w-full rounded border px-3 py-2 text-sm">
                @error('note') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                <button type="button" wire:click="verify" wire:loading.attr="disabled" class="mt-3 min-h-12 w-full rounded-xl bg-emerald-600 px-5 font-bold text-white hover:bg-emerald-700 sm:w-auto" data-testid="sale-verify">✅ Verify, show to buyers</button>
                @if ($sale->waitsForBadge())
                    <div class="mt-4 border-t pt-3">
                        <input type="text" wire:model="reason" maxlength="500" placeholder="Which paper is missing or not clear? The person sees it." class="w-full rounded border px-3 py-2 text-sm">
                        <button type="button" wire:click="askForPapers" wire:loading.attr="disabled" class="mt-2 min-h-11 rounded-xl bg-amber-500 px-4 text-sm font-semibold text-white" data-testid="sale-ask-papers">📄 Ask for a clearer paper (post stays up)</button>
                    </div>
                @endif
            </x-ui.card>
        @elseif ($sale->check_note)
            <p class="mt-4 text-sm text-gray-600">Team note: {{ $sale->check_note }}</p>
        @endif

        @if ($sale->status === 'approved' && ! $sale->isSold() && $sale->pending_price !== null && $sale->ownerConfirmed())
            <x-ui.card class="mt-4 border-amber-300">
                <h3 class="mb-2 font-semibold text-amber-900">The agent wants a new price: {{ $rupees($sale->pending_price) }}</h3>
                <p class="text-sm text-gray-700">The owner can OK it in the app. If they do not use the app, call {{ $sale->owner_phone }} and write what they said.</p>
                <input type="text" wire:model="note" maxlength="1000" placeholder="What the owner said on the call" class="mt-2 w-full rounded border px-3 py-2 text-sm">
                <button type="button" wire:click="priceOkByCall" wire:loading.attr="disabled" class="mt-3 min-h-11 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white" data-testid="sale-price-call">📞 The owner agreed on a call</button>
            </x-ui.card>
        @endif

        @if ($sale->isSold() && $sale->open_reports > 0)
            <x-ui.card class="mt-4"><button type="button" wire:click="dismissReports" class="min-h-11 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white">Looked at it (close reports)</button></x-ui.card>
        @endif
        @if (in_array($sale->status, ['in_review', 'approved'], true) && ! $sale->isSold())
            <x-ui.card class="mt-4">
                <h3 class="mb-2 font-semibold">Something is wrong?</h3>
                <input type="text" wire:model="reason" maxlength="500" placeholder="Write the reason. The person sees it." class="w-full rounded border px-3 py-2 text-sm">
                @error('reason') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                <div class="mt-3 flex flex-wrap gap-2">
                    @if ($sale->open_reports > 0)
                        <button type="button" wire:click="dismissReports" class="min-h-11 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white">Post is fine (close reports)</button>
                        <button type="button" wire:click="upholdReports" class="min-h-11 rounded-xl bg-amber-500 px-4 text-sm font-semibold text-white">Reports are right, take it down</button>
                    @else
                        <button type="button" wire:click="sendBack" class="min-h-11 rounded-xl bg-amber-500 px-4 text-sm font-semibold text-white" data-testid="sale-send-back">✏️ Needs changes</button>
                    @endif
                    <button type="button" wire:click="refuse" wire:confirm="Refuse this post for good? The person cannot change it, and the fee is not returned." class="min-h-11 rounded-xl bg-red-600 px-4 text-sm font-semibold text-white" data-testid="sale-refuse">⛔ Refuse, papers do not match</button>
                </div>
            </x-ui.card>
        @endif
        @if ($sale->rejection_reason) <p class="mt-4 text-sm text-red-700">Reason given: {{ $sale->rejection_reason }}</p> @endif
    @else
        <x-ui.filter-tabs class="mb-3" :tabs="collect(\App\Livewire\PropertySales\Manage::TABS)->map(fn ($l, $k) => $l.($k === 'in_review' && $inReview ? ' ('.$inReview.')' : '').($k === 'badge' && $wantBadge ? ' ('.$wantBadge.')' : '').($k === 'reported' && $reported ? ' ('.$reported.')' : ''))->all()" :active="$statusFilter" model="statusFilter" />
        <x-ui.table>
            <x-slot:footer>{{ $sales->links() }}</x-slot:footer>
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr><x-ui.sno-th /><th class="px-4 py-2">Property</th><th class="px-4 py-2">Posted by</th><th class="px-4 py-2">Price</th><th class="px-4 py-2">Waiting</th><th class="px-4 py-2">Status</th><th class="px-4 py-2"></th></tr>
            </thead>
            <tbody>
                @forelse ($sales as $s)
                    <tr class="border-t" data-testid="sale-row">
                        <x-ui.sno :rows="$sales" :loop="$loop" />
                        <td class="px-4 py-2"><div class="font-medium">{{ PropertySale::KIND_ICONS[$s->kind] ?? '' }} {{ $s->title }}</div><div class="text-xs text-gray-500">{{ $s->zone?->name }} · {{ $s->franchise?->name }}</div></td>
                        <td class="px-4 py-2">{!! $badge($s) !!} {{ $s->user?->name }}<div class="text-xs text-gray-500">{{ $s->user?->phone }}</div></td>
                        <td class="px-4 py-2">{{ PropertySale::money($s->price) ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ $s->status === 'in_review' ? $s->submitted_at?->diffForHumans(null, true) : '—' }}</td>
                        <td class="px-4 py-2">
                            <x-ui.badge>{{ $s->statusLabel() }}</x-ui.badge>
                            @if ($s->check_requested_at) <div class="mt-1 text-xs font-semibold text-sky-700">🛡️ Wants the badge</div> @endif
                            @if ($s->open_reports > 0) <div class="mt-1 text-xs font-semibold text-red-700">🚩 {{ $s->open_reports }} report(s){{ $s->hidden_for_reports_at ? ', hidden' : '' }}</div> @endif
                            @if (! $s->ownerConfirmed()) <div class="mt-1 text-xs text-amber-700">Owner has not said yes</div> @endif
                        </td>
                        <td class="px-4 py-2 text-right"><x-ui.button variant="ghost" wire:click="view({{ $s->id }})">Open</x-ui.button></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-sm text-gray-500">Nothing here.</td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
    @endisset
</div>
