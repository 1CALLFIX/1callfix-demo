{{-- How-to videos (owner 2026-12-02), /how-to-videos. Public: customers, partners and riders all have a tab.
     For search: indexable (and in the sitemap) once there is a video; each video on the tab is described to Google
     as a VideoObject, pointing at the YouTube video, so it can show in video results. --}}
@php
    $videoSchema = \App\Support\HelpVideos::grouped($audience)->flatten()->map(fn ($v) => [
        '@context' => 'https://schema.org',
        '@type' => 'VideoObject',
        'name' => $v->title,
        'description' => $v->title.' · '.\App\Support\HelpVideos::topicLabel($v->audience, $v->topic).' · 1CallFix',
        'thumbnailUrl' => [$v->thumbnailUrl(), 'https://i.ytimg.com/vi/'.$v->youtube_id.'/hqdefault.jpg'],
        'uploadDate' => $v->created_at?->toAtomString(),
        'embedUrl' => 'https://www.youtube.com/embed/'.$v->youtube_id,
        'url' => $v->watchUrl(),
        'inLanguage' => $v->language,
    ])->values()->all();
@endphp
<x-layouts.customer :title="\App\Support\SiteText::get('videos.title')" :meta-description="\App\Support\SiteText::get('videos.intro')"
                    :indexable="\App\Models\HelpVideo::where('is_active', true)->exists()" :schema="$videoSchema">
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
