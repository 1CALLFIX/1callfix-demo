@php
    // Property for sale (owner 2026-12-12): one question first (owner or agent), then six numbered, coloured steps.
    use App\Models\PropertySale;
    $inp = 'mt-1.5 block min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base focus:outline focus:outline-2 focus:outline-blue-600';
    $chip = 'inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border-2 border-slate-200 bg-white px-4 text-sm font-medium text-slate-700 transition has-[:checked]:text-white';
    $step = fn ($colour) => 'grid h-9 w-9 shrink-0 place-items-center rounded-full text-base font-bold text-white '.$colour;
    $err = fn ($f) => $errors->has($f) ? '<p class="mt-1.5 text-sm font-medium text-red-700" role="alert" data-missing>'.e($errors->first($f)).'</p>' : '';
    $canFill = $editable && ! $blocked && ($sale || $zones->isNotEmpty());
    $coverUrl = $sale?->coverUrl();
    // Free posting (owner 2026-12-30): "Post it free" is the main action; papers and the check fee are for the optional badge.
    $canPostFree = $free && $canFill && ($sale === null || $sale->isEditable());
    $stepNo = $agent ? 6 : 5;
@endphp
<div class="mb-bottom-nav" x-data x-on:sale-message.window="$nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }))"
     x-on:sale-missing.window="$nextTick(() => document.querySelector('[data-missing]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }))">
