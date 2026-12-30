{{-- F3: a city's services page, /{city}/services (was /{city} before the city hub, 2026-11-01). Copy comes from the
     franchise-edited city_page_contents row, if any. --}}
<div class="mb-bottom-nav">
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-customer.breadcrumbs :items="[
            ['label' => \App\Support\SiteText::get('city.crumb_home'), 'url' => route('customer.home')],
            ['label' => $city->name, 'url' => route('customer.city.show', $city->slug)],
            ['label' => \App\Support\SiteText::get('city.crumb_services'), 'url' => null],
        ]" />

        <header class="mt-4">
            <div class="flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ $heading }}</h1>
                <x-customer.page-actions>
                    <x-customer.add-yours role="service" />
                    <x-customer.share-button :title="$heading" />
                </x-customer.page-actions>
            </div>
            @if ($intro)
                <p class="mt-2 max-w-2xl whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ $intro }}</p>
            @endif
        </header>

        <x-customer.page-banners placement="page_services" :city="$city" />

        <section class="mt-8" aria-label="Categories in {{ $city->name }}">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($categories as $category)
                    <x-customer.category-tile :category="$category" />
                @endforeach
            </div>
        </section>

        <x-customer.faq section="services" :city="$city" />
    </div>
</div>
