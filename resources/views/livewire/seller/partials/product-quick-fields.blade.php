{{--
    Owner 2026-12-06: each kind of shop sees only the few details it needs, numbered, first (App\Support\ShopTypes);
    the rest is under "More details (optional)". Included by livewire/seller/products.blade.php for shops (not
    restaurants, whose menu form is unchanged).
--}}
@php
    $essential = $typeInfo['fields'];
    $step = 0;
    $chip = 'inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full border border-slate-300 bg-white px-4 text-sm font-medium has-checked:border-blue-600 has-checked:bg-blue-600 has-checked:text-white';
    $num = fn ($n) => '<span class="mr-1.5 inline-grid h-6 w-6 place-items-center rounded-full bg-blue-600 text-xs font-bold text-white">'.$n.'</span>';
@endphp

{{-- Owner 2026-12-06 walk-through: a quick second tap on a chip was lost while the first was still saving. The size and
     colour chips now stay in the browser until Add (no request per tap); the stock label switches here, by CSS. --}}
<style>
    .qf-each { display: none; }
    body:has(.qf-choice:checked) .qf-one, body:has(.qf-other:not(:placeholder-shown)) .qf-one { display: none; }
    body:has(.qf-choice:checked) .qf-each, body:has(.qf-other:not(:placeholder-shown)) .qf-each { display: inline; }
</style>

<p class="text-xs text-slate-600 sm:col-span-2" data-testid="shop-type-line">
    <span class="font-semibold">{{ $typeInfo['icon'] }} {{ $typeInfo['label'] }}</span> · only what your kind of shop needs.
    <a href="{{ route('seller.shop') }}" wire:navigate class="font-medium text-blue-700 underline">Change the kind of shop</a>
</p>

