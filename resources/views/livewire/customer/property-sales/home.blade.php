@php
    // Property for sale (owner 2026-12-12): land, plots, houses and flats; ✓ Verified where the team checked the papers.
    $t = fn ($k, $r = []) => \App\Support\SiteText::get('propsale.'.$k, $r);
    $chip = 'inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-medium transition';
    $on = 'border-lime-700 bg-lime-700 text-white';
    $off = 'border-slate-300 bg-white text-slate-700 hover:border-lime-500';
    $rows = [
        [$t('filter.kind'), 'kind', $kinds],
        [$t('filter.price'), 'price', $prices],
        [$t('filter.furnishing'), 'furnishing', $furnishings],
        [$t('filter.area'), 'area', $areas->count() > 1 ? $areas->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all() : []],
    ];
@endphp
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6">
    <nav aria-label="Breadcrumb" class="text-xs text-slate-500">
        <a href="{{ route('customer.city.show', $city->slug) }}" wire:navigate class="hover:underline">{{ $city->name }}</a> › <span>{{ $t('crumb') }}</span>
    </nav>
    <div class="mt-2 flex items-start justify-between gap-3">
        <div>
            <p class="text-sm font-semibold text-lime-800">{{ $t('home.kicker', ['city' => $city->name]) }}</p>
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $t('home.title') }}</h1>
            <p class="mt-1 text-sm text-slate-600">🛡️ {{ $promise }}</p>
        </div>
        <x-customer.share-button :title="$t('meta.title', ['city' => $city->name])" />
    </div>

    <x-customer.page-banners placement="page_propsale" :city="$city" />
    <a href="{{ route('customer.property-sales.create') }}" class="mt-3 inline-flex min-h-11 items-center gap-2 rounded-full bg-lime-50 px-4 text-sm font-semibold text-lime-900 ring-1 ring-lime-300 hover:bg-lime-100" data-testid="propsale-post">➕ {{ $t('home.post') }}</a>

    <div class="mt-4 space-y-3 rounded-2xl border border-lime-200 bg-lime-50/60 p-3" data-testid="propsale-filters">
        @foreach ($rows as [$label, $model, $options])
            @if ($options !== [])
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-lime-900">{{ $label }}</p>
                    <div class="mt-1.5 flex gap-2 overflow-x-auto pb-1">
                        @foreach ($options as $value => $text)
                            <button type="button" wire:click="$set('{{ $model }}', @js($$model === (string) $value ? '' : (string) $value))" aria-pressed="{{ $$model === (string) $value ? 'true' : 'false' }}" @class([$chip, $on => $$model === (string) $value, $off => $$model !== (string) $value])>{{ $text }}</button>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="$set('owner', @js($owner === '1' ? '' : '1'))" aria-pressed="{{ $owner === '1' ? 'true' : 'false' }}" @class([$chip, $on => $owner === '1', $off => $owner !== '1'])>{{ $t('filter.owner') }}</button>
            <button type="button" wire:click="$set('verified', @js($verified === '1' ? '' : '1'))" aria-pressed="{{ $verified === '1' ? 'true' : 'false' }}" @class([$chip, $on => $verified === '1', $off => $verified !== '1'])>{{ $t('filter.verified') }}</button>
            <x-customer.sort-by :options="\App\Support\ListSort::options()" />
            @if ($filtered) <button type="button" wire:click="clearFilters" class="min-h-11 px-2 text-sm font-medium text-slate-600 underline">{{ \App\Support\SiteText::get('homes.filter.clear') }}</button> @endif
        </div>
    </div>

    <ul class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-testid="propsale-cards" wire:loading.class="opacity-60">
        @forelse ($sales as $s)
            @php $c = $cards[$s->id]; @endphp
            <li class="relative" wire:key="ps-card-{{ $s->id }}">
                <a href="{{ $c['url'] }}" wire:navigate class="flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:shadow-md">
                    <div class="relative aspect-[3/2] w-full bg-slate-100">
                        @if ($c['cover']) <img src="{{ $c['cover'] }}" alt="{{ $s->title }}" class="h-full w-full object-cover" loading="lazy"> @endif
                        @if ($c['price']) <span class="absolute bottom-2 left-2 rounded-full bg-lime-700 px-3 py-1 text-sm font-bold text-white shadow">{{ $c['price'] }}</span> @endif
                    </div>
                    <div class="flex flex-1 flex-col gap-1 p-4">
                        <p class="text-xs font-semibold uppercase text-lime-800">{{ $c['what'] }}</p>
                        <h2 class="font-semibold leading-tight">{{ $s->title }}</h2>
                        @if ($c['where']) <p class="text-sm text-slate-500">📍 {{ $c['where'] }}</p> @endif
                        <p class="mt-auto flex flex-wrap gap-1.5 pt-2">@if ($c['verified']) <x-customer.verified-badge :label="$t('badge.verified')" class="text-xs" /> @endif<span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $c['tone'] }}">{{ $c['badge'] }}</span></p>
                    </div>
                </a>
                <x-customer.item-actions class="absolute right-2 top-2" :item="'propsale:'.$s->id" :title="$s->title" :image="$c['cover']" />
            </li>
        @empty
            <li class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600 sm:col-span-2 lg:col-span-3">
                {{ $filtered ? $t('home.none_filtered') : $t('home.empty') }}
                @unless ($filtered)
                    <p class="mt-4"><a href="{{ route('customer.property-sales.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full bg-lime-700 px-5 font-semibold text-white hover:bg-lime-800">➕ {{ $t('home.post') }}</a></p>
                @endunless
            </li>
        @endforelse
    </ul>
</div>
