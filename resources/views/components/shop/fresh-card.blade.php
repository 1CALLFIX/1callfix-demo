@props(['product', 'city', 'look', 'packsInCart' => [], 'currencySymbol' => '₹', 'showStore' => false])
@php
    // Fresh section (2026-12-25): the weight is picked and added right on the card. Every pack's price and button are
    // already in the page, so changing the weight needs no waiting.
    $t = fn (string $key, array $r = []) => \App\Support\SiteText::get($key, $r);
    $image = $product->image_urls[0] ?? null;
    $url = route('customer.shop.product', [$city->slug, $product->store->slug, $product->slug]);
    $packs = $product->activeVariants->each->setRelation('product', $product);
    $start = $packs->first(fn ($v) => ($packsInCart[$v->id] ?? 0) > 0) ?? $packs->first(fn ($v) => $v->stock > 0) ?? $packs->first();
    $money = fn (float $n) => $currencySymbol.(floor($n) === $n ? number_format($n) : number_format($n, 2));
@endphp
<article class="cf-card relative flex flex-col overflow-hidden" wire:key="fp-{{ $product->id }}" x-data="{ v: {{ $start->id }} }" data-testid="fresh-card">
    <a href="{{ $url }}" wire:navigate class="block aspect-[4/3]" style="background:{{ $look['soft'] }}">
        @if ($image)
            <img src="{{ $image }}" alt="{{ $product->name }}" loading="lazy" class="h-full w-full object-cover">
        @else
            <span class="flex h-full w-full items-center justify-center text-5xl" aria-hidden="true">{{ $look['icon'] }}</span>
        @endif
    </a>
    <x-customer.save-button small :item="'product:'.$product->id" :title="$product->name" :image="$image" :url="$url" class="absolute right-2 top-2 z-10" />
    <div class="flex flex-1 flex-col p-3">
        @if ($showStore)<p class="truncate text-[11px] font-medium text-slate-500">{{ $product->store->name }}</p>@endif
        <a href="{{ $url }}" wire:navigate class="line-clamp-2 font-semibold text-slate-900">{{ $product->name }}</a>
        @if ($product->description)<p class="truncate text-xs text-slate-500">{{ \Illuminate\Support\Str::limit(strip_tags($product->description), 60) }}</p>@endif
        <div class="mt-2 flex flex-wrap gap-1" role="group" aria-label="{{ $t('fresh.pick_pack', ['item' => $product->name]) }}">
            @foreach ($packs as $v)
                <button type="button" x-on:click="v = {{ $v->id }}" x-bind:aria-pressed="(v === {{ $v->id }}).toString()" wire:key="chip-{{ $v->id }}"
                        x-bind:style="v === {{ $v->id }} ? 'border-color:{{ $look['colour'] }};color:{{ $look['colour'] }};background:{{ $look['soft'] }}' : ''"
                        class="min-h-11 flex-1 whitespace-nowrap rounded-lg border-2 border-slate-200 px-0.5 text-xs font-bold text-slate-700">{{ $v->name }}</button>
            @endforeach
        </div>
        <div class="mt-auto pt-2">
            @foreach ($packs as $v)
                @php $qty = $packsInCart[$v->id] ?? 0; @endphp
                <div x-show="v === {{ $v->id }}" @if ($v->id !== $start->id) x-cloak @endif wire:key="pack-{{ $v->id }}" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <span class="text-lg font-bold text-slate-900">{{ $money($v->effectivePrice()) }}</span>
                    @if ($v->stock <= 0)
                        <span class="rounded-lg bg-slate-100 px-3 py-3 text-center text-xs font-semibold text-slate-600">{{ $t('shop.out_of_stock') }}</span>
                    @elseif (! $product->store->is_open)
                        <span class="rounded-lg bg-slate-100 px-3 py-3 text-center text-xs font-semibold text-slate-600">{{ $t('shop.card.shop_closed') }}</span>
                    @elseif ($qty > 0)
                        <span class="flex items-center justify-between rounded-xl text-white" style="background:{{ $look['colour'] }}">
                            <button type="button" wire:click="removePack({{ $v->id }})" class="min-h-11 min-w-11 text-lg font-bold" aria-label="{{ $t('shop.card.one_less', ['item' => $product->name]) }}">−</button>
                            <span class="min-w-5 text-center text-sm font-bold tabular-nums" aria-live="polite">{{ $qty }}</span>
                            <button type="button" wire:click="addPack({{ $v->id }})" class="min-h-11 min-w-11 text-lg font-bold" aria-label="{{ $t('shop.card.one_more', ['item' => $product->name]) }}">+</button>
                        </span>
                    @else
                        <button type="button" wire:click="addPack({{ $v->id }})" class="min-h-11 rounded-xl px-5 text-sm font-bold text-white" style="background:{{ $look['colour'] }}">{{ $t('shop.card.add') }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</article>
