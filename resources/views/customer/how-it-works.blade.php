@php
    $platformName = \App\Models\Setting::get('branding.platform_name', '1CallFix');

    /*
     | Describes only mechanics that genuinely exist in this platform today
     | and are verifiable in the codebase: zone-scoped dispatch to eligible
     | providers, server-side pricing, and the start/completion one-time
     | codes the job lifecycle actually enforces. No guarantee, warranty,
     | timeframe or refund promise is stated here — those would be new
     | commercial claims, and this page is not the place to invent them.
     */
    $steps = [
        [
            'title' => \App\Support\SiteText::get('how.step1.title'),
            'body' => \App\Support\SiteText::get('how.step1.body'),
        ],
        [
            'title' => \App\Support\SiteText::get('how.step2.title'),
            'body' => \App\Support\SiteText::get('how.step2.body'),
        ],
        [
            'title' => \App\Support\SiteText::get('how.step3.title'),
            'body' => \App\Support\SiteText::get('how.step3.body'),
        ],
        [
            'title' => \App\Support\SiteText::get('how.step4.title'),
            'body' => \App\Support\SiteText::get('how.step4.body'),
        ],
        [
            'title' => \App\Support\SiteText::get('how.step5.title'),
            'body' => \App\Support\SiteText::get('how.step5.body'),
        ],
    ];
@endphp

<x-layouts.customer :title="\App\Support\SiteText::get('how.page_title')" :indexable="true">
    <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
        <header>
            <h1 class="text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
                {{ \App\Support\SiteText::get('how.title', ['brand' => $platformName]) }}
            </h1>
            <p class="mt-3 text-base text-slate-600">
                {{ \App\Support\SiteText::get('how.intro') }}
            </p>
        </header>

        <ol class="mt-12 space-y-10">
            @foreach ($steps as $index => $step)
                <li class="flex gap-5">
                    <span aria-hidden="true"
                          class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-blue-600 text-sm font-bold text-white">
                        {{ $index + 1 }}
                    </span>
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            <span class="sr-only">{{ \App\Support\SiteText::get('how.step', ['n' => $index + 1]) }} </span>{{ $step['title'] }}
                        </h2>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $step['body'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>

        <div class="mt-14 rounded-xl border border-slate-200 bg-slate-50 p-6">
            <h2 class="text-base font-semibold text-slate-900">{{ \App\Support\SiteText::get('how.codes.title') }}</h2>
            <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                {{ \App\Support\SiteText::get('how.codes.body') }}
            </p>
        </div>

        <p class="mt-8 text-sm text-slate-600">
            {{ \App\Support\SiteText::get('how.more') }}
            <a href="{{ route('customer.help') }}"
               class="font-medium text-slate-900 underline underline-offset-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 rounded">{{ \App\Support\SiteText::get('how.help_link') }}</a>.
        </p>
    </div>
</x-layouts.customer>
