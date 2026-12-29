@php
    $box = 'mt-1 block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-base';
    $chip = 'inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full border border-slate-300 bg-white px-4 text-sm font-medium has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600 has-[:checked]:text-white';
    $url = fn (string $path) => \App\Models\Product::photoUrl($path);
@endphp
{{-- Owner 2026-12-24: one page to add photos and change anything about a product. Each part has its own colour and number. --}}
<div class="mx-auto max-w-4xl space-y-4 pb-24">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('admin.products.index') }}" wire:navigate class="text-sm font-medium text-blue-700">← All products</a>
            <h1 class="truncate text-2xl font-bold tracking-tight">{{ $product->name }}</h1>
            <p class="text-sm text-slate-600">{{ $product->store->name }}</p>
        </div>
        @if ($publicUrl)
            <a href="{{ $publicUrl }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 hover:bg-slate-50">👁 See it as a customer</a>
        @endif
    </div>

    @if ($flashMessage)
        <div role="status" class="rounded-lg bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800" data-flash>{{ $flashMessage }}</div>
    @endif
    @if ($pending)
        <div class="rounded-lg bg-amber-50 px-4 py-2.5 text-sm text-amber-900" data-testid="seller-change-waiting">The seller also asked to change: {{ mb_strtolower($pending->summary()) }}. Approving that later replaces what you save here. <a href="{{ route('admin.change-approvals.index') }}" wire:navigate class="font-semibold underline">See it</a></div>
    @endif

    {{-- 1 Photos --}}
    <section class="rounded-2xl border-2 border-blue-200 bg-white p-4 sm:p-5">
        <h2 class="text-lg font-bold text-blue-900">📷 1. Photos <span class="text-sm font-normal text-slate-500">{{ count($photos) }} of {{ $maxPhotos }} · saved as soon as you add them</span></h2>
        <div class="mt-3 flex flex-wrap gap-3">
            @foreach ($photos as $i => $path)
                <div class="w-28 sm:w-32" wire:key="photo-{{ md5($path) }}">
                    <div class="relative">
                        <img src="{{ $url($path) }}" alt="Photo {{ $i + 1 }}" class="h-28 w-28 rounded-xl border bg-white object-contain sm:h-32 sm:w-32">
                        <button type="button" wire:click="removePhoto({{ \Illuminate\Support\Js::from($path) }})" wire:confirm="Remove this photo?" class="absolute -right-2 -top-2 grid h-9 w-9 place-items-center rounded-full bg-red-600 text-lg font-bold text-white shadow" aria-label="Remove photo {{ $i + 1 }}">×</button>
                    </div>
                    @if ($i === 0)
                        <p class="mt-1 rounded-lg bg-blue-600 py-2 text-center text-xs font-bold text-white">★ Main photo</p>
                    @else
                        <button type="button" wire:click="makeMain({{ \Illuminate\Support\Js::from($path) }})" class="mt-1 w-full rounded-lg border border-slate-300 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Make main</button>
                    @endif
                </div>
            @endforeach
            @if (count($photos) < $maxPhotos)
                <label class="flex h-28 w-28 cursor-pointer sm:h-32 sm:w-32 flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-blue-300 bg-blue-50 text-blue-700 hover:border-blue-500" data-testid="add-photo">
                    <x-icon name="photo" class="h-8 w-8" />
                    <span class="text-sm font-bold">Add photos</span>
                    <input type="file" data-crop="1:1" wire:model="newUploads" multiple accept="image/jpeg,image/png,image/webp" class="sr-only">
                </label>
            @endif
        </div>
        <x-ui.image-size :use="$isRestaurant ? 'dish_photo' : 'product_photo'" class="mt-2 text-xs text-slate-500" />
        <p class="text-xs text-slate-500">Good to have: front, back label, open pack, in use.</p>
        <p wire:loading wire:target="newUploads" class="text-sm font-semibold text-blue-700">Uploading…</p>
        @error('newUploads') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
        @error('newUploads.*') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
    </section>

    <form wire:submit="save" class="space-y-4">
        {{-- 2 Name and kind --}}
        <section class="rounded-2xl border-2 border-violet-200 bg-white p-4 text-sm sm:p-5">
            <h2 class="text-lg font-bold text-violet-900">🏷️ 2. Name and kind</h2>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <label class="block sm:col-span-2"><span class="font-medium">Name</span>
                    <input type="text" wire:model="name" class="{{ $box }}">
                    @error('name') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                <label class="block"><span class="font-medium">Category</span>
                    <select wire:model="categoryId" class="{{ $box }}">
                        <option value="">No category</option>
                        @foreach (\App\Models\MarketplaceCategory::grouped($categories) as $c)<option value="{{ $c->id }}">{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
                    </select>
                    @error('categoryId') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                <label class="block"><span class="font-medium">Brand <span class="font-normal text-slate-500">(optional)</span></span>
                    <input type="text" wire:model="brand" class="{{ $box }}">
                    @error('brand') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                <div class="sm:col-span-2"><span class="font-medium">Size of one <span class="font-normal text-slate-500">(optional)</span></span>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <input type="text" inputmode="decimal" wire:model="unitValue" aria-label="Amount" placeholder="250" class="block min-h-11 w-24 rounded-lg border border-slate-300 px-3 text-base">
                        @foreach ($units as $u)<label class="{{ $chip }}"><input type="radio" wire:model="unit" value="{{ $u }}" class="sr-only"> {{ $u }}</label>@endforeach
                    </div>
                    @error('unitValue') <span class="text-red-700">{{ $message }}</span> @enderror
                    @error('unit') <span class="block text-red-700">{{ $message }}</span> @enderror</div>
                <fieldset class="sm:col-span-2"><legend class="font-medium">Veg mark {{ $isRestaurant ? '' : '(food only)' }}</legend>
                    <div class="mt-1 flex flex-wrap gap-2">
                        @unless ($isRestaurant)<label class="{{ $chip }}"><input type="radio" wire:model="foodType" value="" class="sr-only"> Not food</label>@endunless
                        @foreach ($foodTypes as $value => $label)<label class="{{ $chip }}"><input type="radio" wire:model="foodType" value="{{ $value }}" class="sr-only"> <x-food-mark :type="$value" /> {{ $label }}</label>@endforeach
                    </div>
                    @error('foodType') <span class="text-red-700">{{ $message }}</span> @enderror</fieldset>
            </div>
            @unless ($isRestaurant)
                <details class="mt-4" @if ($model || $warranty || $needsPrescription || $errors->hasAny(['model', 'warranty'])) open @endif>
                    <summary class="min-h-11 cursor-pointer py-2 font-semibold text-violet-800">Model, warranty, prescription (optional)</summary>
                    <div class="mt-2 grid gap-4 sm:grid-cols-2">
                        <label class="block"><span class="font-medium">Model</span><input type="text" wire:model="model" class="{{ $box }}">
                            @error('model') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                        <label class="block"><span class="font-medium">Warranty</span><input type="text" wire:model="warranty" placeholder="1 year" class="{{ $box }}">
                            @error('warranty') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                        <label class="flex min-h-11 items-center gap-2"><input type="checkbox" wire:model="needsPrescription" class="h-5 w-5 rounded"> Prescription needed</label>
                    </div>
                </details>
            @endunless
        </section>

        {{-- 3 Price and stock --}}
        <section class="rounded-2xl border-2 border-emerald-200 bg-white p-4 text-sm sm:p-5">
            <h2 class="text-lg font-bold text-emerald-900">💰 3. Price and stock</h2>
            <div class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-3">
                <label class="block"><span class="font-medium">Price before discount ({{ $currencySymbol }})</span>
                    <input type="text" inputmode="decimal" wire:model="price" class="{{ $box }}">
                    @error('price') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                <label class="block"><span class="font-medium">Discount %</span>
                    <input type="text" inputmode="decimal" wire:model="discountPercent" placeholder="0" class="{{ $box }}">
                    <span class="text-xs text-slate-500">Discounted items are paid online only.</span>
                    @error('discountPercent') <span class="block text-red-700">{{ $message }}</span> @enderror</label>
                @if ($product->option_names)
                    <div><span class="font-medium">In stock</span><p class="mt-3 text-slate-600">{{ $stock }} in all, set for each choice below.</p></div>
                @else
                    <label class="block"><span class="font-medium">In stock</span>
                        <input type="text" inputmode="numeric" wire:model="stock" class="{{ $box }}">
                        @error('stock') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                @endif
                <label class="block"><span class="font-medium">Limit per order</span>
                    <input type="text" inputmode="numeric" wire:model="maxCartQuantity" placeholder="No limit" class="{{ $box }}">
                    @error('maxCartQuantity') <span class="text-red-700">{{ $message }}</span> @enderror</label>
                <label class="block"><span class="font-medium">Tax (GST) %</span>
                    <input type="text" inputmode="decimal" wire:model="taxPercent" class="{{ $box }}">
                    @error('taxPercent') <span class="text-red-700">{{ $message }}</span> @enderror</label>
            </div>
        </section>

        {{-- 4 Sizes --}}
        @unless ($isRestaurant && ! $product->option_names)
        <section class="rounded-2xl border-2 border-amber-200 bg-white p-4 text-sm sm:p-5">
            <h2 class="text-lg font-bold text-amber-900">📦 4. Sizes and choices <span class="text-sm font-normal text-slate-500">(optional: 250 g, 500 g, 1 kg…)</span></h2>
            @foreach ($variants as $v)
                <div class="mt-3 rounded-xl border border-slate-200 p-3" wire:key="choice-{{ $v->id }}">
                    <div class="flex items-center justify-between gap-2"><p class="font-bold">{{ $v->name }}</p>
                        <label class="flex min-h-11 items-center gap-2"><input type="checkbox" wire:model="choices.{{ $v->id }}.active" class="h-5 w-5 rounded"> On sale</label></div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <label class="block">Price ({{ $currencySymbol }})<input type="text" inputmode="decimal" wire:model="choices.{{ $v->id }}.price" placeholder="{{ (float) $product->price }}" class="{{ $box }}">
                            @error("choices.{$v->id}.price") <span class="text-red-700">{{ $message }}</span> @enderror</label>
                        <label class="block">In stock<input type="text" inputmode="numeric" wire:model="choices.{{ $v->id }}.stock" class="{{ $box }}">
                            @error("choices.{$v->id}.stock") <span class="text-red-700">{{ $message }}</span> @enderror</label>
                        @if ($photos !== [])
                            <label class="block">Photo<select wire:model="choices.{{ $v->id }}.image" class="{{ $box }}"><option value="">Main photo</option>
                                @foreach ($photos as $i => $path)<option value="{{ $path }}">Photo {{ $i + 1 }}</option>@endforeach</select></label>
                        @endif
                    </div>
                </div>
            @endforeach
            <div class="mt-3 rounded-xl bg-amber-50 p-3" data-testid="add-choice">
                <p class="font-semibold">Add one</p>
                @unless ($product->option_names)
                    <div class="mt-2 flex flex-wrap gap-2">@foreach ($choiceNames as $n)<label class="{{ $chip }}"><input type="radio" wire:model="newChoiceType" value="{{ $n }}" class="sr-only"> {{ $n }}</label>@endforeach</div>
                @endunless
                <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($product->option_names ?: ['Size or choice'] as $i => $n)
                        <label class="block">{{ $n }}<input type="text" wire:model="newChoice.{{ $i }}" placeholder="500 g" class="{{ $box }}"></label>
                    @endforeach
                    <label class="block">Price ({{ $currencySymbol }})<input type="text" inputmode="decimal" wire:model="newChoicePrice" placeholder="Same price" class="{{ $box }}"></label>
                    <label class="block">In stock<input type="text" inputmode="numeric" wire:model="newChoiceStock" placeholder="10" class="{{ $box }}"></label>
                </div>
                @foreach (['newChoice', 'newChoiceType', 'newChoicePrice', 'newChoiceStock'] as $f) @error($f) <p class="mt-1 text-red-700">{{ $message }}</p> @enderror @endforeach
                <button type="button" wire:click="addChoice" wire:loading.attr="disabled" class="mt-3 min-h-11 rounded-lg bg-amber-500 px-5 font-bold text-slate-900">+ Add</button>
            </div>
            @if ($product->option_names)
                <button type="button" wire:click="removeChoices" wire:confirm="Sell this as one item, without choices?" class="mt-2 min-h-11 text-sm font-medium text-red-700">Remove all choices</button>
            @endif
        </section>
        @endunless

        {{-- 5 About --}}
        <section class="rounded-2xl border-2 border-pink-200 bg-white p-4 text-sm sm:p-5">
            <h2 class="text-lg font-bold text-pink-900">📝 5. About it <span class="text-sm font-normal text-slate-500">(optional, but buyers read it)</span></h2>
            <label class="mt-3 block"><span class="font-medium">Description</span>
                <textarea rows="4" wire:model="description" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-base"></textarea>
                @error('description') <span class="text-red-700">{{ $message }}</span> @enderror</label>
            @unless ($isRestaurant)<div class="mt-4">@include('livewire.products.partials.details-fields')</div>@endunless
        </section>

        {{-- 6 Show --}}
        <section class="rounded-2xl border-2 border-sky-200 bg-white p-4 text-sm sm:p-5">
            <h2 class="text-lg font-bold text-sky-900">👁 6. Show to customers</h2>
            <label class="mt-2 flex min-h-11 items-center gap-3 text-base"><input type="checkbox" wire:model="isActive" class="h-6 w-6 rounded"> On sale</label>
            <label class="flex min-h-11 items-center gap-3 text-base"><input type="checkbox" wire:model="isApproved" class="h-6 w-6 rounded"> Approved</label>
        </section>

        <div class="sticky bottom-0 z-20 -mx-4 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border">
            @if ($errors->any())<p class="mb-2 text-sm font-semibold text-red-700">Not saved yet: fix the fields marked in red.</p>@endif
            <button type="submit" wire:loading.attr="disabled" wire:target="save" class="min-h-12 w-full rounded-xl bg-blue-600 px-8 text-base font-bold text-white hover:bg-blue-700 sm:w-auto">✓ Save</button>
        </div>
    </form>

    @if ($reviews->isNotEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-4 text-sm sm:p-5">
            <h2 class="text-lg font-bold">⭐ Ratings from buyers</h2>
            @foreach ($reviews as $r)
                <div class="mt-3 flex items-start justify-between gap-3 border-t border-slate-100 pt-3" wire:key="review-{{ $r->id }}">
                    <div @class(['opacity-50' => $r->hidden_at])><p class="font-semibold">{{ $r->rating }} ★ · {{ $r->customer?->name }}</p><p>{{ $r->comment }}</p></div>
                    <button type="button" wire:click="toggleReview({{ $r->id }})" class="min-h-11 shrink-0 font-semibold text-blue-700">{{ $r->hidden_at ? 'Show' : 'Hide' }}</button>
                </div>
            @endforeach
        </section>
    @endif
    {{-- The admin panel has no app.js: the crop screen comes on its own. --}}
    @vite(['resources/css/photo-crop.css', 'resources/js/photo-shrink.js'])
</div>
