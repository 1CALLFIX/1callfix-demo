{{--
    Search box with live suggestions (Phase C; autocomplete widened in the
    homepage-search-banners work).

    ── Why it is a <form> ────────────────────────────────────────────────────
    wire:submit means Enter works, the browser shows a search affordance, and
    the control behaves like a search box. Submitting REDIRECTS to the search
    screen, so the result has a shareable URL and a real history entry.

    ── Autocomplete behaviour ───────────────────────────────────────────────
    - Focus with an empty field shows a default list (most-booked / newest
      services). search-bar.js posts `focusField` on first focus.
    - Typing (≥ 2 chars, debounced) shows matching categories as their own
      group, then matching services grouped under their category name.
    - Arrow keys move a visual cursor through the options, Enter opens the
      active one, Escape closes the list. That cursor lives in
      resources/js/search-bar.js; everything it drives is in this markup
      (`data-search-input`, `data-search-option`, the option ids).

    ── Accessibility ─────────────────────────────────────────────────────────
    APG combobox pattern: role="combobox" with aria-expanded / aria-controls
    / aria-autocomplete / aria-activedescendant on the input; the popup is a
    role="listbox" of role="option" links, sectioned with role="group" +
    aria-labelledby. A polite live region reports how many suggestions were
    found. Without JavaScript every option is still a reachable link.

    ── Why debounced ────────────────────────────────────────────────────────
    Every keystroke is a server round trip in Livewire. 250ms collapses a
    typing burst into one request. The minimum length is enforced again in
    SearchBar::suggestionPayload() — the debounce is an optimisation, never
    the guard.
--}}

@php
    $listId = 'search-suggestions-'.$this->getId();
    $inputId = 'search-input-'.$this->getId();
    $hasResults = $showSuggestions && $resultCount > 0;
    // One running counter across every group so each option gets a stable,
    // unique id for aria-activedescendant and the arrow-key cursor.
    $optSeq = 0;
@endphp

