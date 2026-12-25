{{-- Staff filling in for a partner (App\Support\FillIn): whose screens these are, the pages to fill, and the way back. --}}
@php $bar = \App\Support\FillIn::bar(); @endphp
@if ($bar)
    <div class="border-b border-amber-300 bg-amber-50 px-4 py-3" data-testid="fill-in-bar">
        <div class="mx-auto max-w-5xl">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-amber-900">✍️ You are filling in for <strong>{{ $bar['name'] }}</strong></p>
                <a href="{{ route('admin.partner-setup') }}" class="inline-flex min-h-11 items-center rounded-xl bg-blue-600 px-5 text-sm font-bold text-white">Done</a>
            </div>
            <nav class="mt-2 flex flex-wrap gap-2" aria-label="Pages to fill in">
                @foreach ($bar['pages'] as [$label, $url])
                    <a href="{{ $url }}" @if (request()->url() === strtok($url, '?')) aria-current="page" @endif
                       class="inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold {{ request()->url() === strtok($url, '?') ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-300 bg-white text-slate-700' }}">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    </div>
@endif
