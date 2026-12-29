<div class="space-y-4" x-data x-on:seller-scroll-top.window="$nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }))">
    {{-- 2026-11-03 (owner, live walk-through): the form and the "Saved." message are at the top of the page; a seller
         who pressed Edit or Save far down the list never saw them. The page now moves up to them. --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold tracking-tight">{{ $isRestaurant ? 'Menu' : 'Products' }}</h1>
        @unless ($creating)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('seller.products.add-many') }}" wire:navigate class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border-2 border-blue-600 px-3 text-sm font-bold text-blue-700 hover:bg-blue-50" data-testid="add-many">🎤 Add many (speak, list or photo)</a>
                <x-ui.button wire:click="startCreate">{{ $isRestaurant ? '＋ Add a dish' : '＋ Add a product' }}</x-ui.button>
            </div>
        @endunless
    </div>

    @if ($flashMessage)
        <div role="status" @class(['rounded-lg px-4 py-2.5 text-sm', 'bg-emerald-50 text-emerald-800' => $flashType === 'success', 'bg-red-50 text-red-800' => $flashType !== 'success'])>{{ $flashMessage }}</div>
    @endif

    {{-- Owner 2026-12-06 (target: 90% add products without help): asked once, after the first product. --}}
    @if ($askHelp)
        <div class="rounded-2xl border-2 border-violet-200 bg-violet-50 p-4" data-testid="help-question">
            <p class="font-semibold text-violet-950">Quick question: did anyone help you add your first product?</p>
            <p class="mt-0.5 text-sm text-violet-900">Your answer helps us make adding products easier for every shop.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" wire:click="answerHelp('self')" class="min-h-11 rounded-lg bg-violet-700 px-4 text-sm font-bold text-white">No, I did it myself</button>
                <button type="button" wire:click="answerHelp('helped')" class="min-h-11 rounded-lg border-2 border-violet-300 bg-white px-4 text-sm font-bold text-violet-800">Yes, someone helped me</button>
            </div>
        </div>
    @endif

    {{-- Fresh (owner 2026-12-25): the shop types only its prices; name, words, sub-category and weights are ready. --}}
    @if ($readyItems !== [])
        <form wire:submit="addReady" class="rounded-2xl border-2 border-lime-300 bg-lime-50 p-4" data-testid="ready-items">
            <h2 class="text-lg font-bold text-green-900">{{ $products->total() > 0 ? '＋ Add more ready items' : '🥩 Your items are ready. Just type your prices.' }}</h2>
            <p class="mt-0.5 text-sm text-lime-900">Tap what you sell. Leave an item empty if you do not sell it. We work out 250 g and 500 g for you.</p>
            {{-- One fold per kind, so a mutton-only shop is not asked about fish. The first opens by itself only while the shop is empty. --}}
            @foreach (collect($readyItems)->groupBy('group', true) as $group => $items)
                <details class="mt-3" wire:key="ready-group-{{ $group }}" wire:ignore.self @if ($loop->first && $products->total() === 0) open @endif data-testid="ready-group">
                <summary class="flex min-h-11 cursor-pointer items-center text-sm font-bold text-slate-900">{{ $group }} ({{ $items->count() }})</summary>
                <ul class="mt-1 divide-y divide-slate-100 rounded-xl border border-lime-200 bg-white px-3">
                    @foreach ($items as $key => $item)
                        <li class="flex items-center justify-between gap-3 py-2" wire:key="ready-{{ $key }}">
                            <label for="ready-{{ $key }}" class="min-w-0 text-sm"><span class="block font-semibold text-slate-900">{{ $item['name'] }}</span><span class="block text-xs text-slate-500">{{ $item['line'] }}</span></label>
                            <span class="flex shrink-0 items-center gap-2 text-sm">
                                <span class="font-semibold">{{ $currencySymbol }}</span>
                                <input id="ready-{{ $key }}" type="text" inputmode="decimal" wire:model="readyPrices.{{ $key }}" class="min-h-11 w-20 rounded-lg border border-slate-300 px-2 text-right text-base">
                                <span class="w-14 text-xs text-slate-600">{{ $item['by'] === 'piece' ? 'for 1 piece' : 'for 1 kg' }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                </details>
            @endforeach
            @error('readyPrices') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            <button type="submit" wire:loading.attr="disabled" class="mt-4 min-h-12 w-full rounded-xl bg-lime-700 px-5 text-base font-bold text-white hover:bg-lime-800 sm:w-auto">Add these items</button>
        </form>
    @endif

    @if ($creating)
        <x-ui.card>
            <h2 class="text-lg font-semibold">{{ $isRestaurant ? ($editingId ? 'Edit dish' : 'New dish') : ($editingId ? 'Edit product' : 'New product') }}</h2>
            @if ($editingPending !== '')
                <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Your new {{ mb_strtolower($editingPending) }} {{ str_contains($editingPending, ',') ? 'are' : 'is' }} waiting for approval (shown below). Customers see the old ones until then. Saving again replaces the waiting change.</p>
            @elseif ($editingId && $changesWait)
                <p class="mt-1 text-xs text-slate-500">Price, discount, stock and "show to customers" change at once. A new name, photos, description or category is checked by 1CallFix first; customers see the old ones until then.</p>
            @endif
            @if ($needsShopType && ! $editingId)
                @include('livewire.seller.partials.shop-type-picker')
            @else
            {{-- 2026-12-05 (owner): speak it instead of typing — the boxes below fill in. --}}
            <x-voice-fill :of="$this" class="mt-3" :title="$isRestaurant ? 'Say the dish' : 'Say the product'"
                          :example="$isRestaurant ? 'Chicken biryani, 180 rupees, non-veg' : $typeInfo['example']" />
            <form wire:submit="save" class="mt-4 grid gap-4 sm:grid-cols-2">
                @if ($isRestaurant)
                <label class="block text-sm sm:col-span-2">
                    <span class="font-medium">Name</span>
                    <input type="text" wire:model="name" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base" placeholder="What customers search for">
                    @error('name') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="block text-sm sm:col-span-2">
                    <span class="font-medium">Description <span class="font-normal text-slate-500">(optional)</span></span>
                    <textarea rows="3" wire:model="description" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-base" placeholder="{{ $isRestaurant ? 'Ingredients, spice level, serves how many' : 'Size, material, what'.chr(39).'s in the box' }}"></textarea>
                    @error('description') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="block text-sm">
                    <span class="font-medium">Category</span>
                    <select wire:model="categoryId" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                        <option value="">Choose…</option>
                        @foreach (\App\Models\MarketplaceCategory::grouped($categories) as $c)<option value="{{ $c->id }}">{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
                    </select>
                    @error('categoryId') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="block text-sm">
                    <span class="font-medium">Price ({{ $currencySymbol }})</span>
                    <input type="text" inputmode="decimal" wire:model="price" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                    @error('price') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="block text-sm">
                    <span class="font-medium">Discount % <span class="font-normal text-slate-500">(optional)</span></span>
                    <input type="text" inputmode="decimal" wire:model="discountPercent" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                    <span class="text-xs text-slate-500">Discounted items are paid online only.</span>
                    @error('discountPercent') <span class="block text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
                @if ($isRestaurant)
                    <fieldset class="block text-sm">
                        <legend class="font-medium">Veg or non-veg</legend>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @foreach ($foodTypes as $value => $label)
                                <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-slate-300 px-3 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50">
                                    <input type="radio" wire:model="foodType" value="{{ $value }}"> <x-food-mark :type="$value" /> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        @error('foodType') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                    </fieldset>
                    <fieldset class="block text-sm">
                        <legend class="font-medium">Add-on choices</legend>
                        @forelse ($addOnGroups as $g)
                            <label class="mt-1 flex items-center gap-2"><input type="checkbox" wire:model="groupIds" value="{{ $g->id }}" class="rounded"> {{ $g->name }} <span class="text-xs text-slate-500">({{ $g->ruleText() }})</span></label>
                        @empty
                            <p class="mt-1 text-xs text-slate-500">None yet. Make them on the <a href="{{ route('seller.add-ons') }}" wire:navigate class="underline">Add-ons</a> page (for example "Choose your base", "Extra toppings").</p>
                        @endforelse
                        @error('groupIds.*') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                    </fieldset>
                @endif
                @if ($editingHasChoices && ! $isRestaurant)
                    <div class="text-sm">
                        <span class="font-medium">In stock</span>
                        <p class="mt-1 text-slate-600">{{ $stock }} in all · set per choice on <a href="{{ route('seller.products.choices', $editingId) }}" wire:navigate class="font-medium text-blue-700">Units &amp; choices</a>.</p>
                    </div>
                @else
                <label @class(['block text-sm', 'hidden' => $isRestaurant])>
                    <span class="font-medium">In stock</span>
                    <input type="text" inputmode="numeric" wire:model="stock" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                    @error('stock') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
                @endif
                <label class="block text-sm">
                    <span class="font-medium">Limit per order <span class="font-normal text-slate-500">(optional)</span></span>
                    <input type="text" inputmode="numeric" wire:model="maxCartQuantity" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                    @error('maxCartQuantity') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="isActive" class="h-5 w-5 rounded border-slate-300"> <span class="font-medium">Show to customers</span>
                </label>
                @else
                    @include('livewire.seller.partials.product-quick-fields')
                @endif

                <div class="sm:col-span-2">
                    <p class="text-sm font-medium">Photos <span class="font-normal text-slate-500">(up to {{ $maxPhotos }})</span></p>
                    {{-- 2026-11-03 (owner): a clear "Add photo" box with a picture icon instead of the browser's "Choose Files". --}}
                    <div class="mt-2 flex flex-wrap gap-3">
                        @foreach ($photos as $i => $path)
                            <div class="relative" wire:key="photo-{{ $i }}">
                                <img src="{{ str_contains($path, '://') ? $path : \Illuminate\Support\Facades\Storage::disk('public')->url($path) }}" alt="" class="h-24 w-24 rounded-xl border object-cover">
                                @if ($i === 0)<span class="absolute bottom-1 left-1 rounded bg-slate-900/75 px-1.5 text-[10px] font-semibold text-white">Main</span>@endif
                                <button type="button" wire:click="removePhoto({{ $i }})" class="absolute -right-2 -top-2 grid h-7 w-7 place-items-center rounded-full bg-red-600 text-sm font-bold text-white shadow" aria-label="Remove photo {{ $i + 1 }}">×</button>
                            </div>
                        @endforeach
                        @foreach ($uploads as $i => $file)
                            <div class="relative" wire:key="upload-{{ $i }}">
                                @if (method_exists($file, 'isPreviewable') && $file->isPreviewable())
                                    <img src="{{ $file->temporaryUrl() }}" alt="" class="h-24 w-24 rounded-xl border object-cover">
                                @else
                                    <span class="grid h-24 w-24 place-items-center rounded-xl border bg-slate-50 text-xs text-slate-500">New photo</span>
                                @endif
                                @if (count($photos) === 0 && $i === 0)<span class="absolute bottom-1 left-1 rounded bg-slate-900/75 px-1.5 text-[10px] font-semibold text-white">Main</span>@endif
                                <button type="button" wire:click="removeUpload({{ $i }})" class="absolute -right-2 -top-2 grid h-7 w-7 place-items-center rounded-full bg-red-600 text-sm font-bold text-white shadow" aria-label="Remove new photo {{ $i + 1 }}">×</button>
                            </div>
                        @endforeach
                        @if (count($photos) + count($uploads) < $maxPhotos)
                            <label class="flex h-24 w-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-blue-300 bg-blue-50/50 text-blue-700 transition hover:border-blue-500 hover:bg-blue-50" data-testid="add-photo">
                                <x-icon name="photo" class="h-7 w-7" />
                                <span class="text-xs font-bold">Add photo</span>
                                <input type="file" data-crop="1:1" wire:model="newUploads" multiple accept="image/jpeg,image/png,image/webp" class="sr-only">
                            </label>
                        @endif
                    </div>
                    <x-ui.image-size :use="$isRestaurant ? 'dish_photo' : 'product_photo'" class="mt-1.5 text-xs text-slate-500" />
                    <p class="text-xs text-slate-500">The first photo is the main one customers see.</p>
                    <div wire:loading wire:target="newUploads" class="text-xs font-medium text-blue-700">Uploading…</div>
                    @error('newUploads.*') <span class="block text-sm text-red-700">{{ $message }}</span> @enderror
                    @error('uploads') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                    @error('uploads.*') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </div>

                {{-- The Save bar stays at the bottom of the phone (ease-of-use rule). --}}
                <div class="sticky bottom-0 z-10 -mx-4 flex flex-wrap gap-2 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur sm:col-span-2 sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0">
                    <x-ui.button type="submit" wire:loading.attr="disabled" class="min-h-12 flex-1 sm:flex-none">{{ $editingId ? 'Save changes' : ($isRestaurant ? '✓ Add dish' : '✓ Add product') }}</x-ui.button>
                    @unless ($editingId)
                        <x-ui.button type="button" variant="secondary" wire:click="saveAndNext" wire:loading.attr="disabled" class="min-h-12 flex-1 sm:flex-none" data-testid="save-and-next">✓ Save and add next</x-ui.button>
                    @endunless
                    <x-ui.button type="button" variant="secondary" wire:click="cancel" class="min-h-12">Cancel</x-ui.button>
                </div>
            </form>
            @endif
        </x-ui.card>
    @endif

    @unless ($creating)
        {{-- 2026-11-03: change many products in Excel: download, change, upload. --}}
        <details class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm" @if ($sheetErrors) open @endif>
            <summary class="cursor-pointer font-semibold text-slate-800">Change many in Excel</summary>
            <p class="mt-2 text-slate-600">Download your products, change the price, discount, stock or show (yes / no) in Excel, save as CSV and upload it here. Add a row with an empty id for a new product. In "photos" put up to 8 direct photo links separated by | (from ImgBB or postimg.cc use the "Direct link", which starts with https://i.ibb.co/ or https://i.postimg.cc/). A new name or photo is checked by 1CallFix first.</p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <x-ui.button type="button" variant="secondary" wire:click="downloadSheet">Download my products</x-ui.button>
                <label class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-lg border border-slate-300 px-3 font-medium text-slate-800 hover:bg-slate-50">
                    <span>{{ $sheet ? 'File chosen' : 'Choose the file' }}</span>
                    <input type="file" wire:model="sheet" accept=".csv,text/csv" class="sr-only">
                </label>
                @if ($sheet)<x-ui.button type="button" wire:click="uploadSheet" wire:loading.attr="disabled">Upload changes</x-ui.button>@endif
            </div>
            @error('sheet') <p class="mt-2 text-red-700">{{ $message }}</p> @enderror
            @if ($sheetErrors)
                <ul class="mt-2 list-disc space-y-0.5 pl-5 text-xs text-red-700" data-testid="sheet-errors">
                    @foreach (array_slice($sheetErrors, 0, 30) as $e)<li>{{ $e }}</li>@endforeach
                    @if (count($sheetErrors) > 30)<li>and {{ count($sheetErrors) - 30 }} more</li>@endif
                </ul>
            @endif
        </details>
    @endunless

    <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ ($isRestaurant ?? false) ? 'Search your menu' : 'Search your products' }}" class="block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">

    <div class="space-y-2">
        @forelse ($products as $p)
            <x-ui.card class="!p-3" wire:key="product-{{ $p->id }}">
                {{-- Phone: the name and price get the full row, stock and buttons sit below (2026-12-25; names were squeezed out). --}}
                <div class="flex flex-wrap items-center gap-3 sm:flex-nowrap">
                    @if ($url = ($p->image_urls[0] ?? null))
                        <img src="{{ $url }}" alt="" class="h-14 w-14 shrink-0 rounded-lg object-cover">
                    @else
                        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-400">No photo</div>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">@if ($isRestaurant && $p->food_type)<x-food-mark :type="$p->food_type" class="mr-1" />@endif{{ $p->name }}</p>
                        <p class="text-sm text-slate-600">
                            {{ $currencySymbol }}{{ number_format($p->effective_price, 2) }}
                            @if ($p->discount_percent)<span class="text-xs text-slate-400 line-through">{{ $currencySymbol }}{{ number_format((float) $p->price, 2) }}</span>@endif
                            @if ($by = \App\Support\Fresh::soldBy($p)) {{ $by === 'piece' ? 'for 1 piece' : 'for 1 kg' }}@endif
                            @if ($p->category) · {{ $p->category->name }}@endif
                            @if ($p->unitLabel()) · {{ $p->unitLabel() }}@endif
                        </p>
                        @if ($p->option_names)
                            <p class="text-xs text-slate-500">Choices: {{ implode(', ', $p->option_names) }} · {{ $p->active_variants_count }} on sale</p>
                        @endif
                        <p class="text-xs">
                            @unless ($p->is_approved)<span class="font-semibold text-amber-700">Awaiting approval</span>
                                @if ($p->wait_reason)
                                    <span class="block text-amber-800" data-testid="wait-reason-{{ $p->id }}">Why: {{ $p->wait_reason }}.@if (str_contains($p->wait_reason, 'no photo')) Add a photo (Edit) and it can show at once.@endif</span>
                                @endif
                            @endunless
                            @unless ($p->is_active)<span class="font-semibold text-slate-500">Hidden</span>@endunless
                            @if ($isRestaurant && $p->isSoldOutNow())<span class="font-semibold text-red-700">Sold out today</span>@endif
                        </p>
                        {{-- Owner rule 2026-11-03: a change to a live item waits; customers see the old details meanwhile. --}}
                        @if ($c = $latestChanges[$p->id] ?? null)
                            @if ($c->status === \App\Models\PendingChange::PENDING)
                                <p class="text-xs font-semibold text-amber-700" data-testid="change-waiting">New {{ mb_strtolower($c->summary()) }} waiting for approval · customers see the old ones</p>
                            @elseif ($c->status === \App\Models\PendingChange::REJECTED)
                                <p class="text-xs font-semibold text-red-700" data-testid="change-rejected">Change not approved: {{ $c->review_note }}</p>
                            @endif
                        @endif
                    </div>
                    <div class="flex w-full shrink-0 flex-wrap items-center justify-between gap-2 sm:w-auto sm:flex-col sm:items-end sm:gap-1">
                        @if ($isRestaurant)
                            <button type="button" wire:click="toggleSoldOut({{ $p->id }})" @class(['min-h-9 rounded-full border px-3 text-xs font-semibold',
                                'border-red-300 bg-red-50 text-red-800' => $p->isSoldOutNow(), 'border-slate-300 text-slate-700' => ! $p->isSoldOutNow()])>{{ $p->isSoldOutNow() ? 'Sold out — make available' : 'Sold out today' }}</button>
                        @elseif ($p->option_names)
                            <a href="{{ route('seller.products.choices', $p->id) }}" wire:navigate @class(['text-xs', 'text-red-700' => $p->stock <= 0, 'text-slate-500' => $p->stock > 0])>Stock {{ $p->stock }} (by choice)</a>
                        @else
                            <label class="flex items-center gap-1 text-xs text-slate-500">Stock
                                <input type="text" inputmode="numeric" value="{{ $p->stock }}" wire:change="setStock({{ $p->id }}, $event.target.value)"
                                       @class(['w-16 rounded border px-2 py-1 text-right text-sm', 'border-red-400 text-red-700' => $p->stock <= 0, 'border-slate-300' => $p->stock > 0])>
                            </label>
                        @endif
                        <div class="flex gap-3 text-xs">
                            <button type="button" wire:click="edit({{ $p->id }})" class="font-medium text-blue-700">Edit</button>
                            <button type="button" wire:click="copy({{ $p->id }})" class="font-medium text-blue-700" data-testid="copy-{{ $p->id }}">Copy</button>
                            <a href="{{ route('seller.products.choices', $p->id) }}" wire:navigate class="font-medium text-blue-700">Units &amp; choices</a>
                            <button type="button" wire:click="toggleActive({{ $p->id }})" class="font-medium text-slate-600">{{ $p->is_active ? 'Hide' : 'Show' }}</button>
                            <button type="button" wire:click="delete({{ $p->id }})" wire:confirm="Remove {{ $p->name }}?" class="font-medium text-red-700">Remove</button>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><p class="text-sm text-slate-600">{{ $search ? 'No products match.' : 'No products yet. Add your first one.' }}</p></x-ui.card>
        @endforelse
    </div>

    {{ $products->links() }}
</div>
