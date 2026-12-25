@php
    $chip = 'inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border px-4 text-sm font-semibold';
    $box = 'mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base';
    $err = fn (string $f) => $errors->has($f) ? $errors->first($f) : null;
@endphp
<div class="max-w-4xl">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">🤝 Add a partner</h1>
            <p class="text-sm text-slate-600">They send their details on WhatsApp, you fill them in, they sign in later with a code on their own mobile.</p>
        </div>
        @if ($on && ! $adding && ! $editing)
            <button type="button" wire:click="startAdding" class="min-h-12 rounded-xl bg-blue-600 px-5 text-base font-bold text-white hover:bg-blue-700">+ Add a partner</button>
        @endif
    </div>

    @if ($isSuper)
        <label class="mb-4 flex min-h-11 items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 text-sm">
            <input type="checkbox" wire:click="toggleSwitch" @checked($on) class="h-5 w-5" data-testid="fill-in-switch">
            <span><strong>{{ $on ? 'On' : 'Off' }}</strong> · Your team and franchises can add partners and fill in for them</span>
        </label>
    @elseif (! $on)
        <p class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Adding partners is switched off by the head office.</p>
    @endif

    @if (session('setup-error')) <p role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ session('setup-error') }}</p> @endif
    @if ($notice !== '') <p role="status" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ $notice }}</p> @endif

    @if ($adding)
        <form wire:submit="add" class="mb-6 space-y-4" data-testid="add-partner">
            <fieldset class="rounded-2xl border border-blue-200 bg-blue-50 p-4">
                <legend class="sr-only">What do they run?</legend>
                <p class="font-bold text-slate-900">1. What do they run?</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (\App\Support\FillIn::KINDS as $key => [$word, $icon])
                        <button type="button" wire:click="$set('kind', '{{ $key }}')" aria-pressed="{{ $kind === $key ? 'true' : 'false' }}"
                                class="{{ $chip }} {{ $kind === $key ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 bg-white text-slate-700' }}">{{ $icon }} {{ $word }}</button>
                    @endforeach
                </div>
                @if ($e = $err('kind')) <p class="mt-2 text-sm text-red-700">{{ $e }}</p> @endif
                @foreach (['shopType' => ['What does the shop sell?', collect($shopTypes)->map(fn ($t) => $t['icon'].' '.$t['label'])], 'hotelType' => ['What kind of stay?', $stays->pluck('name', 'slug')]] as $field => [$ask, $choices])
                    @if (count($choices))
                        <p class="mt-4 text-sm font-bold text-slate-900">{{ $ask }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($choices as $value => $word)
                                <button type="button" wire:click="$set('{{ $field }}', '{{ $value }}')" aria-pressed="{{ $this->{$field} === (string) $value ? 'true' : 'false' }}"
                                        class="{{ $chip }} {{ $this->{$field} === (string) $value ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 bg-white text-slate-700' }}">{{ $word }}</button>
                            @endforeach
                        </div>
                        @if ($e = $err($field)) <p class="mt-2 text-sm text-red-700">{{ $e }}</p> @endif
                    @endif
                @endforeach
                @if ($services->isNotEmpty())
                    <p class="mt-4 text-sm font-bold text-slate-900">Which services?</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($services as $s)
                            <label class="{{ $chip }} border-slate-300 bg-white text-slate-700"><input type="checkbox" wire:model="skills" value="{{ $s->id }}" class="h-5 w-5"> {{ $s->name }}</label>
                        @endforeach
                    </div>
                    @if ($e = $err('skills')) <p class="mt-2 text-sm text-red-700">{{ $e }}</p> @endif
                @endif
            </fieldset>

            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
                <p class="font-bold text-slate-900">2. Who are they?</p>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    @unless (in_array($kind, ['homes', 'vehicles', 'service'], true))
                        <label class="block text-sm sm:col-span-2"><span class="font-medium">Name of the business</span><input type="text" wire:model="business" class="{{ $box }}" autocomplete="off">
                            @if ($e = $err('business')) <span class="text-sm text-red-700">{{ $e }}</span> @endif</label>
                    @endunless
                    <label class="block text-sm"><span class="font-medium">Owner’s name</span><input type="text" wire:model="owner" class="{{ $box }}" autocomplete="off">
                        @if ($e = $err('owner')) <span class="text-sm text-red-700">{{ $e }}</span> @endif</label>
                    <label class="block text-sm"><span class="font-medium">Owner’s mobile number</span><input type="tel" inputmode="numeric" wire:model="phone" class="{{ $box }}" autocomplete="off">
                        @if ($e = $err('phone')) <span class="text-sm text-red-700">{{ $e }}</span> @else <span class="text-xs text-slate-600">They sign in with this number.</span> @endif</label>
                </div>
            </div>

            <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4">
                <p class="font-bold text-slate-900">3. Where is it?</p>
                @include('livewire.partners.setup-place', ['centre' => [$near?->center_lat, $near?->center_lng]])
                @if ($zones->count() > 1)
                    <label class="mt-3 block text-sm"><span class="font-medium">Area (only when you have no map pin)</span>
                        <select wire:model="zoneId" class="{{ $box }}"><option value="">Choose…</option>@foreach ($zones as $z)<option value="{{ $z->id }}">{{ $z->name }}</option>@endforeach</select></label>
                @endif
                @if ($e = $err('zoneId')) <p class="mt-1 text-sm text-red-700">{{ $e }}</p> @endif
            </div>

            <label class="flex min-h-11 items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 text-sm"><input type="checkbox" wire:model="asked" class="h-5 w-5"> <span class="font-medium">They asked us to add them and shared these details</span></label>
            @if ($e = $err('asked')) <p class="text-sm text-red-700">{{ $e }}</p> @endif
            <div class="flex flex-wrap gap-3">
                <button type="submit" wire:loading.attr="disabled" class="min-h-12 rounded-xl bg-blue-600 px-5 text-base font-bold text-white hover:bg-blue-700">{{ $kind === 'service' ? 'Add partner' : 'Add and fill in the rest' }}</button>
                <button type="button" wire:click="cancel" class="min-h-12 rounded-xl border border-slate-300 bg-white px-5 text-base font-semibold text-slate-700">Cancel</button>
            </div>
        </form>
    @endif

    @if ($editing)
        <form wire:submit="savePlace" class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-4" data-testid="edit-place">
            <p class="font-bold text-slate-900">{{ \App\Support\FillIn::nameOf($editing) }}</p>
            @if (\App\Livewire\Partners\Setup::numberIsOpen($editing->provider?->user))
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <label class="block text-sm"><span class="font-medium">Owner’s name</span><input type="text" wire:model="owner" class="{{ $box }}">@if ($e = $err('owner')) <span class="text-sm text-red-700">{{ $e }}</span> @endif</label>
                    <label class="block text-sm"><span class="font-medium">Owner’s mobile number</span><input type="tel" inputmode="numeric" wire:model="phone" class="{{ $box }}">@if ($e = $err('phone')) <span class="text-sm text-red-700">{{ $e }}</span> @endif</label>
                </div>
            @else
                <p class="mt-1 text-sm text-slate-600">The owner has proved their mobile number, so only they can change it.</p>
            @endif
            @include('livewire.partners.setup-place', ['centre' => [$lat, $lng]])
            <div class="mt-4 flex flex-wrap gap-3">
                <button type="submit" class="min-h-12 rounded-xl bg-blue-600 px-5 text-base font-bold text-white hover:bg-blue-700">Save</button>
                <button type="button" wire:click="cancel" class="min-h-12 rounded-xl border border-slate-300 bg-white px-5 text-base font-semibold text-slate-700">Cancel</button>
            </div>
        </form>
    @endif

    @if (! $adding && ! $editing)
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="Search a name or mobile number" aria-label="Search partners" class="{{ $box }} mb-3 bg-white">
        <ul class="space-y-3" data-testid="partner-list">
            @forelse ($list as $row)
                @php $u = $row['provider']->user; @endphp
                <li class="rounded-2xl border border-slate-200 bg-white p-4" wire:key="p-{{ $row['provider']->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm text-slate-600">{{ $u?->name }} · {{ $u?->phone }}</p>
                        @if ($u && $u->phone_verified_at === null)
                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Has not signed in yet</span>
                        @endif
                    </div>
                    @foreach ($row['businesses'] as $b)
                        @php
                            $m = $b['model'];
                            $state = $m->approval_status ?? $m->status ?? 'pending';
                            $live = $state === 'approved';
                        @endphp
                        <div class="mt-2" wire:key="b-{{ $b['kind'] }}-{{ $m->id }}">
                            <p class="font-bold text-slate-900">{{ \App\Support\FillIn::KINDS[$b['kind']][1] }} {{ \App\Support\FillIn::nameOf($m) }}
                                <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-semibold {{ $live ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $live ? 'Approved' : ($state === 'rejected' ? 'Needs changes' : 'Waiting for approval') }}</span></p>
                            <p class="text-sm text-slate-500">{{ $m->address_line }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @if ($on)
                                    <button type="button" wire:click="fill_in('{{ $b['kind'] }}', {{ $m->id }})" class="min-h-11 rounded-xl bg-blue-600 px-4 text-sm font-bold text-white hover:bg-blue-700">✍️ Fill in details</button>
                                @endif
                                <button type="button" wire:click="editPlace('{{ $b['kind'] }}', {{ $m->id }})" class="min-h-11 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700">📍 Address & mobile</button>
                                @if ($u?->phone)
                                    <a target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-xl border border-emerald-200 bg-emerald-50 px-4 text-sm font-semibold text-emerald-800"
                                       href="https://wa.me/{{ ltrim(\App\Support\PhoneNumber::e164($u->phone), '+') }}?text={{ rawurlencode(\App\Support\FillIn::nameOf($m)." is being set up on 1CallFix.\nSign in with a code on this mobile number to check your details and add your documents:\n".route('provider.login')) }}">💬 Tell them on WhatsApp</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </li>
            @empty
                <li class="rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-600">No partners found in your area.</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</div>
