@php $t = fn ($k, $r = []) => \App\Support\SiteText::get('propsale.'.$k, $r); @endphp
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6">
    <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    <nav aria-label="Breadcrumb" class="text-xs text-slate-500">
        <a href="{{ route('customer.city.show', $city->slug) }}" wire:navigate class="hover:underline">{{ $city->name }}</a> ›
        <a href="{{ route('customer.propsale.home', $city->slug) }}" wire:navigate class="hover:underline">{{ $t('crumb') }}</a> ›
        <span>{{ $sale->title }}</span>
    </nav>

    <x-customer.photo-gallery class="mt-3" :photos="$photos" :title="$sale->title" :item="'propsale:'.$sale->id" :cover="$card['cover']" />

    <div class="mt-5 grid gap-6 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <div>
                <p class="text-sm font-semibold text-lime-800">{{ $card['what'] }}</p>
                <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $sale->title }}</h1>
                @if ($card['where']) <p class="mt-1 text-sm text-slate-600">📍 {{ $card['where'] }}</p> @endif
            </div>

            @if ($sold)
                <p role="status" class="rounded-xl bg-violet-100 px-4 py-3 text-sm font-semibold text-violet-900" data-testid="propsale-sold">✅ {{ $t('show.sold_note') }}</p>
            @endif
            <p class="flex flex-wrap gap-2" data-testid="propsale-badges">
                @foreach ($badges as [$badge, $tone])
                    <span class="rounded-full px-3 py-1 text-sm font-semibold {{ $tone }}">{{ $badge }}</span>
                @endforeach
            </p>

            <ul class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4" data-testid="propsale-facts">
                @foreach ($facts as [$label, $value, $tone])
                    <li class="rounded-xl p-3 {{ $tone }}"><p class="text-xs opacity-80">{{ $label }}</p><p class="font-semibold">{{ $value }}</p></li>
                @endforeach
            </ul>

            @if ($sale->featureLabels())
                <section data-testid="propsale-features">
                    <h2 class="text-lg font-semibold">{{ $t('show.has') }}</h2>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($sale->featureLabels() as $label) <li class="rounded-full bg-lime-50 px-3 py-1 text-sm font-medium text-lime-900">{{ $label }}</li> @endforeach
                    </ul>
                </section>
            @endif

            @if ($sale->about)
                <section>
                    <h2 class="text-lg font-semibold">{{ $t('show.about') }}</h2>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $sale->about }}</p>
                </section>
            @endif

            <div class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-4 text-amber-950" data-testid="propsale-disclaimer">
                <p class="font-bold">⚖️ {{ $t('disclaimer.title') }}</p>
                <p class="mt-1 text-sm">{{ $t($sale->checkValid() ? 'disclaimer' : 'disclaimer.unverified') }}</p>
            </div>
        </div>

        <aside class="lg:col-span-1">
            <div class="sticky top-20">
                @if ($sold)
                    <div class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p class="inline-flex rounded-full bg-violet-600 px-3 py-1 text-sm font-bold text-white">{{ $t('show.sold') }}</p>
                        <a href="{{ route('customer.propsale.home', $city->slug) }}" wire:navigate class="flex min-h-12 w-full items-center justify-center rounded-xl bg-lime-700 px-4 font-semibold text-white hover:bg-lime-800">{{ $t('show.more') }}</a>
                    </div>
                @else
                    <livewire:customer.property-sales.contact :sale-id="$sale->id" :key="'pcontact-'.$sale->id" />
                @endif
            </div>
        </aside>
    </div>
</div>
