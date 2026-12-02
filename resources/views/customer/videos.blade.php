{{-- How-to videos (owner 2026-12-02), /videos. Public: customers, partners and riders all have a tab. --}}
<x-layouts.customer :title="\App\Support\SiteText::get('videos.title')" :indexable="true">
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6 sm:py-12 lg:px-8" data-testid="help-videos">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-slate-900">🎬 {{ \App\Support\SiteText::get('videos.title') }}</h1>
                <p class="mt-2 text-base text-slate-600">{{ \App\Support\SiteText::get('videos.intro') }}</p>
            </div>
            <x-customer.share-button :title="\App\Support\SiteText::get('videos.title')" />
        </header>
        @include('partials.help-videos-list', [
            'audience' => $audience,
            'tabs' => collect(\App\Support\HelpVideos::AUDIENCES)->mapWithKeys(fn ($a) => [$a => route('customer.videos', $a === 'customer' ? [] : ['for' => $a])])->all(),
        ])
    </div>
</x-layouts.customer>