<form wire:submit="submit"
      role="search"
      data-search-bar
      @class(['relative', 'w-full' => ! $compact || $pill, 'w-full sm:w-44 lg:w-56' => $compact && ! $pill])>

    <label for="{{ $inputId }}" class="sr-only">{{ \App\Support\SiteText::get('ui.search_label') }}</label>

    @if ($boxColor && $compact)
        <style>#{{ $inputId }}::placeholder { color: {{ $boxColor }}; opacity: 1; }</style>
    @endif

    <div class="flex gap-2">
        <div class="relative flex-1">
            <span aria-hidden="true" class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center">
                <x-icon name="magnifying-glass" class="h-5 w-5 text-slate-400" />
            </span>

            <input id="{{ $inputId }}"
                   type="search"
                   data-search-input
                   data-placeholder-examples="{{ json_encode($placeholderExamples) }}"
                   data-rotate-ms="{{ $rotateMs }}"
                   wire:model.live.debounce.250ms="term"
                   wire:keydown.escape="dismiss"
                   autocomplete="off"
                   role="combobox"
                   aria-expanded="{{ $hasResults ? 'true' : 'false' }}"
                   aria-controls="{{ $listId }}"
                   aria-autocomplete="list"
                   placeholder="{{ $placeholderExamples[0] ?? \App\Support\SiteText::get('ui.search_label') }}"
                   @class([
                       'customer-search block w-full text-slate-900 placeholder:text-slate-400',
                       'rounded-lg border border-slate-300 bg-white py-3 pl-11 text-base min-h-12 pr-10 shadow-sm focus:border-blue-500 focus:outline focus:outline-2 focus:outline-offset-0 focus:outline-blue-600' => ! $compact,
                       // Header (compact) field: shorter and quieter (1CF-HEADER-SEARCH-SIZE-001).
                       'rounded-lg border border-slate-300 bg-white py-2 pl-10 min-h-10 pr-9 shadow-sm focus:border-blue-500 focus:outline focus:outline-2 focus:outline-offset-0 focus:outline-blue-600' => $compact && ! $pill,
                       // Pill variant: lives inside the combined location+search bar, which draws the border/focus ring.
                       'rounded-full border-0 bg-transparent py-2 pl-9 pr-9 min-h-10 shadow-none focus:outline-none focus:ring-0' => $pill,
                       $boxSize => $compact,
                   ])>

            @if ($term !== '')
                <button type="button"
                        wire:click="clear"
                        @class(['absolute inset-y-0 grid w-10 place-items-center text-slate-400 transition hover:text-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600', 'right-0' => true])>
                    <span class="sr-only">{{ \App\Support\SiteText::get('ui.clear_search') }}</span>
                    <x-icon name="x-circle" class="h-5 w-5" />
                </button>
            @elseif (\App\Support\SiteControls::voiceSearch())
                {{-- Voice search (owner 2026-11-07). Hidden until search-bar.js finds a browser that can listen and adds
                     html.cf-voice; the spoken words go into this box like typing. --}}
                @once
                    <style>[data-voice-btn]{display:none}html.cf-voice [data-voice-btn]{display:grid}[data-voice-btn][data-listening]{color:#dc2626}</style>
                @endonce
                <button type="button" data-voice-btn wire:ignore
                        data-voice-listening="{{ \App\Support\SiteText::get('search.voice_listening') }}"
                        data-voice-failed="{{ \App\Support\SiteText::get('search.voice_failed') }}"
                        data-voice-blocked="{{ \App\Support\SiteText::get('search.voice_blocked') }}"
                        title="{{ \App\Support\SiteText::get('search.voice_start') }}"
                        class="absolute inset-y-0 right-0 w-10 place-items-center text-slate-500 transition hover:text-blue-600 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                    <span class="sr-only">{{ \App\Support\SiteText::get('search.voice_start') }}</span>
                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v4M8 21h8"/></svg>
                </button>
            @endif
        </div>

        @unless ($compact)
            <button type="submit"
                    class="inline-flex min-h-12 items-center justify-center rounded-lg bg-blue-600 px-6 text-sm font-semibold text-white transition hover:bg-blue-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                Search
            </button>
        @endunless
    </div>

    <p wire:loading wire:target="term" class="mt-1 text-xs text-slate-500">{{ \App\Support\SiteText::get('ui.searching') }}</p>
    <p data-voice-status wire:ignore role="status" aria-live="polite" @class(['text-xs font-medium text-slate-600 empty:hidden', 'absolute left-0 top-full mt-1 rounded-md bg-white px-2 py-1 shadow' => $pill, 'mt-1' => ! $pill])></p>

    <p role="status" aria-live="polite" class="sr-only">
        @if ($showSuggestions)
            {{ $resultCount }} {{ \Illuminate\Support\Str::plural('suggestion', $resultCount) }} available
        @endif
    </p>

    @if ($showSuggestions)
        <div @class(['absolute top-full z-50 overflow-hidden border border-slate-200 bg-white', 'inset-x-0 mt-1 rounded-lg shadow-lg' => ! $pill, 'left-0 mt-3 w-[24rem] max-w-[calc(100vw-2rem)] rounded-2xl shadow-2xl shadow-slate-900/15' => $pill])
             data-search-panel>

            {{-- ---------- Default list (empty, focused field) ---------- --}}
            @if ($isDefault)
                @if ($defaultServices->isNotEmpty())
                    <p id="{{ $listId }}-h-default" class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        {{ $defaultHeading }}
                    </p>
                    <div id="{{ $listId }}" role="listbox" aria-label="{{ $defaultHeading }}"
                         class="max-h-80 overflow-y-auto pb-1">
                        @foreach ($defaultServices as $service)
                            @php $optId = $listId.'-opt-'.$optSeq++; @endphp
                            <a href="{{ \App\Support\Seo\PublicUrl::service($service) }}"
                               role="option" id="{{ $optId }}" data-search-option aria-selected="false" tabindex="-1"
                               class="flex min-h-12 items-center gap-3 px-4 py-2 text-left transition hover:bg-slate-50 data-[active=true]:bg-slate-100 focus-visible:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                                <x-customer.result-icon :name="$service->category?->name ?? $service->name"
                                                        :color="$service->category?->color"
                                                        :image-url="$service->category?->image_url" />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-slate-900">{{ $service->name }}</span>
                                    @if ($service->category)
                                        <span class="block truncate text-xs text-slate-500">{{ $service->category->name }}</span>
                                    @endif
                                </span>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p id="{{ $listId }}" class="px-4 py-4 text-sm text-slate-600">
                        Start typing to search for a service.
                    </p>
                @endif

            {{-- ---------- No matches for a typed term ---------- --}}
            @elseif ($resultCount === 0)
                <p id="{{ $listId }}" class="px-4 py-4 text-sm text-slate-600">
                    Nothing matched “{{ $term }}”. Try a shorter word, or
                    <a href="{{ route('customer.categories.index') }}" class="font-medium text-slate-900 underline underline-offset-4">browse the categories</a>.
                </p>

            {{-- ---------- Matches, grouped ---------- --}}
            @else
                <div id="{{ $listId }}" role="listbox" aria-label="{{ \App\Support\SiteText::get('ui.search_suggestions') }}"
                     class="max-h-96 overflow-y-auto">

                    @if ($matchedCategories->isNotEmpty())
                        <div role="group" aria-labelledby="{{ $listId }}-h-categories">
                            <p id="{{ $listId }}-h-categories" class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">
                                Categories
                            </p>
                            @foreach ($matchedCategories as $category)
                                @php $optId = $listId.'-opt-'.$optSeq++; @endphp
                                <a href="{{ \App\Support\Seo\PublicUrl::category($category) }}"
                                   role="option" id="{{ $optId }}" data-search-option aria-selected="false" tabindex="-1"
                                   class="flex min-h-12 items-center gap-3 px-4 py-2 text-left transition hover:bg-slate-50 data-[active=true]:bg-slate-100 focus-visible:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                                    <x-customer.result-icon :name="$category->name"
                                                            :color="$category->color"
                                                            :image-url="$category->image_url" />
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{{ $category->name }}</span>
                                    <span class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-500">{{ \App\Support\SiteText::get('ui.category') }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @foreach ($serviceGroups as $group)
                        @php $groupHeadingId = $listId.'-h-g'.$loop->index; @endphp
                        <div role="group" aria-labelledby="{{ $groupHeadingId }}">
                            <p id="{{ $groupHeadingId }}" class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">
                                {{ $group['name'] }}
                            </p>
                            @foreach ($group['services'] as $service)
                                @php $optId = $listId.'-opt-'.$optSeq++; @endphp
                                <a href="{{ \App\Support\Seo\PublicUrl::service($service) }}"
                                   role="option" id="{{ $optId }}" data-search-option aria-selected="false" tabindex="-1"
                                   class="flex min-h-12 items-center gap-3 px-4 py-2 text-left transition hover:bg-slate-50 data-[active=true]:bg-slate-100 focus-visible:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                                    <x-customer.result-icon :name="$group['category']?->name ?? $service->name"
                                                            :color="$group['category']?->color"
                                                            :image-url="$group['category']?->image_url" />
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{{ $service->name }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach

                    {{-- One search (owner 2026-10-30): shop items and shops, where the shop is on in this city. --}}
                    @if ($matchedProducts->isNotEmpty())
                        <div role="group" aria-labelledby="{{ $listId }}-h-products" data-testid="search-products">
                            <p id="{{ $listId }}-h-products" class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">
                                {{ \App\Support\SiteText::get('search.products') }}
                            </p>
                            @foreach ($matchedProducts as $product)
                                @php $optId = $listId.'-opt-'.$optSeq++; @endphp
                                <a href="{{ route('customer.shop.product', [$shopCitySlug, $product->store->slug, $product->slug]) }}"
                                   role="option" id="{{ $optId }}" data-search-option aria-selected="false" tabindex="-1"
                                   class="flex min-h-12 items-center gap-3 px-4 py-2 text-left transition hover:bg-slate-50 data-[active=true]:bg-slate-100 focus-visible:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                                    <x-customer.result-icon :name="$product->name" :image-url="$product->image_urls[0] ?? null" />
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{{ $product->name }}
                                        <span class="block truncate text-xs font-normal text-slate-500">{{ $product->store->name }}</span></span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if ($matchedShops->isNotEmpty())
                        <div role="group" aria-labelledby="{{ $listId }}-h-shops" data-testid="search-shops">
                            <p id="{{ $listId }}-h-shops" class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">
                                {{ \App\Support\SiteText::get('search.shops') }}
                            </p>
                            @foreach ($matchedShops as $shop)
                                @php $optId = $listId.'-opt-'.$optSeq++; @endphp
                                <a href="{{ route('customer.shop.store', [$shopCitySlug, $shop->slug]) }}"
                                   role="option" id="{{ $optId }}" data-search-option aria-selected="false" tabindex="-1"
                                   class="flex min-h-12 items-center gap-3 px-4 py-2 text-left transition hover:bg-slate-50 data-[active=true]:bg-slate-100 focus-visible:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                                    <x-customer.result-icon :name="$shop->name" />
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{{ $shop->name }}</span>
                                    <span class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-500">{{ $shop->is_open ? \App\Support\SiteText::get('search.open_now') : \App\Support\SiteText::get('cart.closed_now') }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if ($matchedHotels->isNotEmpty())
                        <div role="group" aria-labelledby="{{ $listId }}-h-hotels" data-testid="search-hotels">
                            <p id="{{ $listId }}-h-hotels" class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">
                                {{ \App\Support\SiteText::get('search.hotels') }}
                            </p>
                            @foreach ($matchedHotels as $hotel)
                                @php $optId = $listId.'-opt-'.$optSeq++; @endphp
                                <a href="{{ route('customer.hotels.show', [$hotelCitySlug, $hotel->slug]) }}"
                                   role="option" id="{{ $optId }}" data-search-option aria-selected="false" tabindex="-1"
                                   class="flex min-h-12 items-center gap-3 px-4 py-2 text-left transition hover:bg-slate-50 data-[active=true]:bg-slate-100 focus-visible:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                                    <x-customer.result-icon :name="$hotel->name" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-slate-900">{{ $hotel->name }}</span>
                                        <span class="block truncate text-xs text-slate-500">{{ $hotel->address_line }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Owner 2026-11-16: food, happenings in the city, function halls and homes for rent too. --}}
                    @foreach ($moreGroups as $g)
                        <div role="group" aria-labelledby="{{ $listId }}-h-{{ $g['key'] }}" data-testid="search-{{ $g['key'] }}">
                            <p id="{{ $listId }}-h-{{ $g['key'] }}" class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ $g['label'] }}</p>
                            @foreach ($g['rows'] as $row)
                                @php $optId = $listId.'-opt-'.$optSeq++; @endphp
                                <a href="{{ $row['url'] }}"
                                   role="option" id="{{ $optId }}" data-search-option aria-selected="false" tabindex="-1"
                                   class="flex min-h-12 items-center gap-3 px-4 py-2 text-left transition hover:bg-slate-50 data-[active=true]:bg-slate-100 focus-visible:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                                    <x-customer.result-icon :name="$row['name']" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-slate-900">{{ $row['name'] }}</span>
                                        @if ($row['line'])<span class="block truncate text-xs text-slate-500">{{ $row['line'] }}</span>@endif
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                <a href="{{ route('customer.search', ['q' => trim($term)]) }}\"
                   class="flex min-h-12 items-center justify-center border-t border-slate-200 bg-slate-50 px-4 text-sm font-medium text-slate-700 transition hover:text-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600">
                    See all results for “{{ $term }}”
                </a>
            @endif
        </div>
    @endif
</form>
