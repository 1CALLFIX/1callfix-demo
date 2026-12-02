{{-- One how-to video (owner 2026-12-02: YouTube, so the app stays light). Until someone taps, the page holds only
     YouTube's small picture (about 10 KB, loaded lazily). A tap swaps in YouTube's player (youtube-nocookie, no cookies
     before play). The <template> is never loaded by the browser until then. --}}
@props(['video', 'compact' => false])
@php $label = \App\Support\SiteText::get('videos.play', ['name' => $video->title]); @endphp
<figure {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl border border-slate-200 bg-white']) }} x-data="{ on: false }" data-help-video="{{ $video->youtube_id }}">
    <div class="relative aspect-video bg-slate-900">
        <button type="button" x-show="! on" x-on:click="on = true" aria-label="{{ $label }}" class="group absolute inset-0 h-full w-full">
            <img src="{{ $video->thumbnailUrl() }}" alt="" loading="lazy" decoding="async" width="320" height="180" class="h-full w-full object-cover opacity-90 group-hover:opacity-100">
            <span aria-hidden="true" class="absolute left-1/2 top-1/2 flex h-14 w-14 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-red-600 text-2xl text-white shadow-lg group-hover:scale-105">▶</span>
        </button>
        <template x-if="on">
            <iframe src="{{ $video->embedUrl() }}" title="{{ $video->title }}" class="absolute inset-0 h-full w-full" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
        </template>
    </div>
    @unless ($compact)
        <figcaption class="flex items-start justify-between gap-2 px-3 py-2.5">
            <span class="text-sm font-semibold text-slate-900">{{ $video->title }}</span>
            <span class="flex shrink-0 flex-col items-end gap-1">
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">{{ \App\Support\HelpVideos::LANGUAGES[$video->language] ?? $video->language }}</span>
                {{-- Plays here in the app; this opens it in YouTube to like, subscribe or share (owner 2026-12-02). --}}
                <a href="{{ $video->watchUrl() }}" target="_blank" rel="noopener" data-testid="help-video-youtube"
                   class="inline-flex min-h-8 items-center text-xs font-semibold text-red-700 underline-offset-2 hover:underline">{{ \App\Support\SiteText::get('videos.youtube') }} ↗</a>
            </span>
        </figcaption>
    @endunless
</figure>
