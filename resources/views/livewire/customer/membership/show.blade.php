{{-- Membership details + purchase. All figures, benefits, scope lists and terms
     come from the plan / plan_entitlements rows via MembershipPresenter — none
     is written into this template. --}}
<div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">

    <nav aria-label="Breadcrumb" class="text-sm text-slate-500">
        <a href="{{ route('customer.home') }}" wire:navigate class="hover:text-slate-900">Home</a>
        <span aria-hidden="true" class="mx-1">/</span>
        <span class="text-slate-900">Membership</span>
    </nav>

    <header class="relative mt-4 overflow-hidden rounded-3xl bg-gradient-to-br from-blue-700 via-blue-600 to-blue-800 p-6 text-white shadow-xl shadow-blue-900/20 sm:p-8">
        <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-white/10 blur-3xl"></div>
        <div class="relative">
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $card['name'] }}</h1>
            <x-customer.share-button :title="$card['name']" class="mt-3" />
            <p class="mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <span class="text-4xl font-bold" data-testid="membership-price">{{ $currencySymbol }}{{ number_format($card['price'], 2) }}</span>
                <span class="text-sm text-blue-100" data-testid="membership-validity">valid for {{ $card['validity_label'] }} from activation</span>
            </p>
            @if ($card['address_locked'])
                <p class="mt-3 text-sm text-blue-100">Valid for your registered address only.</p>
            @endif
        </div>
    </header>

    {{-- ------------------------------------------------------- value banner --}}
    {{-- Owner 2026-11-29: show what the whole membership is worth, every benefit with its value, against the price.
         Every figure comes from the plan's own entitlements (MembershipPresenter::worth); display only. --}}
    @php
        $worth = $presenter->worth($card);
        $rs = fn ($v) => $currencySymbol.number_format($v, fmod((float) $v, 1) ? 2 : 0);
        $tones = ['bg-sky-100 text-sky-800', 'bg-violet-100 text-violet-800', 'bg-amber-100 text-amber-800', 'bg-pink-100 text-pink-800', 'bg-teal-100 text-teal-800'];
    @endphp
    @if ($worth['total'] > $card['price'])
        <section aria-labelledby="worth-heading" class="mt-4 overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-50 via-white to-amber-50 p-5 ring-1 ring-emerald-200 sm:p-6" data-membership-value>
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="worth-heading" class="text-2xl font-extrabold tracking-tight text-emerald-700 sm:text-3xl" data-testid="membership-worth">
                    {{ \App\Support\SiteText::get($worth['conditional'] ? 'membership.worth_upto' : 'membership.worth', ['amount' => $rs($worth['total'])]) }}
                </h2>
            </div>
            <div class="mt-2 flex flex-wrap gap-2 text-sm font-bold">
                <span class="rounded-full bg-blue-600 px-3 py-1 text-white">{{ \App\Support\SiteText::get('membership.you_pay', ['amount' => $rs($card['price'])]) }}</span>
                @if ($worth['saving'] > 0)
                    <span class="rounded-full bg-emerald-600 px-3 py-1 text-white" data-testid="membership-saving">{{ \App\Support\SiteText::get('membership.you_save', ['amount' => $rs($worth['saving'])]) }}</span>
                @endif
            </div>

            <h3 class="mt-5 text-xs font-bold uppercase tracking-wide text-slate-500">{{ \App\Support\SiteText::get('membership.what_you_get') }}</h3>
            <ul class="mt-2 divide-y divide-slate-200/70">
                @foreach ($worth['lines'] as $i => $line)
                    @php
                        $icon = match ($line['effect']) {
                            \App\Models\PlanEntitlement::EFFECT_VISIT_FEE_WAIVER => '🛡️',
                            \App\Models\PlanEntitlement::EFFECT_SERVICE_INCLUDED => '🛠️',
                            default => '⭐',
                        };
                    @endphp
                    <li class="flex items-center gap-3 py-2.5" data-value-line>
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-lg {{ $tones[$i % count($tones)] }}" aria-hidden="true">{{ $icon }}</span>
                        <span class="min-w-0 flex-1 text-sm text-slate-800">
                            {{-- No "5 × " when the name already says it ("5 Free Cancellations ..."). --}}
                            <span class="font-semibold">@if ($line['quantity'] > 1 && ! preg_match('/^'.$line['quantity'].'\b/', $line['name'])){{ $line['quantity'] }} × @endif{{ $line['name'] }}</span>
                            @if ($line['value'] !== null && $line['quantity'] > 1)
                                <span class="block text-xs text-slate-500">{{ $line['quantity'] }} × {{ $rs($line['unit']) }}@if ($line['now'] !== null) · {{ \App\Support\SiteText::get('membership.launch_now', ['amount' => $rs($line['now'])]) }}@endif</span>
                            @endif
                        </span>
                        <span class="shrink-0 text-right text-sm font-bold {{ $line['value'] !== null ? 'text-emerald-700' : 'text-slate-500' }}">
                            {{ $line['value'] !== null ? $rs($line['value']) : \App\Support\SiteText::get('membership.included') }}
                        </span>
                    </li>
                @endforeach
            </ul>
            @if ($worth['conditional'])
                <p class="mt-2 text-xs text-slate-500">{{ \App\Support\SiteText::get('membership.visits_note') }}</p>
            @endif
        </section>
    @endif

    @if ($notice)
        <div role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $notice }}</div>
    @endif
    @if ($error)
        <div role="alert" class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $error }}</div>
    @endif

    {{-- ------------------------------------------------------------ purchase --}}
    <section aria-labelledby="buy-heading" class="mt-6 rounded-2xl border border-slate-200 p-5">
        <h2 id="buy-heading" class="text-base font-semibold">Get this membership</h2>

        @if ($holds)
            <p class="mt-2 text-sm text-slate-600">You already have this membership.</p>
            <a href="{{ route('customer.membership.account') }}" wire:navigate
               class="mt-3 inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-5 text-sm font-semibold text-white hover:bg-blue-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                View my membership
            </a>
        @elseif (! auth()->check())
            <p class="mt-2 text-sm text-slate-600">Log in or create an account to purchase. Your membership is linked to your account and your registered address.</p>
            <a href="{{ route('customer.login') }}" wire:navigate
               class="mt-3 inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-5 text-sm font-semibold text-white hover:bg-blue-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                Log in to purchase
            </a>
        @else
            @if ($card['address_locked'])
                @if ($addresses->isEmpty())
                    <p class="mt-2 text-sm text-slate-600">This membership is registered to one saved address. Add your address first.</p>
                    <a href="{{ route('customer.addresses') }}" wire:navigate class="mt-2 inline-block text-sm font-medium text-blue-700 hover:underline">Add an address</a>
                @else
                    <label for="registered-address" class="mt-3 block text-sm font-medium text-slate-700">Registered address</label>
                    <select id="registered-address" wire:model="addressId"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-600">
                        @foreach ($addresses as $address)
                            <option value="{{ $address->id }}">{{ $address->label }} — {{ $address->address_line }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Benefits apply only to bookings made for this address.</p>
                @endif
            @endif

            @if ($card['price'] > 0 && ! $gatewayConfigured)
                <p class="mt-3 text-xs text-slate-500">Online payment isn't available in this environment.</p>
            @endif

            <button type="button" wire:click="purchase" wire:loading.attr="disabled"
                    @disabled($card['address_locked'] && $addresses->isEmpty())
                    class="mt-4 inline-flex min-h-11 items-center rounded-lg bg-blue-600 px-5 text-sm font-semibold text-white shadow-sm shadow-blue-600/25 hover:bg-blue-700 disabled:opacity-60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                {{ $mine ? 'Complete payment' : 'Buy for '.$currencySymbol.number_format($card['price'], 2) }}
            </button>
        @endif
    </section>

    {{-- ------------------------------------------------------------ benefits --}}
    <section aria-labelledby="benefits-heading" class="mt-8">
        <h2 id="benefits-heading" class="text-lg font-semibold">What's included</h2>

        <ul class="mt-4 space-y-4">
            @foreach ($card['entitlements'] as $benefit)
                @php
                    $includes = $presenter->groups($benefit['includes']);
                    $excludes = $presenter->groups($benefit['excludes']);
                @endphp
                <li class="rounded-2xl border border-slate-200 p-5" data-benefit="{{ $benefit['name'] }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <h3 class="text-base font-semibold text-slate-900">{{ $benefit['name'] }}</h3>
                        <span class="flex shrink-0 flex-wrap items-center gap-1.5">
                        @php $lineValue = $worth['lines'][$loop->index]['value'] ?? null; @endphp
                        @if ($lineValue !== null)
                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-800" data-benefit-value>{{ \App\Support\SiteText::get('membership.value', ['amount' => $rs($lineValue)]) }}</span>
                        @endif
                        <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                            @if ($benefit['total_quantity'] !== null)
                                ×{{ $benefit['total_quantity'] }}
                            @else
                                Included
                            @endif
                        </span>
                        </span>
                    </div>

                    @if ($benefit['advertised_value'] !== null && $benefit['total_quantity'])
                        <p class="mt-1 text-sm text-slate-600">
                            @if ($benefit['effect'] === 'visit_fee_waiver')
                                Cancel after the technician arrives and no work is done? The {{ $currencySymbol }}{{ number_format($benefit['advertised_value']) }} visit charge is waived. Not applied when a service is carried out.
                            @elseif ($benefit['total_quantity'] > 1)
                                Advertised value {{ $currencySymbol }}{{ number_format($benefit['advertised_value']) }} each
                                ({{ $currencySymbol }}{{ number_format($benefit['advertised_value'] * $benefit['total_quantity']) }} in total).
                            @else
                                Maximum benefit {{ $currencySymbol }}{{ number_format($benefit['advertised_value']) }}.
                            @endif
                        </p>
                    @endif
                    @if ($benefit['description'])
                        <p class="mt-2 text-sm text-slate-600">{{ $benefit['description'] }}</p>
                    @endif

                    @if ($includes)
                        <div class="mt-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Covered</h4>
                            @foreach ($includes as $group => $items)
                                @if ($group !== '')
                                    <p class="mt-2 text-sm font-medium capitalize text-slate-800">{{ $group }}</p>
                                @endif
                                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-slate-700">
                                    @foreach ($items as $item)<li>{{ $item }}</li>@endforeach
                                </ul>
                            @endforeach
                        </div>
                    @endif

                    @if ($excludes)
                        <div class="mt-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-rose-700">Not included</h4>
                            @foreach ($excludes as $group => $items)
                                @if ($group !== '')
                                    <p class="mt-2 text-sm font-medium capitalize text-slate-800">{{ $group }}</p>
                                @endif
                                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-slate-700">
                                    @foreach ($items as $item)<li>{{ $item }}</li>@endforeach
                                </ul>
                            @endforeach
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    {{-- ------------------------------------------------------- always-charged --}}
    <section aria-labelledby="charges-heading" class="mt-8 rounded-2xl bg-slate-50 p-5">
        <h2 id="charges-heading" class="text-base font-semibold">What is always chargeable</h2>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-700">
            <li>Spare parts and materials are chargeable on every use.</li>
            <li>Additional visits and work outside the covered scope are chargeable.</li>
            <li>Free cancellations waive the visit charge only when no work is done — the service itself is priced normally.</li>
        </ul>
    </section>

    {{-- ---------------------------------------------------------------- terms --}}
    @if (count($card['terms']))
        <section aria-labelledby="terms-heading" class="mt-8">
            <h2 id="terms-heading" class="text-lg font-semibold">Terms &amp; conditions</h2>
            <ol class="mt-3 list-decimal space-y-1.5 pl-5 text-sm text-slate-700">
                @foreach ($card['terms'] as $term)<li>{{ $term }}</li>@endforeach
            </ol>
        </section>
    @endif

    @if ($gatewayConfigured)
        <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
        <script>
            document.addEventListener('livewire:init', () => {
                Livewire.on('razorpay-open', (e) => {
                    const o = e.order ?? e[0]?.order;
                    if (!o || !window.Razorpay) return;
                    new window.Razorpay({
                        key: o.razorpay_key_id ?? o.key_id,
                        order_id: o.razorpay_order_id,
                        amount: o.amount,
                        currency: o.currency,
                        name: @js(\App\Models\Setting::get('branding.platform_name', '1CallFix')),
                        prefill: @js(\App\Support\RazorpayPrefill::forCurrentUser()),
                        description: @js($card['name']),
                        // Opening/closing checkout activates nothing — only the verified
                        // webhook does. The account page shows the pending state and polls.
                        handler: () => { window.location.href = @js(route('customer.membership.account')); },
                    }).open();
                });
            });
        </script>
    @endif
</div>
