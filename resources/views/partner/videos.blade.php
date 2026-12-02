{{-- How-to videos inside the partner and rider apps (owner 2026-12-02), in the partner's own app frame. --}}
<x-dynamic-component :component="$layout" :title="\App\Support\SiteText::get('videos.title')">
    <div class="mx-auto max-w-3xl" data-testid="help-videos">
        <h1 class="text-2xl font-bold tracking-tight">🎬 {{ \App\Support\SiteText::get('videos.title') }}</h1>
        <p class="mt-1 text-sm text-slate-600">{{ \App\Support\SiteText::get('videos.intro') }}</p>
        @include('partials.help-videos-list', ['audience' => $audience, 'tabs' => $tabs])
    </div>
</x-dynamic-component>
