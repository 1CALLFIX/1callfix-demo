{{-- Fresh section (owner 2026-12-25): one calm green card, a picture per tab with something to buy. Data: Home::freshCard(). --}}
@php $t = fn (string $key, array $r = []) => \App\Support\SiteText::get($key, $r); @endphp
<section aria-labelledby="home-fresh-heading" class="mx-auto max-w-7xl px-4 py-4 sm:px-6 lg:px-8" data-testid="home-fresh">
    <div class="items-center gap-8 rounded-3xl border border-lime-200 bg-gradient-to-br from-lime-50 via-green-100 to-yellow-50 p-4 lg:flex lg:p-6">
        <div class="flex items-center justify-between gap-3 lg:block lg:w-72 lg:shrink-0">
            <div>
                <h2 id="home-fresh-heading" class="text-lg font-bold tracking-tight text-green-900 lg:text-2xl">{{ $t('home.fresh.title') }}</h2>
                <p class="text-sm text-lime-900">{{ $t('home.fresh.line') }}</p>
            </div>
            <a href="{{ $fresh['url'] }}" wire:navigate class="inline-flex min-h-11 shrink-0 items-center rounded-full bg-lime-700 px-5 text-sm font-bold text-white hover:bg-lime-800 lg:mt-4">{{ $t('home.fresh.button') }}</a>
        </div>
        <ul class="mt-4 grid flex-1 grid-cols-5 gap-2 lg:mt-0 lg:gap-5">
            @foreach ($fresh['tabs'] as $tab)
                <li>
                    <a href="{{ $tab['url'] }}" wire:navigate class="block text-center">
                        <span class="mx-auto grid aspect-square w-full max-w-28 place-items-center overflow-hidden rounded-2xl bg-white text-3xl shadow-sm lg:text-5xl" aria-hidden="true">
                            @if ($tab['image'])<img src="{{ $tab['image'] }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">@else{{ $tab['icon'] }}@endif
                        </span>
                        <span class="mt-1.5 block text-xs font-bold leading-tight text-slate-900 lg:text-sm">{{ $t('fresh.tab.'.$tab['key']) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
