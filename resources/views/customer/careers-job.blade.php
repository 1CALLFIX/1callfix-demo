@php
    use App\Support\InfoPages\CareersPage;
    $brand = \App\Services\Seo\SeoSettings::siteName();
    $t = fn (string $key, array $r = []) => \App\Support\SiteText::get($key, $r + ['brand' => $brand]);
    $c = CareersPage::colours($job->team);
    $open = $job->isAccepting();
    $sections = [
        ['key' => 'careers.job.duties', 'lines' => $job->words('duties'), 'dot' => 'bg-blue-500'],
        ['key' => 'careers.job.requirements', 'lines' => $job->words('requirements'), 'dot' => 'bg-violet-500'],
        ['key' => 'careers.job.perks', 'lines' => $job->words('perks'), 'dot' => 'bg-emerald-500'],
    ];
@endphp
{{-- One job on the Careers page (owner 2026-11-21) with its application form. A closed job keeps its page. --}}
<x-layouts.customer :title="$job->title.' · '.$job->location.' · '.$brand" :raw-title="true" :meta-description="\Illuminate\Support\Str::limit((string) $job->summary, 155)" :indexable="$open" :schema="$schema" :og-image="$shareImage" :og-image-width="$shareImage ? 1200 : null" :og-image-height="$shareImage ? 630 : null" :og-image-alt="$shareImage ? $job->title.' · '.$job->location : null">
<div class="mb-bottom-nav pb-24 lg:pb-0" data-careers-job="{{ $job->slug }}" x-data="{ formSeen: false }">

    <section class="relative overflow-hidden bg-gradient-to-br from-slate-900 via-blue-950 to-indigo-900 text-white">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full bg-blue-400/25 blur-3xl"></div>
        <div class="relative mx-auto max-w-5xl px-4 pb-10 pt-8 sm:px-6 lg:px-8">
            {{-- A real photo of the job (owner 2026-12-25): the same one as on its share picture and posters. --}}
            <img src="{{ $job->photoUrl() }}" alt="" width="240" height="240" data-job-photo class="pointer-events-none absolute right-4 top-6 h-24 w-24 rounded-2xl object-cover ring-2 ring-white/25 sm:right-6 sm:top-8 sm:h-48 sm:w-48 lg:right-8 lg:h-60 lg:w-60">
            <a href="{{ route('customer.careers') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-blue-100 hover:text-white">
                <x-icon name="arrow-left" class="h-4 w-4" /> {{ $t('careers.job.back') }}
            </a>
            <div class="mt-3 flex flex-wrap items-center gap-2 pr-24 text-xs font-bold sm:pr-52 lg:pr-64">
                @if ($job->team)<span class="rounded-full px-2.5 py-1 {{ $c['badge'] }}">{{ $job->team }}</span>@endif
                <span class="rounded-full bg-white/15 px-2.5 py-1">{{ $t('careers.type.'.$job->employment_type) }}</span>
                <span class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-1"><x-icon name="map-pin" class="h-3.5 w-3.5" />{{ CareersPage::placeName($job->location) }}</span>
                <span class="rounded-full bg-white/15 px-2.5 py-1">{{ $job->openings === 1 ? $t('careers.openings_one') : $t('careers.openings', ['count' => $job->openings]) }}</span>
                @if ($job->needs_two_wheeler)<span class="rounded-full bg-amber-300 px-2.5 py-1 text-amber-950">🛵 {{ $t('careers.job.two_wheeler') }}</span>@endif
            </div>
            <h1 class="mt-3 pr-20 text-3xl font-extrabold leading-tight tracking-tight sm:pr-52 sm:text-4xl lg:pr-64">{{ $job->words('title') }}</h1>
            @if ($job->summary)<p class="mt-3 max-w-2xl text-base text-blue-50 sm:pr-52 sm:text-lg lg:pr-0">{{ $job->words('summary') }}</p>@endif
            <div class="mt-5 flex flex-wrap items-center gap-3">
                @if ($job->pay_text)
                    <span class="inline-flex min-h-11 items-center rounded-xl bg-emerald-400 px-4 font-extrabold text-emerald-950"><span class="mr-1.5 text-sm font-bold opacity-80">{{ $t('careers.job.pay') }}</span>{{ $job->pay_text }}</span>
                @endif
                @if ($open)
                    <a href="#apply" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-amber-400 px-5 font-bold text-slate-900 hover:bg-amber-300">{{ $t('careers.job.apply_now') }}</a>
                @endif
                <x-customer.share-button :title="$job->title" round />
            </div>
            @if ($open && $job->apply_by)
                <p class="mt-3 text-sm font-semibold text-amber-200">{{ $t('careers.job.apply_by', ['date' => $job->apply_by->format('j M Y')]) }}</p>
            @endif
        </div>
    </section>

    @unless ($open)
        <div class="mx-auto max-w-5xl px-4 pt-6 sm:px-6 lg:px-8">
            <p data-job-closed class="rounded-2xl bg-amber-50 p-4 font-semibold text-amber-900 ring-1 ring-amber-200">{{ $t('careers.job.closed') }}</p>
        </div>
    @endunless

    <div class="mx-auto grid max-w-5xl gap-8 px-4 py-8 sm:px-6 lg:grid-cols-5 lg:px-8">
        <div class="space-y-6 lg:col-span-3">
            @foreach ($sections as $s)
                @if (! empty($s['lines']))
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6">
                        <h2 class="text-lg font-extrabold text-slate-900">{{ $t($s['key']) }}</h2>
                        <ul class="mt-3 space-y-2.5">
                            @foreach ($s['lines'] as $line)
                                <li class="flex gap-3 text-slate-700"><span aria-hidden="true" class="mt-2 h-2 w-2 shrink-0 rounded-full {{ $s['dot'] }}"></span><span>{{ $line }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach

            {{-- The posters (owner 2026-12-25), English and Telugu: share or save to post on WhatsApp, Instagram, Facebook. --}}
            @if ($posters !== [])
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6" data-job-posters-public>
                    <h2 class="text-lg font-extrabold text-slate-900">{{ $t('careers.poster.title') }}</h2>
                    <div class="mt-4 grid gap-5 md:grid-cols-2">
                        @foreach ($posters as $lang => $url)
                            <div x-data="{
                                    async share() {
                                        const link = window.location.origin + window.location.pathname;
                                        const text = @js($job->words('title', $lang)) + '\n' + link;
                                        const cap = window.Capacitor;
                                        if (! (cap && cap.isNativePlatform && cap.isNativePlatform())) {
                                            try {
                                                const blob = await (await fetch(@js(parse_url($url, PHP_URL_PATH)))).blob();
                                                const file = new File([blob], @js($job->slug.'-'.$lang.'.jpg'), { type: 'image/jpeg' });
                                                if (navigator.canShare && navigator.canShare({ files: [file] })) { await navigator.share({ files: [file], text }); return; }
                                            } catch (e) { if (e && e.name === 'AbortError') return; }
                                        }
                                        if (cap && cap.isPluginAvailable && cap.isPluginAvailable('Share')) {
                                            try { await cap.Plugins.Share.share({ text, url: link }); return; } catch (e) { return; }
                                        }
                                        window.open('https://wa.me/?text=' + encodeURIComponent(text), '_blank', 'noopener');
                                    },
                                }">
                                <p class="mb-2 text-sm font-bold text-slate-700">{{ \App\Services\Careers\JobPoster::LANGS[$lang] }}</p>
                                <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="{{ $job->words('title', $lang) }} · {{ CareersPage::placeName($job->location, $lang) }}" width="1080" height="1350" loading="lazy" data-public-poster="{{ $lang }}" class="h-auto w-full rounded-xl ring-1 ring-slate-200"></a>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" x-on:click="share()" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-green-600 px-4 font-bold text-white hover:bg-green-700">{{ $t('careers.poster.share') }}</button>
                                    <a href="{{ $url }}" download="{{ $job->slug }}-{{ $lang }}.jpg" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-slate-100 px-4 text-center font-bold text-slate-800 hover:bg-slate-200">{{ $t('careers.poster.download') }}</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <div class="lg:col-span-2">
            <div class="lg:sticky lg:top-24" x-intersect:enter="formSeen = true" x-intersect:leave="formSeen = false">
                @if ($open)
                    <livewire:careers.apply-form :job-id="$job->id" />
                @else
                    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                        <h2 class="text-lg font-extrabold text-slate-900">{{ $t('careers.jobs_title') }}</h2>
                        @forelse ($otherJobs as $other)
                            <a href="{{ $other->url() }}" class="mt-3 flex min-h-11 items-center justify-between gap-2 rounded-xl bg-slate-50 px-4 py-3 font-semibold text-slate-800 hover:bg-blue-50">
                                {{ $other->words('title') }} <x-icon name="chevron-right" class="h-4 w-4 shrink-0" />
                            </a>
                        @empty
                            <p class="mt-2 text-slate-600">{{ $t('careers.no_jobs') }}</p>
                            <a href="{{ route('customer.careers') }}#apply" class="mt-3 inline-flex min-h-11 items-center font-bold text-blue-700">{{ $t('careers.form.title_any') }}</a>
                        @endforelse
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($open)
        {{-- Phones: the Apply button stays at the bottom (ease-of-use rule) until the form itself is on screen. --}}
        <div x-show="! formSeen" x-transition.opacity class="fixed inset-x-0 bottom-16 z-30 border-t border-slate-200 bg-white/95 p-3 backdrop-blur lg:hidden">
            <a href="#apply" class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-blue-600 font-bold text-white">{{ $t('careers.job.apply_now') }}</a>
        </div>
    @endif
</div>
</x-layouts.customer>