@foreach ($essential as $field)
    @switch($field)
        @case('name')
            <label class="block text-sm sm:col-span-2" wire:key="f-name">
                <span class="font-medium">{!! $num(++$step) !!}{{ $shopType === 'pharmacy' ? 'Medicine or product' : 'Name' }}</span>
                <input type="text" wire:model="name" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base" placeholder="What customers search for">
                @error('name') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </label>
            @break
        @case('brand')
            <label class="block text-sm" wire:key="f-brand">
                <span class="font-medium">{!! $num(++$step) !!}Brand</span>
                <input type="text" wire:model="brand" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base" placeholder="Samsung, Philips, boAt…" data-testid="brand">
                @error('brand') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                @error('name') <span class="block text-sm text-red-700">Enter the brand and model.</span> @enderror
            </label>
            @break
        @case('model')
            <label class="block text-sm" wire:key="f-model">
                <span class="font-medium">{!! $num(++$step) !!}Model</span>
                <input type="text" wire:model="model" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base" placeholder="Galaxy A15, 32 inch LED…" data-testid="model">
                @error('model') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </label>
            @break
        @case('warranty')
            <fieldset class="block text-sm sm:col-span-2" wire:key="f-warranty">
                <legend class="font-medium">{!! $num(++$step) !!}Warranty</legend>
                <div class="mt-1 flex flex-wrap gap-2">
                    @foreach ($typeInfo['warranties'] as $w)
                        <label class="{{ $chip }}"><input type="radio" wire:model="warranty" value="{{ $w }}" class="sr-only"> {{ $w }}</label>
                    @endforeach
                </div>
                @error('warranty') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </fieldset>
            @break
        @case('size')
            @unless ($editingHasChoices)
                <div class="text-sm sm:col-span-2" wire:key="f-size">
                    <span class="font-medium">{!! $num(++$step) !!}Size of one</span> <span class="text-slate-500">(optional)</span>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <input type="text" inputmode="decimal" wire:model="unitValue" aria-label="Amount" class="block min-h-11 w-24 rounded-lg border border-slate-300 px-3 text-base" placeholder="5" data-testid="unit-value">
                        @foreach ($units as $u)
                            <label class="{{ $chip }}"><input type="radio" wire:model="unit" value="{{ $u }}" class="sr-only"> {{ $u }}</label>
                        @endforeach
                    </div>
                    @error('unitValue') <span class="block text-sm text-red-700">{{ $message }}</span> @enderror
                    @error('unit') <span class="block text-sm text-red-700">{{ $message }}</span> @enderror
                </div>
            @endunless
            @break
        @case('sizes')
            @unless ($editingId)
                <fieldset class="block text-sm sm:col-span-2" wire:key="f-sizes">
                    <legend class="font-medium">{!! $num(++$step) !!}Sizes you have <span class="font-normal text-slate-500">(tap all, or none)</span></legend>
                    <div class="mt-1 flex flex-wrap gap-2">
                        @foreach ($typeInfo['sizes'] as $s)
                            <label class="{{ $chip }}"><input type="checkbox" wire:model="sizes" value="{{ $s }}" class="qf-choice sr-only"> {{ $s }}</label>
                        @endforeach
                    </div>
                    @error('sizes') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </fieldset>
            @endunless
            @break
        @case('colours')
            @unless ($editingId)
                <fieldset class="block text-sm sm:col-span-2" wire:key="f-colours">
                    <legend class="font-medium">{!! $num(++$step) !!}Colours you have <span class="font-normal text-slate-500">(tap all, or none)</span></legend>
                    <div class="mt-1 flex flex-wrap gap-2">
                        @foreach ($typeInfo['colours'] as $c)
                            <label class="{{ $chip }}"><input type="checkbox" wire:model="colours" value="{{ $c }}" class="qf-choice sr-only"> {{ $c }}</label>
                        @endforeach
                    </div>
                    <input type="text" wire:model="otherColours" class="qf-other mt-2 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base" placeholder="Other colours, with commas: Maroon, Navy">
                    @error('colours') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </fieldset>
            @endunless
            @break
        @case('fresh_tab')
            {{-- Fresh (2026-12-25): tap what it is; decides the Fresh tab it shows in. --}}
            <fieldset class="block text-sm sm:col-span-2" wire:key="f-fresh-tab">
                <legend class="font-medium">{!! $num(++$step) !!}What is it?</legend>
                <div class="mt-1 flex flex-wrap gap-2">
                    @foreach (\App\Support\Fresh::lastLevel($categories, $shopType) as $c)
                        <label class="{{ $chip }}"><input type="radio" wire:model="categoryId" value="{{ $c->id }}" class="sr-only"> {{ \App\Support\Fresh::TABS[$c->fresh_tab]['icon'] ?? '' }} {{ $c->name }}</label>
                    @endforeach
                </div>
                @error('categoryId') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </fieldset>
            @break
        @case('packs')
            @unless ($editingId)
                <fieldset class="block text-sm sm:col-span-2" wire:key="f-packs">
                    <legend class="font-medium">{!! $num(++$step) !!}How do you sell it?</legend>
                    <div class="mt-1 flex flex-wrap gap-2">
                        <label class="{{ $chip }}"><input type="radio" wire:model.live="sellBy" value="weight" class="sr-only"> ⚖️ By weight</label>
                        <label class="{{ $chip }}"><input type="radio" wire:model.live="sellBy" value="piece" class="sr-only"> 🔢 By the piece</label>
                    </div>
                    <p class="mt-3 text-slate-600">{{ $sellBy === 'piece' ? 'Tap how many together' : 'Tap the weights you sell' }}</p>
                    <div class="mt-1 flex flex-wrap gap-2" wire:key="packs-{{ $sellBy }}">
                        @foreach (array_keys(\App\Support\Fresh::PACKS[$sellBy]['values'] ?? []) as $p)
                            <label class="{{ $chip }}" wire:key="pack-{{ $p }}"><input type="checkbox" wire:model="packs" value="{{ $p }}" class="sr-only"> {{ $p }}</label>
                        @endforeach
                    </div>
                    @error('packs') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </fieldset>
            @endunless
            @break
        @case('category')
            <label class="block text-sm" wire:key="f-category">
                <span class="font-medium">{!! $num(++$step) !!}Category</span>
                <select wire:model="categoryId" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                    <option value="">Choose…</option>
                    @foreach (\App\Models\MarketplaceCategory::grouped($categories) as $c)<option value="{{ $c->id }}">{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
                </select>
                @error('categoryId') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </label>
            @break
        @case('prescription')
            <fieldset class="block text-sm" wire:key="f-prescription">
                <legend class="font-medium">{!! $num(++$step) !!}Prescription needed?</legend>
                <div class="mt-1 flex flex-wrap gap-2">
                    <label class="{{ $chip }}"><input type="radio" wire:model="needsPrescription" value="0" class="sr-only"> No</label>
                    <label class="{{ $chip }}"><input type="radio" wire:model="needsPrescription" value="1" class="sr-only"> Yes</label>
                </div>
            </fieldset>
            @break
        @case('price')
            <label class="block text-sm" wire:key="f-price">
                <span class="font-medium">{!! $num(++$step) !!}@if (in_array('packs', $essential, true)) Price for {{ $sellBy === 'piece' ? '1 piece' : '1 kg' }} ({{ $currencySymbol }}) @else Price ({{ $currencySymbol }}) @endif</span>
                <input type="text" inputmode="decimal" wire:model="price" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                @if (in_array('packs', $essential, true))<span class="block text-xs text-slate-500">We work out the price of every pack from this.{{ $editingId ? ' Changing it changes all of them.' : '' }}</span>@endif
                @error('price') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </label>
            @break
        @case('stock')
            @if ($editingHasChoices)
                <div class="text-sm" wire:key="f-stock-choices">
                    <span class="font-medium">{!! $num(++$step) !!}In stock</span>
                    <p class="mt-1 text-slate-600">{{ $stock }} in all · set per choice on <a href="{{ route('seller.products.choices', $editingId) }}" wire:navigate class="font-medium text-blue-700">Units &amp; choices</a>.</p>
                </div>
            @else
                <label class="block text-sm" wire:key="f-stock">
                    <span class="font-medium">{!! $num(++$step) !!}<span class="qf-one">{{ in_array('packs', $essential, true) ? 'How many packs of each today' : 'In stock' }}</span><span class="qf-each">How many of each size / colour</span></span>
                    <input type="text" inputmode="numeric" wire:model="stock" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                    @error('stock') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
            @endif
            @break
    @endswitch
@endforeach

<details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm sm:col-span-2" data-testid="more-details"
         @if ($errors->hasAny(['description', 'discountPercent', 'maxCartQuantity', 'highlightsText', 'detailRows*', 'faqRows*']) || $detailRows !== [] || $faqRows !== [] || (! in_array('name', $essential, true) && $errors->has('name'))) open @endif>
    <summary class="cursor-pointer font-semibold text-slate-800">More details <span class="font-normal text-slate-500">(optional)</span></summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        @unless (in_array('name', $essential, true))
            <label class="block sm:col-span-2">
                <span class="font-medium">Name customers see</span>
                <input type="text" wire:model="name" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base" placeholder="Left empty: the brand and model">
                @error('name') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </label>
        @endunless
        <label class="block sm:col-span-2">
            <span class="font-medium">Description</span>
            <textarea rows="3" wire:model="description" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-base" placeholder="Material, what's in the box"></textarea>
            @error('description') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
        </label>
        <div class="sm:col-span-2">@include('livewire.products.partials.details-fields')</div>
        @unless (in_array('category', $essential, true) || in_array('fresh_tab', $essential, true))
            <label class="block">
                <span class="font-medium">Category</span>
                <select wire:model="categoryId" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                    <option value="">Choose…</option>
                    @foreach (\App\Models\MarketplaceCategory::grouped($categories) as $c)<option value="{{ $c->id }}">{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
                </select>
                @error('categoryId') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
            </label>
        @endunless
        <label class="block">
            <span class="font-medium">Discount %</span>
            <input type="text" inputmode="decimal" wire:model="discountPercent" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
            <span class="text-xs text-slate-500">Discounted items are paid online only.</span>
            @error('discountPercent') <span class="block text-sm text-red-700">{{ $message }}</span> @enderror
        </label>
        <label class="block">
            <span class="font-medium">Limit per order</span>
            <input type="text" inputmode="numeric" wire:model="maxCartQuantity" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
            @error('maxCartQuantity') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
        </label>
        <label class="flex items-center gap-2">
            <input type="checkbox" wire:model="isActive" class="h-5 w-5 rounded border-slate-300"> <span class="font-medium">Show to customers</span>
        </label>
    </div>
</details>
