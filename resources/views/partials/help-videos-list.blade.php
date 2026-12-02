{{-- How-to videos list (owner 2026-12-02), shared by /videos and the partner apps. $audience: customer | partner | rider;
     $tabs: audience => url (one tab per audience the page offers). Each topic has its own colour, as every section. --}}
@php
    $groups = \App\Support\HelpVideos::grouped($audience);
    $tabColour = ['customer' => 'bg-blue-600', 'partner' => 'bg-emerald-600', 'rider' => 'bg-orange-500'];
    $topicColour = ['border-blue-200 bg-blue-50', 'border-emerald-200 bg-emerald-50', 'border-amber-200 bg-amber-50', 'border-violet-200 bg-violet-50', 'border-rose-200 bg-rose-50', 'border-cyan-200 bg-cyan-50'];
@endphp
@if (count($tabs) > 1)
    <nav class="mt-5 flex flex-wrap gap-2" aria-label="{{ \App\Support\SiteText::get('videos.title') }}">
        @foreach ($tabs as $a => $url)
            <a href="{{ $url }}" @if ($a === $audience) aria-current="page" @endif data-testid="videos-tab-{{ $a }}"
               @class(['inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold',
                   ($tabColour[$a] ?? 'bg-slate-700').' text-white' => $a === $audience,
                   'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50' => $a !== $audience])>{{ \App\Support\HelpVideos::audienceLabel($a) }}</a>
        @endforeach
    </nav>
@endif

@forelse ($groups as $topic => $videos)
    <section class="mt-6 rounded-2xl border p-4 {{ $topicColour[$loop->index % count($topicColour)] }}" aria-labelledby="topic-{{ $topic }}" data-testid="videos-topic">
        <h2 id="topic-{{ $topic }}" class="text-base font-bold text-slate-900">▶ {{ \App\Support\HelpVideos::topicLabel($audience, $topic) }}</h2>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
            @foreach ($videos as $video)
                <x-help-video :video="$video" />
            @endforeach
        </div>
    </section>
@empty
    <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-600" data-testid="videos-empty">🎬 {{ \App\Support\SiteText::get('videos.empty') }}</div>
@endforelse
