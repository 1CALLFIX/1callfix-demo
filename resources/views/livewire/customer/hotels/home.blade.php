<?php
    $t = fn ($k, $r = []) => \App\Support\SiteText::get($k, $r);
    $field = 'mt-1 block min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-base shadow-sm focus:outline focus:outline-2 focus:outline-blue-600';
    $chip = 'inline-flex min-h-10 items-center rounded-full border px-3 text-sm font-medium transition';
?>
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6">
    <nav aria-label="Breadcrumb" class="text-xs text-slate-500">
        <a href="{{ route('customer.city.show', $city->slug) }}" wire:navigate class="hover:underline">{{ $city->name }}</a> ›
        <span>{{ $t('hotel.crumb') }}</span>
    </nav>
    <div class="mt-2 flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap">
        <div>
            <p class="text-sm font-semibold text-blue-600">{{ $t('hotel.home.kicker', ['city' => $city->name]) }}</p>
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $t('hotel.home.title') }}</h1>
        </div>
        <x-customer.page-actions>
            <x-customer.add-yours role="hotel" />
            <x-customer.share-button :title="$t('hotel.meta.title', ['city' => $city->name])" />
        </x-customer.page-actions>
    </div>

    <x-customer.page-banners placement="page_hotels" :city="$city" />

    {{-- ── near me, map (step 3); the words come from the top-bar search (one search) ── --}}
    <div class="mt-5 flex flex-wrap items-center gap-2" x-data="{ locating: false, denied: false }">
        @if (trim($q) !== '')
            <button type="button" wire:click="$set('q', '')" class="{{ $chip }} border-blue-600 bg-blue-50 text-blue-700" data-testid="hotel-q-chip">&ldquo;{{ \Illuminate\Support\Str::limit($q, 30) }}&rdquo; &times;</button>
        @endif
        @if ($hasNear)
            <button type="button" wire:click="$set('near', '')" class="{{ $chip }} border-blue-600 bg-blue-50 text-blue-700">📍 {{ $t('hotel.search.near_clear') }}</button>
        @else
            <button type="button" class="{{ $chip }} border-slate-300 bg-white text-slate-700" data-testid="hotel-near-me"
                    x-on:click="if (! navigator.geolocation) { denied = true; return; } locating = true; navigator.geolocation.getCurrentPosition((p) => { locating = false; $wire.set('near', p.coords.latitude.toFixed(5) + ',' + p.coords.longitude.toFixed(5)); }, () => { locating = false; denied = true; }, { timeout: 10000 })"
                    x-bind:disabled="locating">📍 {{ $t('hotel.search.near_me') }}</button>
        @endif
        @if ($mapKey && $mapPoints !== [])
            <button type="button" wire:click="$toggle('showMap')" class="{{ $chip }} border-slate-300 bg-white text-slate-700" data-testid="hotel-map-toggle">{{ $showMap ? $t('hotel.map.hide') : $t('hotel.map.show') }}</button>
        @endif
        <p x-show="denied" x-cloak class="w-full text-sm text-amber-800">{{ $t('hotel.search.no_location') }}</p>
    </div>

    {{-- ── search ── --}}
    <div class="mt-3 grid grid-cols-2 gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-5" data-testid="hotel-search">
        <label class="text-sm font-medium text-slate-700">{{ $t('hotel.search.check_in') }}
            <input type="date" wire:model.live="checkIn" value="{{ $in }}" min="{{ now()->toDateString() }}" class="{{ $field }}">
        </label>
        <label class="text-sm font-medium text-slate-700">{{ $t('hotel.search.check_out') }}
            <input type="date" wire:model.live="checkOut" value="{{ $out }}" min="{{ $in }}" class="{{ $field }}">
        </label>
        <label class="text-sm font-medium text-slate-700">{{ $t('hotel.search.rooms') }}
            <select wire:model.live="rooms" class="{{ $field }}">
                @for ($i = 1; $i <= $maxRooms; $i++) <option value="{{ $i }}">{{ $i }}</option> @endfor
            </select>
        </label>
        <label class="text-sm font-medium text-slate-700">{{ $t('hotel.search.guests') }}
            <select wire:model.live="adults" class="{{ $field }}">
                @for ($i = 1; $i <= max(10, $maxRooms * 3); $i++) <option value="{{ $i }}">{{ $i }}</option> @endfor
            </select>
        </label>
        <label class="text-sm font-medium text-slate-700">{{ $t('hotel.search.children') }}
            <select wire:model.live="children" class="{{ $field }}" data-testid="hotel-children">
                @for ($i = 0; $i <= 6; $i++) <option value="{{ $i }}">{{ $i }}</option> @endfor
            </select>
        </label>
    </div>

    {{-- ── sort + filters ── --}}
    <div class="relative mt-4 flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Sort">
        @foreach (['featured' => 'hotel.sort.featured', 'price' => 'hotel.sort.price', 'price_high' => 'ui.sort.price_high', 'rating' => 'hotel.sort.rating', 'new' => 'ui.sort.newest'] + ($hasNear ? ['distance' => 'hotel.sort.distance'] : []) as $code => $key)
            <button type="button" wire:click="$set('sort', '{{ $code }}')" @class([$chip, 'shrink-0 whitespace-nowrap', 'border-blue-600 bg-blue-600 text-white' => $sort === $code, 'border-slate-300 bg-white text-slate-700' => $sort !== $code])>{{ $t($key) }}</button>
        @endforeach
        <button type="button" wire:click="$toggle('breakfast')" @class([$chip, 'border-blue-600 bg-blue-50 text-blue-700' => $breakfast, 'border-slate-300 bg-white text-slate-700' => ! $breakfast])>{{ $t('hotel.filter.breakfast') }}</button>
        <select wire:model.live="maxPrice" aria-label="{{ $t('hotel.filter.max_price') }}" class="{{ $chip }} border-slate-300 bg-white pr-8 text-slate-700">
            <option value="0">{{ $t('hotel.filter.any_price') }}</option>
            @foreach ($priceSteps as $p) <option value="{{ $p }}">{{ $t('hotel.filter.up_to', ['amount' => '₹'.number_format($p)]) }}</option> @endforeach
        </select>
    </div>
    @if ($allFacilities !== [])
        <div class="relative mt-2 flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Facilities">
            @foreach ($allFacilities as $f)
                {{-- relative: the hidden checkbox stays inside its chip; without it the far-right chips' boxes stretched the page sideways on phones (owner 2026-11-12). --}}
                <label class="{{ $chip }} relative shrink-0 cursor-pointer border-slate-300 bg-white text-slate-700 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50 has-[:checked]:text-blue-700">
                    <input type="checkbox" value="{{ $f }}" wire:model.live="facilities" class="sr-only">{{ $f }}
                </label>
            @endforeach
        </div>
    @endif

    {{-- ── map (step 3): every hotel in the list, tap a pin for its page ── --}}
    @if ($showMap && $mapKey && $mapPoints !== [])
        <div wire:key="hotel-map-{{ md5(json_encode([$mapPoints, $here ?? null])) }}" data-hotel-map='@json(['points' => $mapPoints, 'here' => $here ?? null, 'key' => $mapKey])' x-data x-init="window.cfHotelMap && window.cfHotelMap($el)"
             class="mt-4 h-72 w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 sm:h-96" data-testid="hotel-map" role="region" aria-label="{{ $t('hotel.map.show') }}"></div>
    @endif

    {{-- ── hotels ── --}}
    <ul class="mt-5 space-y-4" data-testid="hotel-cards">
        @forelse ($cards as $c)
            <li>
                <a href="{{ $c['url'] }}" wire:navigate @class(['flex flex-col overflow-hidden rounded-2xl border bg-white shadow-sm transition hover:shadow-md sm:flex-row', 'border-slate-200' => $c['available'], 'border-slate-200 opacity-70' => ! $c['available']])>
                    <div class="relative aspect-[3/2] w-full shrink-0 bg-slate-100 sm:aspect-auto sm:w-64">
                        @if ($c['photo']) <img src="{{ $c['photo'] }}" alt="{{ $c['hotel']->name }}" class="h-full w-full object-cover" loading="lazy"> @endif
                        @if ($c['featured']) <span class="absolute left-2 top-2 rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-slate-900">{{ $t('hotel.card.featured') }}</span> @endif
                    </div>
                    <div class="flex flex-1 flex-col gap-2 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold leading-tight">{{ $c['hotel']->name }}</h2>
                                <x-customer.verified-badge :of="$c['hotel']" />
                                <p class="text-sm text-slate-500">{{ $c['type'] }} · {{ \Illuminate\Support\Str::limit($c['hotel']->address_line, 60) }}</p>
                                @if ($c['distance']) <p class="text-sm font-medium text-blue-700" data-testid="hotel-distance">📍 {{ $c['distance'] }}</p> @endif
                            </div>
                            @if ($c['rating'])
                                <span class="shrink-0 rounded-lg bg-emerald-600 px-2 py-1 text-sm font-bold text-white">★ {{ $t('hotel.card.rating', ['avg' => $c['rating']['avg'], 'n' => $c['rating']['n']]) }}</span>
                            @endif
                        </div>
                        @if ($c['facilities'] !== [])
                            <p class="text-xs text-slate-600">{{ implode(' · ', array_slice($c['facilities'], 0, 4)) }}</p>
                        @endif
                        <div class="mt-auto flex items-end justify-between gap-3">
                            <div class="text-xs">
                                @if ($c['cancel']) <p class="font-semibold text-emerald-700">✓ {{ $c['cancel'] }}</p> @endif
                                @if ($c['left']) <p class="font-semibold text-red-600">{{ $c['left'] }}</p> @endif
                            </div>
                            @if ($c['available'])
                                <div class="text-right">
                                    <p class="text-xl font-bold">{{ $c['perNightText'] }}</p>
                                    <p class="text-xs text-slate-500">{{ $c['priceNote'] }}</p>
                                    <p class="text-xs text-slate-500">{{ $c['totalText'] }}</p>
                                </div>
                            @else
                                <p class="text-sm font-semibold text-slate-500">{{ $t('hotel.card.full') }}</p>
                            @endif
                        </div>
                    </div>
                </a>
                @if ($c['available'] && $c['quickBook'])
                    <a href="{{ $c['quickBook'] }}" class="mt-2 flex min-h-11 items-center justify-between rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700" data-testid="hotel-quick-book">
                        <span>{{ $t('hotel.card.book_now') }} · {{ $c['quickRoom'] }}</span><span>{{ $c['perNightText'] }} →</span>
                    </a>
                @endif
            </li>
        @empty
            <li class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600">{{ $t('hotel.empty') }}
                @if (trim($q) === '' && $maxPrice <= 0 && ! $breakfast && $facilities === []) <p class="mt-4"><x-customer.add-yours role="hotel" /></p> @endif
            </li>
        @endforelse
    </ul>

    @script
    <script>
        // Step 3: Google map with a pin per hotel (same browser key as the address map). Loaded only when "Map" is on.
        // Works whichever runs first: this script or the map element's x-init (a link that opens with the map on).
        window.cfHotelMap = (el) => {
            if (! el || el.dataset.drawn) return;
            el.dataset.drawn = '1';
            const { points, here, key } = JSON.parse(el.dataset.hotelMap);
            const draw = () => {
                const map = new google.maps.Map(el, { center: points[0], zoom: 13, mapTypeControl: false, streetViewControl: false });
                const bounds = new google.maps.LatLngBounds();
                points.forEach((p) => {
                    const m = new google.maps.Marker({ position: { lat: p.lat, lng: p.lng }, map, title: p.name, label: p.price ? { text: p.price, fontSize: '11px', fontWeight: '700' } : undefined });
                    m.addListener('click', () => { window.location.href = p.url; });
                    bounds.extend(m.getPosition());
                });
                if (here) { bounds.extend({ lat: here[0], lng: here[1] }); new google.maps.Marker({ position: { lat: here[0], lng: here[1] }, map, title: 'You' }); }
                if (points.length > 1 || here) map.fitBounds(bounds, 40);
            };
            if (window.google?.maps?.Map) { draw(); return; }
            (window.__cfHotelMapQueue ||= []).push(draw);
            if (window.__cfHotelMapLoading) return;
            window.__cfHotelMapLoading = true;
            window.__cfHotelMapReady = () => { (window.__cfHotelMapQueue || []).splice(0).forEach((f) => f()); };
            const s = document.createElement('script');
            s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&v=weekly&callback=__cfHotelMapReady';
            s.async = true;
            document.head.appendChild(s);
        };
        document.querySelectorAll('[data-hotel-map]').forEach((el) => window.cfHotelMap(el));
    </script>
    @endscript
</div>
