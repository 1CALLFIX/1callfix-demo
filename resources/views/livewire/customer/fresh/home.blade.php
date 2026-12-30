@php
    $t = fn (string $key, array $r = []) => \App\Support\SiteText::get($key, $r);
    $look = $active ? \App\Support\Fresh::TABS[$active] : \App\Support\Fresh::TABS['vegetables'];
@endphp
<div class="mb-bottom-nav">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <x-customer.breadcrumbs :items="[
            ['label' => $t('shop.crumb_home'), 'url' => route('customer.home')],
            ['label' => $city->name, 'url' => route('customer.city.show', $city->slug)],
            ['label' => $t('fresh.title'), 'url' => null],
        ]" />

        <header class="mt-4 flex items-center justify-between gap-4 rounded-3xl bg-gradient-to-br from-lime-100 to-green-200 px-5 py-5 sm:px-8">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-green-900 sm:text-3xl">{{ $t('fresh.title') }}</h1>
                <p class="mt-1 max-w-xl text-sm text-lime-900">{{ \Illuminate\Support\Str::ucfirst($t('fresh.intro', ['city' => $city->name, 'kinds' => $kinds])) }}</p>
                <x-customer.page-actions class="mt-3">
                    @if ($canJoin && $active !== null) <x-customer.add-yours role="commerce" /> @endif
                    <x-customer.share-button :title="$t('fresh.meta.title', ['city' => $city->name, 'kinds' => $kinds])" />
                </x-customer.page-actions>
            </div>
            <img src="{{ asset('images/home/door-fresh.svg') }}" alt="" width="96" height="96" class="h-20 w-20 shrink-0 sm:h-24 sm:w-24">
        </header>

        <x-customer.page-banners placement="page_fresh" :city="$city" />

        @if ($active === null)
            {{-- On, but no shop has anything on sale yet: what is coming, and the way in for shops (owner 2026-12-25). --}}
            <section class="mt-6 rounded-3xl border border-lime-200 bg-white p-6 text-center" data-testid="fresh-coming">
                <ul class="flex flex-wrap justify-center gap-4">
                    @foreach ($coming as $key)
                        @php $tl = \App\Support\Fresh::TABS[$key]; @endphp
                        <li class="w-20 text-center">
                            <span class="grid h-20 w-20 place-items-center rounded-2xl text-3xl" style="background:{{ $tl['soft'] }}" aria-hidden="true">{{ $tl['icon'] }}</span>
                            <span class="mt-1.5 block text-xs font-bold leading-tight text-slate-900">{{ $t('fresh.tab.'.$key) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-4 text-sm text-slate-600">{{ $t('fresh.empty', ['city' => $city->name]) }}</p>
                @if ($canJoin)
                    <a href="{{ \App\Support\AddYours::button('commerce', auth()->user())['url'] ?? route('customer.partners', ['role' => 'commerce']) }}" class="mt-4 inline-flex min-h-11 items-center rounded-full bg-lime-700 px-5 text-sm font-bold text-white hover:bg-lime-800" data-testid="fresh-join">{{ $t('fresh.join') }}</a>
                @endif
            </section>
        @else
            <nav aria-label="{{ $t('fresh.tabs') }}" class="mt-4 flex gap-2 overflow-x-auto pb-1" data-testid="fresh-tabs">
                @foreach ($tabs as $key)
                    @php $tl = \App\Support\Fresh::TABS[$key]; @endphp
                    <button type="button" wire:click="pickTab('{{ $key }}')" wire:key="tab-{{ $key }}" aria-pressed="{{ $key === $active ? 'true' : 'false' }}" data-tab="{{ $key }}"
                            @if ($key === $active) x-data x-init="$el.parentElement.scrollLeft = $el.offsetLeft - 60" @endif
                            style="{{ $key === $active ? 'background:'.$tl['colour'].';border-color:'.$tl['colour'] : 'background:'.$tl['soft'] }}"
                            @class(['inline-flex min-h-12 shrink-0 items-center gap-2 rounded-full border-2 px-4 text-sm font-bold', 'text-white' => $key === $active, 'border-transparent text-slate-900' => $key !== $active])>
                        <span class="text-xl" aria-hidden="true">{{ $tl['icon'] }}</span> {{ $t('fresh.tab.'.$key) }}
                    </button>
                @endforeach
            </nav>

            @if ($cartMessage)
                <p role="status" class="mt-3 rounded-lg bg-amber-50 px-4 py-2.5 text-sm text-amber-900">{{ $cartMessage }}</p>
            @endif

            <section class="mt-4" aria-labelledby="fresh-shops">
                <h2 id="fresh-shops" class="sr-only">{{ $t('fresh.shops') }}</h2>
                <div class="grid grid-flow-col auto-cols-[minmax(17rem,1fr)] gap-3 overflow-x-auto pb-1 sm:auto-cols-[22rem]">
                    @foreach ($shops as $s)
                        <a href="{{ route('customer.shop.store', [$city->slug, $s->slug]) }}" wire:navigate wire:key="fs-{{ $s->id }}" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3">
                            @if ($s->logo_url)
                                <img src="{{ $s->logo_url }}" alt="" class="h-14 w-14 shrink-0 rounded-xl object-cover">
                            @else
                                <span class="grid h-14 w-14 shrink-0 place-items-center rounded-xl text-2xl" style="background:{{ $look['soft'] }}" aria-hidden="true">{{ $look['icon'] }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="block truncate font-semibold text-slate-900">{{ $s->name }}</span>
                                <span class="mt-1 flex flex-wrap gap-1 text-[11px] font-semibold">
                                    @if ($s->is_open && $s->isFreshToday())<span class="rounded-full bg-lime-100 px-2 py-0.5 text-lime-900">🌿 {{ $t('fresh.badge.today') }}</span>@endif
                                    <span @class(['rounded-full px-2 py-0.5', 'bg-blue-50 text-blue-800' => $s->is_open, 'bg-slate-100 text-slate-600' => ! $s->is_open])>{{ $s->is_open ? $t('shop.open_now') : $t('shop.closed') }}</span>
                                    <x-customer.verified-badge :of="$s" />
                                    @if ($s->showsHalal())<span class="rounded-full bg-amber-50 px-2 py-0.5 text-amber-900">{{ $t('fresh.badge.halal') }}</span>@endif
                                </span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>

            <section class="mt-5" aria-labelledby="fresh-items">
                <h2 id="fresh-items" class="text-lg font-bold">{{ $t('fresh.heading.'.$active) }}</h2>
                @if ($subs->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-2" role="group" aria-labelledby="fresh-items" data-testid="fresh-subs">
                        @foreach ([['', $t('fresh.all')], ...$subs->map(fn ($c) => [$c->fresh_sub, $c->name])->all()] as [$key, $label])
                            @php $on = $key === ($sub?->fresh_sub ?? ''); @endphp
                            <button type="button" wire:click="pickKind('{{ $key }}')" wire:key="sub-{{ $key }}" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                    style="{{ $on ? 'border-color:'.$look['colour'].';color:'.$look['colour'].';background:'.$look['soft'] : '' }}"
                                    class="min-h-11 rounded-full border-2 border-slate-200 bg-white px-4 text-sm font-bold text-slate-700">{{ $label }}</button>
                        @endforeach
                    </div>
                @endif
                @if ($products->total() > 1) <x-customer.sort-by class="mt-3" :options="\App\Support\ListSort::options()" /> @endif
                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4" data-testid="fresh-items">
                    @foreach ($products as $p)
                        @if (\App\Support\Fresh::soldBy($p) && $p->activeVariants->isNotEmpty())
                            <x-shop.fresh-card :product="$p" :city="$city" :look="$look" :packs-in-cart="$packsInCart" :currency-symbol="$currencySymbol" :show-store="$shops->count() > 1" />
                        @else
                            <x-shop.product-card :product="$p" :city="$city" :qty="$inCart[$p->id] ?? 0" :currency-symbol="$currencySymbol" :show-store="$shops->count() > 1" />
                        @endif
                    @endforeach
                </div>
                <div class="mt-4">{{ $products->links() }}</div>
            </section>
        @endif
    </div>
    <livewire:customer.shop.cart-bar />
    <livewire:customer.shop.choice-sheet />
</div>
