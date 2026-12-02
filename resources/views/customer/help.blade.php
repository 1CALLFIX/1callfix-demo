{{-- Help centre. Every question and answer is a real, active `faqs` row —
     the same source and ordering the public API's /api/faqs already serves.
     Nothing is written here. --}}
<x-layouts.customer :title="\App\Support\SiteText::get('help.title')" :indexable="true">
    <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
        <header>
            <h1 class="text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ \App\Support\SiteText::get('help.title') }}</h1>
            <p class="mt-3 text-base text-slate-600">
                {{ \App\Support\SiteText::get('help.intro') }}
            </p>
        </header>

        {{-- How-to videos (owner 2026-12-02): watching is often easier than reading. --}}
        @if (\App\Support\HelpVideos::has('customer'))
            <a href="{{ route('customer.videos') }}" class="mt-6 flex min-h-12 items-center justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-4 text-base font-semibold text-rose-900 hover:bg-rose-100" data-testid="help-videos-link">
                <span>🎬 {{ \App\Support\SiteText::get('videos.menu') }}</span><span aria-hidden="true">→</span>
            </a>
        @endif

        @forelse ($faqGroups as $category => $faqs)
            <section aria-labelledby="faq-group-{{ \Illuminate\Support\Str::slug($category) }}" class="mt-12">
                <h2 id="faq-group-{{ \Illuminate\Support\Str::slug($category) }}"
                    class="text-lg font-semibold text-slate-900">
                    {{ $category }}
                </h2>
                <div class="mt-4 divide-y divide-slate-200 border-y border-slate-200">
                    @foreach ($faqs as $faq)
                        {{-- Native <details>: keyboard-operable and announced
                             by screen readers with no JavaScript at all. --}}
                        <details class="group py-4">
                            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-4 rounded text-left text-base font-medium text-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
                                <span>{{ $faq->question }}</span>
                                <span aria-hidden="true" class="shrink-0 text-slate-400 transition group-open:rotate-180">
                                    <x-icon name="chevron-down" class="h-4 w-4" />
                                </span>
                            </summary>
                            <p class="mt-3 text-sm leading-relaxed text-slate-600">{{ $faq->answer }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="mt-12">
                <x-ui.empty-state icon="chat"
                                  :title="\App\Support\SiteText::get('help.empty')"
                                  :description="\App\Support\SiteText::get('help.empty_note')" />
            </div>
        @endforelse

        <div class="mt-12 rounded-xl border border-slate-200 bg-slate-50 p-6">
            <h2 class="text-base font-semibold text-slate-900">{{ \App\Support\SiteText::get('help.more') }}</h2>
            <p class="mt-1.5 text-sm text-slate-600">
                {{ \App\Support\SiteText::get('help.read') }}
                <a href="{{ route('customer.terms') }}" class="font-medium text-slate-900 underline underline-offset-4">{{ \App\Support\SiteText::get('ui.terms') }}</a>
                {{ \App\Support\SiteText::get('ui.and') }}
                <a href="{{ route('customer.privacy') }}" class="font-medium text-slate-900 underline underline-offset-4">{{ \App\Support\SiteText::get('ui.privacy') }}</a>,
                {{ \App\Support\SiteText::get('help.or_see') }}
                <a href="{{ route('customer.how-it-works') }}" class="font-medium text-slate-900 underline underline-offset-4">{{ \App\Support\SiteText::get('help.how_link', ['brand' => \App\Models\Setting::get('branding.platform_name', '1CallFix')]) }}</a>.
            </p>
        </div>
    </div>
</x-layouts.customer>
