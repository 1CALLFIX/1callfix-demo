@php
    $user = auth()->user();
@endphp

{{--
    Account landing page (Phase B shell; Phase E6 wired the sections to their
    real screens). Still shows only what the session already knows about the
    customer — name and phone — but the section list below is now real
    navigation to the booking history, saved addresses and wallet that E6
    built. Membership links to its own page (customer.membership.account).
--}}
<x-layouts.customer title="Your account">
    <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">

        <header class="flex items-center gap-4">
            <span aria-hidden="true"
                  class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-slate-100 text-lg font-semibold text-slate-700">
                {{ \Illuminate\Support\Str::of($user->name)->substr(0, 1)->upper() }}
            </span>
            <div class="min-w-0">
                <h1 class="truncate text-2xl font-bold tracking-tight text-slate-900">{{ $user->name }}</h1>
                <p class="mt-0.5 text-sm text-slate-600">{{ $user->phone }}</p>
            </div>
        </header>

        <section aria-labelledby="account-sections-heading" class="mt-10">
            <h2 id="account-sections-heading" class="text-sm font-semibold uppercase tracking-wide text-slate-500">
                Your account
            </h2>
            <ul class="mt-4 divide-y divide-slate-200 border-y border-slate-200">
                @php
                    // Owner 2026-11-16: My Orders, Saved and Earnings live in the header menu and are NOT repeated here;
                    // this page holds only what the menu does not.
                    $accountSections = [];
                    // Field associates (owner 2026-11-23): an associate's shops, progress and rewards, first in the list.
                    if (\App\Models\FieldAssociate::where('user_id', $user->id)->exists()) {
                        $accountSections[] = ['🤝 My field work', 'Shops you added, how far each one has come, and your rewards.', route('customer.field-work')];
                    }
                    $accountSections = [...$accountSections,
                        ['Saved addresses', 'Keep the places you book for most.', route('customer.addresses')],
                        ['Membership', 'Plan benefits, what you have used, renewal.', route('customer.membership.account')],
                    ];
                    // Rent anything (owner decision 2026-11-18): only where posting is open, or for someone who already posted.
                    if (\App\Services\RentalItems\RentalItemService::postingZones()->isNotEmpty() || \App\Models\RentalItem::where('user_id', $user->id)->where('deal', 'rent')->exists()) {
                        $accountSections[] = ['Rent out your things', 'Camera, speaker, furniture, tools: post them and earn. No commission.', route('customer.rent-items')];
                    }
                    // Second-hand (owner 2026-11-19): the same rule, for used things people sell.
                    if (\App\Services\RentalItems\RentalItemService::postingZones('sell')->isNotEmpty() || \App\Models\RentalItem::where('user_id', $user->id)->where('deal', 'sell')->exists()) {
                        $accountSections[] = ['Second-hand: post your used things', 'Furniture, fridge, phone, cycle: turn them into money. No commission.', route('customer.secondhand-items')];
                    }
                    // Property for sale (owner 2026-12-12): the same rule; and any property an agent posted in this person's name.
                    if (\App\Services\PropertySales\PropertySaleService::postingZones()->isNotEmpty() || \App\Models\PropertySale::where('user_id', $user->id)->exists()) {
                        $accountSections[] = ['🏡 Sell land or a house', 'Farm land, plots, houses, flats. We check the papers, buyers call you. No commission.', route('customer.property-sales')];
                    }
                    if (\App\Livewire\Customer\Account\PropertiesForMe::query($user)->exists()) {
                        $accountSections[] = ['🤝 Agents selling for you', 'See the price buyers see, OK a new price, or stop an agent.', route('customer.properties-for-me')];
                    }
                @endphp
                @foreach ($accountSections as [$sectionTitle, $sectionBody, $sectionUrl])
                    <li>
                        <a href="{{ $sectionUrl }}" wire:navigate
                           class="flex items-center justify-between gap-4 py-4 transition hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-slate-900">{{ $sectionTitle }}</p>
                                <p class="mt-0.5 text-sm text-slate-600">{{ $sectionBody }}</p>
                            </div>
                            <x-icon name="arrow-right" class="h-4 w-4 shrink-0 text-slate-400" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Opt-in web push (Phase 2). Only rendered where the browser
             supports it and permission isn't already granted;
             window.pushNotifications comes from resources/js/push-notifications.js
             in the customer layout. Silently absent if Firebase env isn't built. --}}
        <div x-data="{
                show: false,
                busy: false,
                msg: '',
                async init() {
                    this.show = window.pushNotifications
                        ? (await window.pushNotifications.isSupported()) && window.Notification && Notification.permission !== 'granted'
                        : false;
                },
                async enable() {
                    this.busy = true; this.msg = '';
                    const ok = await window.pushNotifications.enable();
                    this.busy = false;
                    if (ok) { this.show = false; } else { this.msg = 'Could not enable notifications. Check your browser site settings.'; }
                }
             }"
             x-show="show" style="display: none" class="mt-10">
            <div class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-slate-900">Enable notifications</p>
                    <p class="mt-0.5 text-sm text-slate-600">Get booking updates on this device even when the app is closed.</p>
                    <p x-show="msg" x-text="msg" class="mt-1 text-sm text-rose-700"></p>
                </div>
                <button type="button" x-on:click="enable()" x-bind:disabled="busy"
                        class="inline-flex min-h-11 shrink-0 items-center rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60">
                    <span x-show="!busy">Enable</span>
                    <span x-show="busy">Enabling…</span>
                </button>
            </div>
        </div>

        <div class="mt-10">
            <form method="POST" action="{{ route('customer.logout') }}">
                @csrf
                <button type="submit"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
                    Log out
                </button>
            </form>
            {{-- Google Play account deletion (owner 2026-11-05). --}}
            <a href="{{ route('account.delete') }}" data-testid="delete-account-link"
               class="mt-6 inline-flex min-h-11 items-center text-sm font-medium text-rose-700 underline underline-offset-4">{{ \App\Support\SiteText::get('account.delete.link') }}</a>
        </div>
    </div>
</x-layouts.customer>