<div class="mx-auto max-w-3xl space-y-5 px-4 py-8 pb-40 sm:px-6">
    <a href="{{ route('customer.property-sales') }}" wire:navigate class="inline-flex min-h-11 items-center text-sm text-slate-600 hover:text-slate-900">&larr; Your property posts</a>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">{{ $sale ? $sale->title : 'Sell your property' }}</h1>
        @if ($sale) <span @class(['rounded-full px-3 py-1 text-sm font-semibold', 'bg-emerald-100 text-emerald-800' => $sale->status === 'approved' && ! $sale->isSold(), 'bg-violet-100 text-violet-800' => $sale->isSold(), 'bg-amber-100 text-amber-800' => $sale->status === 'in_review', 'bg-red-100 text-red-700' => in_array($sale->status, ['rejected', 'refused'], true), 'bg-slate-100 text-slate-700' => $sale->status === 'draft']) data-testid="sale-status">{{ $sale->statusLabel() }}</span> @endif
    </div>

    @if ($zones->isEmpty() && ! $sale)
        <div role="status" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">Posting property is not open in your area yet. Please check again soon.</div>
    @elseif ($postedBy === '')
        <p class="text-lg font-semibold text-slate-900">Who are you?</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <button type="button" wire:click="pickRole('owner')" class="rounded-3xl border-2 border-emerald-300 bg-emerald-50 p-6 text-left transition hover:border-emerald-500" data-testid="role-owner">
                <span class="text-4xl">👤</span><span class="mt-2 block text-xl font-bold text-emerald-900">I am the owner</span><span class="mt-1 block text-sm text-emerald-900">My name is on the papers. My post gets the green Owner badge.</span>
            </button>
            <button type="button" wire:click="pickRole('agent')" class="rounded-3xl border-2 border-blue-300 bg-blue-50 p-6 text-left transition hover:border-blue-500" data-testid="role-agent">
                <span class="text-4xl">🤝</span><span class="mt-2 block text-xl font-bold text-blue-900">I am an agent</span><span class="mt-1 block text-sm text-blue-900">I sell for the owner. The owner must say yes, and buyers see an Agent badge.</span>
            </button>
        </div>
    @else
        <p @class(['inline-flex flex-wrap items-center gap-2 rounded-full px-4 py-1.5 text-sm font-semibold', 'bg-blue-100 text-blue-900' => $agent, 'bg-emerald-100 text-emerald-900' => ! $agent])>{{ $agent ? '🤝 You are posting as an agent' : '👤 You are posting as the owner' }}
            @unless ($sale) <button type="button" wire:click="changeRole" class="min-h-11 px-1 underline">Change</button> @endunless
        </p>

        @if ($blocked) <div role="alert" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" data-testid="sale-blocked">{{ $blocked }}</div> @endif
        @if ($sale?->status === 'rejected')
            <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><p class="font-semibold">Please change this and send it again, free</p><p class="mt-1">{{ $sale->rejection_reason }}</p></div>
        @elseif ($sale?->status === 'refused')
            <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><p class="font-semibold">This post is closed</p><p class="mt-1">{{ $sale->rejection_reason }}</p></div>
        @elseif ($sale?->isSold())
            <div role="status" class="rounded-2xl border border-violet-200 bg-violet-50 p-4 text-sm text-violet-900">✅ This property is sold.</div>
        @elseif ($sale?->status === 'in_review')
            <div role="status" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">⏳ {{ $sale->check_requested_at ? 'We are checking your papers. You can change the post once we reply, usually within 2 days.' : 'We are looking at your post. You can change it once we reply.' }}</div>
        @elseif ($sale?->checkExpired())
            <div role="status" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">🗓️ The papers check is over a year old. Check the details, then pay for a new check below.</div>
        @elseif ($sale?->status === 'approved')
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">✅ {{ $agent ? 'A new price goes to the owner for their OK. Words change at once.' : 'The price and words change at once.' }} Anything else is checked by us first.</div>
            @if ($sale->waitsForBadge()) <div role="status" class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">⏳ We are checking your papers for the ✓ Verified badge. Your post stays up.</div>
            @elseif (! $sale->checkValid() && $sale->rejection_reason) <div role="alert" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><p class="font-semibold">For the ✓ Verified badge, please add a clearer paper and ask again, free</p><p class="mt-1">{{ $sale->rejection_reason }}</p></div> @endif
        @endif

        @if ($confirmLink)
            @php $newPrice = $sale->ownerConfirmed(); @endphp
            <div class="rounded-2xl border-2 border-blue-300 bg-blue-50 p-4 text-blue-950" data-testid="owner-link">
                <p class="text-lg font-bold">🤝 {{ $newPrice ? 'Ask the owner to OK the new price' : 'Send this link to the owner' }}</p>
                <p class="mt-1 text-sm">{{ $sale->owner_name }} opens it, signs in with {{ $sale->owner_phone }} and taps {{ $newPrice ? 'OK. Until then buyers see the old price.' : 'Yes. Your post goes up only after that.' }}</p>
                <a href="{{ \App\Services\PropertySales\PropertySaleService::ownerWhatsApp($sale) }}" target="_blank" rel="noopener" class="mt-3 flex min-h-12 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 font-semibold text-white">💬 Send on WhatsApp</a>
                <p class="mt-2 break-all rounded-lg bg-white px-3 py-2 text-xs text-slate-700 select-all">{{ $confirmLink }}</p>
            </div>
        @endif

        @error('sale') <div role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" data-testid="sale-error">{{ $message }}</div> @enderror
        @if ($notice) <div role="status" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-testid="sale-notice">{{ $notice }}</div> @endif

        <fieldset @disabled(! $canFill) class="space-y-5">
            @if ($canFill) <x-voice-fill :of="$this" title="Say what you are selling" example="2 acres farm land, 40 lakh rupees" /> @endif

            {{-- 1. Photos --}}
            <section class="space-y-4 rounded-2xl border-2 border-fuchsia-100 bg-white p-4 sm:p-6">
                <div class="flex items-center gap-3"><span class="{{ $step('bg-fuchsia-600') }}">1</span><h2 class="text-lg font-semibold">Photos <span class="text-sm font-normal text-slate-500">(at least {{ $minPhotos }})</span></h2></div>
                <div>
                    <p class="text-sm font-medium text-slate-900">Main photo</p>
                    @if ($cover)
                        <img src="{{ $cover->temporaryUrl() }}" alt="New main photo" class="mt-2 aspect-[3/2] w-full max-w-md rounded-2xl object-cover">
                    @elseif ($coverUrl)
                        <img src="{{ $coverUrl }}" alt="Main photo" class="mt-2 aspect-[3/2] w-full max-w-md rounded-2xl object-cover">
                    @endif
                    <label class="mt-2 flex min-h-14 cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-fuchsia-300 bg-fuchsia-50 px-4 text-sm font-semibold text-fuchsia-800">
                        📷 {{ $coverUrl || $cover ? 'Change main photo' : 'Add main photo' }}
                        <input type="file" data-crop="free" accept="image/jpeg,image/png,image/webp" wire:model="cover" aria-label="Main photo" class="sr-only">
                    </label>
                    <x-ui.image-size use="item_photo" />
                    <p wire:loading wire:target="cover" class="mt-1 text-sm text-slate-500">Uploading…</p>
                    {!! $err('cover') !!}
                </div>
                <div>
                    <p class="text-sm font-medium text-slate-900">More photos <span class="font-normal text-slate-500">(the road, the front, every side)</span></p>
                    @if ($photos !== [])
                        <ul class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-5">
                            @foreach ($photos as $i => $p)
                                <li class="relative" wire:key="psphoto-{{ $i }}-{{ md5($p) }}">
                                    <img src="{{ \App\Models\RentalItem::imageUrl($p) }}" alt="Photo {{ $i + 1 }}" class="aspect-square w-full rounded-xl object-cover">
                                    <button type="button" wire:click="removePhoto({{ $i }})" class="absolute right-1 top-1 grid h-11 w-11 place-items-center rounded-full bg-white/90 text-red-700 shadow" aria-label="Remove photo {{ $i + 1 }}">&times;</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <label class="mt-2 flex min-h-14 cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-fuchsia-300 bg-fuchsia-50 px-4 text-sm font-semibold text-fuchsia-800">
                        🖼️ Add photos
                        <input type="file" data-crop="free" multiple accept="image/jpeg,image/png,image/webp" wire:model="newPhotos" aria-label="Add photos" class="sr-only">
                    </label>
                    <x-ui.image-size use="item_photo" />
                    @if ($newPhotos !== []) <p class="mt-1 text-sm text-fuchsia-800">{{ count($newPhotos) }} new photo(s) ready. They are added when you save.</p> @endif
                    <p wire:loading wire:target="newPhotos" class="mt-1 text-sm text-slate-500">Uploading…</p>
                    {!! $err('newPhotos') !!}
                    {!! $err('newPhotos.*') !!}
                </div>
            </section>

            {{-- 2. What it is --}}
            <section class="space-y-4 rounded-2xl border-2 border-blue-100 bg-white p-4 sm:p-6">
                <div class="flex items-center gap-3"><span class="{{ $step('bg-blue-600') }}">2</span><h2 class="text-lg font-semibold">What is it?</h2></div>
                <div>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Kind of property" data-testid="sale-kinds">
                        @foreach (PropertySale::KINDS as $key => $label)
                            <label class="{{ $chip }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600"><input type="radio" wire:model.live="kind" value="{{ $key }}" class="sr-only"> {{ PropertySale::KIND_ICONS[$key] }} {{ $label }}</label>
                        @endforeach
                    </div>
                    {!! $err('kind') !!}
                </div>
                @if ($building)
                    <div>
                        <p class="text-sm font-medium text-slate-900">Bedrooms</p>
                        <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Bedrooms">
                            @foreach ([1, 2, 3, 4, 5] as $n)
                                <label class="{{ $chip }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600"><input type="radio" wire:model="bedrooms" value="{{ $n }}" class="sr-only"> {{ $n }}{{ $n === 5 ? '+' : '' }} BHK</label>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="ps-size" class="block text-sm font-medium text-slate-900">Size</label>
                        <input id="ps-size" type="number" inputmode="decimal" min="0" step="any" wire:model="areaValue" class="{{ $inp }} max-w-[9rem]" data-testid="sale-size">
                    </div>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Size in">
                        @foreach (PropertySale::UNITS as $key => $label)
                            <label class="{{ $chip }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600"><input type="radio" wire:model="areaUnit" value="{{ $key }}" class="sr-only"> {{ $label }}</label>
                        @endforeach
                    </div>
                </div>
                {!! $err('areaValue') !!}
                @if ($building)
                    <div>
                        <label for="ps-built" class="block text-sm font-medium text-slate-900">Built-up size in sq ft <span class="font-normal text-slate-500">(optional)</span></label>
                        <input id="ps-built" type="number" inputmode="numeric" min="0" wire:model="builtUp" class="{{ $inp }} max-w-[9rem]">
                        {!! $err('builtUp') !!}
                    </div>
                @endif
                <div>
                    <p class="text-sm font-medium text-slate-900">Facing <span class="font-normal text-slate-500">(optional)</span></p>
                    <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Facing">
                        @foreach (PropertySale::FACINGS as $key => $label)
                            <label class="{{ $chip }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600"><input type="radio" wire:model="facing" value="{{ $key }}" class="sr-only"> {{ $label }}</label>
                        @endforeach
                        @if ($kind !== '' && ! $building)
                            <label class="{{ $chip }} has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-600"><input type="checkbox" wire:model="roadFacing" class="sr-only"> 🛣️ On the main road</label>
                        @endif
                    </div>
                </div>
                @if ($building)
                    <div>
                        <p class="text-sm font-medium text-slate-900">Furnishing <span class="font-normal text-slate-500">(optional)</span></p>
                        <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Furnishing" data-testid="sale-furnishing">
                            @foreach (PropertySale::FURNISHINGS as $key => $label)
                                <label class="{{ $chip }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600"><input type="radio" wire:model="furnishing" value="{{ $key }}" class="sr-only"> {{ $label }}</label>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if ($featureChoices !== [])
                    <div wire:key="features-{{ $building ? 'building' : 'land' }}">
                        <p class="text-sm font-medium text-slate-900">What does it have? <span class="font-normal text-slate-500">(optional, tap all)</span></p>
                        <div class="mt-2 flex flex-wrap gap-2" role="group" aria-label="What it has" data-testid="sale-features">
                            @foreach ($featureChoices as $key => $label)
                                <label class="{{ $chip }} has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-600"><input type="checkbox" wire:model="features" value="{{ $key }}" class="sr-only"> {{ $label }}</label>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if ($kind === 'plot')
                    <div>
                        <p class="text-sm font-medium text-slate-900">Layout approval</p>
                        <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Layout approval">
                            @foreach (PropertySale::LAYOUTS as $key => $label)
                                <label class="{{ $chip }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600"><input type="radio" wire:model="layout" value="{{ $key }}" class="sr-only"> {{ $label }}</label>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div>
                    <label for="ps-about" class="block text-sm font-medium text-slate-900">A few words <span class="font-normal text-slate-500">(optional: water, road, age)</span></label>
                    <textarea id="ps-about" wire:model="about" rows="3" maxlength="2000" class="{{ $inp }}"></textarea>
                    {!! $err('about') !!}
                </div>
            </section>

            {{-- 3. Price --}}
            <section class="space-y-4 rounded-2xl border-2 border-emerald-100 bg-white p-4 sm:p-6">
                <div class="flex items-center gap-3"><span class="{{ $step('bg-emerald-600') }}">3</span><h2 class="text-lg font-semibold">Price</h2></div>
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="ps-price" class="block text-sm font-medium text-slate-900">Full price (₹)</label>
                        <input id="ps-price" type="number" inputmode="numeric" min="0" wire:model.live.debounce.500ms="price" class="{{ $inp }} max-w-[12rem]" data-testid="sale-price">
                    </div>
                    <label class="{{ $chip }} has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-600"><input type="checkbox" wire:model="negotiable" class="sr-only"> 🤝 Price can be discussed</label>
                </div>
                @if ($priceWords) <p class="text-lg font-bold text-emerald-800" data-testid="sale-price-words">= {{ $priceWords }}</p> @endif
                @if ($agent) <p class="text-sm text-slate-600">The owner sees this price and must say yes to it.</p> @endif
                {!! $err('price') !!}
            </section>

            {{-- 4. Where --}}
            <section class="space-y-4 rounded-2xl border-2 border-amber-100 bg-white p-4 sm:p-6" x-data="{ busy: false, err: '' }">
                <div class="flex items-center gap-3"><span class="{{ $step('bg-amber-500') }}">4</span><h2 class="text-lg font-semibold">Where is it?</h2></div>
                <div>
                    <p class="text-sm font-medium text-slate-900">Area</p>
                    <div class="mt-2 flex flex-wrap gap-2" data-testid="sale-zones">
                        @foreach ($zones as $z)
                            <button type="button" wire:click="pickZone({{ $z->id }})" @class(['min-h-11 rounded-full border-2 px-4 text-sm font-semibold', 'border-amber-500 bg-amber-500 text-white' => $zoneId === (string) $z->id, 'border-amber-200 bg-amber-50 text-amber-900' => $zoneId !== (string) $z->id])>📍 {{ $z->name }}</button>
                        @endforeach
                    </div>
                    {!! $err('zoneId') !!}
                </div>
                <div>
                    <label for="ps-landmark" class="block text-sm font-medium text-slate-900">Landmark <span class="font-normal text-slate-500">(buyers see this, e.g. near the canal)</span></label>
                    <input id="ps-landmark" type="text" wire:model="landmark" maxlength="160" class="{{ $inp }}">
                    {!! $err('landmark') !!}
                </div>
                <div>
                    <button type="button" x-bind:disabled="busy" class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border-2 border-amber-300 bg-amber-50 px-4 font-semibold text-amber-900 hover:border-amber-500" data-testid="sale-locate"
                        x-on:click="busy = true; err = ''; navigator.geolocation ? navigator.geolocation.getCurrentPosition(
                            (p) => { $wire.set('lat', String(p.coords.latitude)); $wire.set('lng', String(p.coords.longitude)); busy = false },
                            () => { err = 'Location is off. Allow location for this app and try again.'; busy = false },
                            { enableHighAccuracy: true, timeout: 15000 }) : (err = 'This phone cannot share its location.', busy = false)">
                        📍 <span x-show="busy">Finding you…</span><span x-show="! busy">{{ $lat !== '' ? 'Location saved ✓ (tap to update)' : 'Use my current location' }}</span>
                    </button>
                    <p class="mt-1 text-xs text-slate-500">Optional. Tap while you stand at the property. Only our checking team sees the exact place.</p>
                    <p x-show="err" x-text="err" class="mt-1.5 text-sm text-red-700"></p>
                </div>
            </section>

            @if ($agent)
                {{-- 5. The owner (agent posts) --}}
                <section class="space-y-4 rounded-2xl border-2 border-sky-200 bg-white p-4 sm:p-6">
                    <div class="flex items-center gap-3"><span class="{{ $step('bg-sky-600') }}">5</span><h2 class="text-lg font-semibold">The owner</h2></div>
                    <p class="rounded-xl bg-sky-50 px-3 py-2 text-sm text-sky-900">🔒 Private. Buyers never see the owner's name or number.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="ps-owner" class="block text-sm font-medium text-slate-900">Owner's name <span class="font-normal text-slate-500">(as on the papers)</span></label>
                            <input id="ps-owner" type="text" wire:model="ownerName" maxlength="120" class="{{ $inp }}" data-testid="sale-owner-name">
                        </div>
                        <div>
                            <label for="ps-owner-phone" class="block text-sm font-medium text-slate-900">Owner's mobile number</label>
                            <input id="ps-owner-phone" type="tel" inputmode="numeric" wire:model="ownerPhone" maxlength="20" class="{{ $inp }}" data-testid="sale-owner-phone">
                        </div>
                    </div>
                </section>
            @endif

            @if ($canPostFree)
                <section class="space-y-3 rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-4 sm:p-6" data-testid="sale-free">
                    <div class="flex items-center gap-3"><span class="{{ $step('bg-emerald-600') }}">{{ $stepNo }}</span><h2 class="text-lg font-semibold">Post it, free</h2></div>
                    <p class="text-sm text-emerald-900">We take a quick look, then buyers see it and call you. No fee, no commission.</p>
                    <button type="button" wire:click="postFree" wire:loading.attr="disabled" class="min-h-14 w-full rounded-2xl bg-emerald-600 px-5 text-lg font-bold text-white hover:bg-emerald-700" data-testid="sale-post-free">Post it free ✓</button>
                </section>
            @endif

            <div class="space-y-5" x-data="{ badge: @js(! $free || $papers->isNotEmpty() || $sale?->status === 'approved') }">
            @if ($free && $open && $canFill)
                <button type="button" x-on:click="badge = ! badge" x-bind:aria-expanded="badge" class="flex min-h-14 w-full items-center gap-3 rounded-2xl border-2 border-sky-200 bg-sky-50 p-4 text-left text-sky-900" data-testid="sale-badge-open">
                    <span class="text-2xl" aria-hidden="true">🛡️</span>
                    <span><span class="block font-bold">Want the ✓ Verified badge? <span class="font-normal">(optional)</span></span><span class="block text-sm">We check your papers. Buyers trust it more, and your post shows first.</span></span>
                </button>
            @endif
            <div class="space-y-5" x-show="badge" @if ($free) x-cloak @endif>
            {{-- Papers (with free posting: only for the badge) --}}
            <section class="space-y-4 rounded-2xl border-2 border-sky-200 bg-white p-4 sm:p-6">
                <div class="flex items-center gap-3"><span class="{{ $step('bg-sky-600') }}">{{ $free ? '📄' : $stepNo }}</span><h2 class="text-lg font-semibold">Papers</h2></div>
                <p class="rounded-xl bg-sky-50 px-3 py-2 text-sm text-sky-900">🔒 Private. Only our checking team opens these. Buyers never see them.</p>
                <div>
                    <label for="ps-survey" class="block text-sm font-medium text-slate-900">{{ $building ? 'Door number' : 'Survey number' }} <span class="font-normal text-slate-500">(on your papers)</span></label>
                    <input id="ps-survey" type="text" wire:model="surveyNumber" maxlength="80" class="{{ $inp }} max-w-xs" data-testid="sale-survey">
                    {!! $err('surveyNumber') !!}
                </div>
                @if ($open)
                    <div>
                        <p class="text-sm font-medium text-slate-900">Tap the paper you have, then add its photo</p>
                        <div class="mt-2 flex flex-wrap gap-2" data-testid="sale-doc-kinds">
                            @foreach ($docKinds as $key => $label)
                                <button type="button" wire:click="pickDocKind('{{ $key }}')" aria-pressed="{{ $pickedDoc === $key ? 'true' : 'false' }}" @class(['min-h-11 rounded-full border-2 px-4 text-sm font-medium', 'border-sky-600 bg-sky-600 text-white' => $pickedDoc === $key, 'border-slate-200 bg-white text-slate-700' => $pickedDoc !== $key])>{{ $label }}</button>
                            @endforeach
                        </div>
                        <label class="mt-3 flex min-h-14 cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-sky-300 bg-sky-50 px-4 text-sm font-semibold text-sky-900">
                            📄 Add {{ PropertySale::DOC_KINDS[$pickedDoc] }}
                            <input type="file" data-crop="document" accept="image/jpeg,image/png,application/pdf" wire:model="paper" aria-label="Add a paper" class="sr-only">
                        </label>
                        <x-ui.image-size use="kyc_document" />
                        <p wire:loading wire:target="paper" class="mt-1 text-sm text-slate-500">Uploading…</p>
                        {!! $err('paper') !!}
                        {!! $err('newPapers.*') !!}
                    </div>
                @endif
                <ul class="space-y-2">
                    @foreach ($papers as $doc)
                        <li class="flex min-h-11 items-center justify-between gap-2 rounded-xl bg-emerald-50 px-3 text-sm font-medium text-emerald-900" wire:key="paper-{{ $doc->id }}">✅ {{ $doc->kindLabel() }}
                            @if ($open) <button type="button" wire:click="removePaper({{ $doc->id }})" class="min-h-11 px-2 text-red-700 underline">Remove</button> @endif
                        </li>
                    @endforeach
                    @foreach ($newPaperKinds as $i => $docKey)
                        <li class="flex min-h-11 items-center justify-between gap-2 rounded-xl bg-emerald-50 px-3 text-sm font-medium text-emerald-900" wire:key="newpaper-{{ $i }}">✅ {{ PropertySale::DOC_KINDS[$docKey] ?? 'Paper' }}
                            <button type="button" wire:click="removeNewPaper({{ $i }})" class="min-h-11 px-2 text-red-700 underline">Remove</button>
                        </li>
                    @endforeach
                </ul>
            </section>

            {{-- Pay and send --}}
            @if ($open && $canFill)
                <section class="space-y-4 rounded-2xl border-2 border-violet-200 bg-white p-4 sm:p-6" data-testid="sale-pay">
                    <div class="flex items-center gap-3"><span class="{{ $step('bg-violet-600') }}">{{ $free ? '✓' : $stepNo + 1 }}</span><h2 class="text-lg font-semibold">{{ $free ? 'Ask for the badge' : ($paid || $fee === 0 ? 'Send it' : 'Pay for the check') }}</h2></div>
                    @if ($paid || $fee === 0)
                        <p class="text-sm text-slate-700">{{ $paid ? 'Your check is already paid. Sending again is free.' : 'The papers check is free.' }}</p>
                        <button type="button" wire:click="send" wire:loading.attr="disabled" class="min-h-14 w-full rounded-2xl bg-violet-600 px-5 text-lg font-bold text-white hover:bg-violet-700" data-testid="sale-send">Send for check ✓</button>
                    @else
                        <p class="text-3xl font-extrabold text-violet-800">@if ($normalFee) <s class="mr-1 text-lg font-normal text-slate-400">₹{{ number_format($normalFee) }}</s> @endif₹{{ number_format($fee) }}</p>
                        <p class="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-950">The fee pays for checking your papers. It is not returned if the papers do not match.</p>
                        @if ($online)
                            <button type="button" wire:click="payOnline" wire:loading.attr="disabled" class="min-h-14 w-full rounded-2xl bg-violet-600 px-5 text-lg font-bold text-white hover:bg-violet-700" data-testid="sale-pay-online">Pay ₹{{ number_format($fee) }} online</button>
                        @endif
                        <button type="button" wire:click="payFromWallet" wire:loading.attr="disabled" @disabled($wallet < $fee) class="min-h-12 w-full rounded-2xl border-2 border-violet-300 bg-white px-5 font-semibold text-violet-900 disabled:opacity-50" data-testid="sale-pay-wallet">Pay from wallet (₹{{ number_format($wallet) }})</button>
                    @endif
                </section>
            @endif
            </div>
            </div>
        </fieldset>

        @if ($canFill)
            <div class="fixed inset-x-0 z-30 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur" style="bottom: calc(4rem + env(safe-area-inset-bottom, 0px));">
                <div class="mx-auto max-w-3xl">
                    <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save,cover,newPhotos,paper" class="min-h-12 w-full rounded-xl bg-blue-600 px-4 font-semibold text-white hover:bg-blue-700" data-testid="sale-save">💾 Save{{ $open ? ', finish later' : ' changes' }}</button>
                </div>
            </div>
        @endif
    @endif
</div>

@if ($online)
    @assets
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    @endassets
@endif
@script
<script>
    $wire.on('razorpay-open', (e) => {
        const o = e.order ?? e[0]?.order;
        if (!o || !window.Razorpay) return;
        new window.Razorpay({
            key: o.razorpay_key_id ?? o.key_id,
            order_id: o.razorpay_order_id,
            amount: o.amount,
            currency: o.currency,
            name: @js(\App\Models\Setting::get('branding.platform_name', '1CallFix')),
            prefill: @js(\App\Support\RazorpayPrefill::forCurrentUser()),
            description: 'Papers check for your property',
            handler: () => { window.location.href = @js(route('customer.property-sales')); },
        }).open();
    });
</script>
@endscript
</div>
