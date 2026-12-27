@php
    $chip = 'inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border-2 border-slate-200 bg-white px-4 text-sm font-medium text-slate-700 transition has-[:checked]:text-white';
    $tabs = ['home' => '🏠 Home services', 'all' => '🧰 All service partners', 'none' => '❓ No service yet'];
@endphp
<div class="max-w-4xl">
    <div class="mb-4">
        <h1 class="text-2xl font-bold">🔧 Change services</h1>
        <p class="text-sm text-slate-600">Tap the work each partner does, then Save. They get job offers only for the services that are ticked.</p>
    </div>

    <div class="mb-3 flex flex-wrap gap-2">
        @foreach ($tabs as $key => $word)
            <button type="button" wire:click="showOnly('{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}"
                    class="inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold {{ $show === $key ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 bg-white text-slate-700' }}">{{ $word }}</button>
        @endforeach
    </div>
    <label class="mb-4 block">
        <span class="sr-only">Search by name or mobile</span>
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="Search by name or mobile"
               class="block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
    </label>

    <div class="space-y-4">
        @forelse ($partners as $partner)
            <form wire:key="partner-{{ $partner->id }}" wire:submit="save({{ $partner->id }})" class="rounded-2xl border border-slate-200 bg-white p-4" data-testid="partner-services">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <a href="{{ route('admin.providers.show', $partner->id) }}" class="text-base font-bold text-slate-900 hover:underline">{{ $partner->user->name ?? 'Partner' }}</a>
                        <p class="text-sm text-slate-600">{{ collect([$partner->user->phone ?? null, $partner->franchise?->city?->name, $partner->zone?->name])->filter()->implode(' · ') }}</p>
                    </div>
                    <x-ui.status-badge type="provider_kyc" :status="$partner->kyc_status" />
                </div>

                @if ($home->isNotEmpty())
                    <p class="mt-3 text-sm font-bold text-slate-900">🏠 Home services</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($home as $c)
                            <label wire:key="p{{ $partner->id }}-c{{ $c->id }}" class="{{ $chip }} has-[:checked]:border-blue-600 has-[:checked]:bg-blue-600"><input type="checkbox" wire:model="picked.{{ $partner->id }}" value="{{ $c->id }}" class="h-5 w-5"> {{ $c->name }}</label>
                        @endforeach
                    </div>
                @endif
                @if ($other->isNotEmpty())
                    <details class="mt-3" @if ($home->isEmpty() || $show !== 'home') open @endif>
                        <summary class="min-h-11 cursor-pointer py-2 text-sm font-bold text-slate-900">🧰 Other services</summary>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @foreach ($other as $c)
                                <label wire:key="p{{ $partner->id }}-c{{ $c->id }}" class="{{ $chip }} has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-600"><input type="checkbox" wire:model="picked.{{ $partner->id }}" value="{{ $c->id }}" class="h-5 w-5"> {{ $c->name }}</label>
                            @endforeach
                        </div>
                    </details>
                @endif

                @error('picked.'.$partner->id) <p role="alert" class="mt-3 text-sm text-red-700">{{ $message }}</p> @enderror
                <div class="mt-4 flex items-center gap-3">
                    <button type="submit" wire:loading.attr="disabled" class="min-h-11 rounded-xl bg-blue-600 px-5 text-sm font-bold text-white hover:bg-blue-700">Save</button>
                    @if ($savedId === $partner->id) <span role="status" class="text-sm font-semibold text-emerald-700">✅ Saved</span> @endif
                </div>
            </form>
        @empty
            <p class="rounded-2xl border border-slate-200 bg-white p-6 text-center text-sm text-slate-600">No partners here.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $partners->links() }}</div>
</div>
