{{-- How-to videos (owner 2026-12-02) in the partner and rider apps: one colourful row to Partner → Videos. Hidden until
     Admin → How-to videos has at least one video for partners or riders, so nobody lands on an empty page. --}}
@if (\App\Support\HelpVideos::has('partner') || \App\Support\HelpVideos::has('rider'))
    <a href="{{ route('partner.videos') }}" wire:navigate data-testid="partner-videos-link"
       {{ $attributes->merge(['class' => 'flex min-h-12 items-center justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-4 text-sm font-semibold text-rose-900 hover:bg-rose-100']) }}>
        <span>🎬 {{ \App\Support\SiteText::get('videos.menu') }}</span><span aria-hidden="true">→</span>
    </a>
@endif
