<div>
    {{-- Admin Inbox (owner 2026-11-30): everything that came in, newest first; Open goes to the page where you act. --}}
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold">🔔 Inbox</h1>
            <p class="text-sm text-gray-500">Every new request and alert for you, newest first. Tap <strong>Open</strong> to act on it.</p>
        </div>
        @if ($unreadTotal > 0)
            <button type="button" wire:click="markAllRead" data-testid="inbox-mark-all"
                    class="inline-flex min-h-[44px] items-center rounded-xl border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                ✓ Mark all as read ({{ $unreadTotal }})
            </button>
        @endif
    </div>

    {{-- Kind chips: tap to filter, each with its own colour and how many are new. --}}
    <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="Show">
        <button type="button" wire:click="$set('kind', '')" aria-pressed="{{ $kind === '' ? 'true' : 'false' }}"
                @class(['inline-flex min-h-[44px] items-center gap-1.5 rounded-full border px-4 text-sm font-semibold', 'bg-slate-800 text-white border-slate-800' => $kind === '', 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50' => $kind !== ''])>
            All @if ($unreadTotal > 0)<span class="rounded-full bg-red-500 px-1.5 text-xs text-white">{{ $unreadTotal }}</span>@endif
        </button>
        @foreach ($kinds as $key => [$label, $icon, $tone])
            <button type="button" wire:click="$set('kind', '{{ $key }}')" data-testid="inbox-chip-{{ $key }}" aria-pressed="{{ $kind === $key ? 'true' : 'false' }}"
                    @class(['inline-flex min-h-[44px] items-center gap-1.5 rounded-full border px-4 text-sm font-semibold', $tone, 'ring-2 ring-slate-800' => $kind === $key])>
                <span aria-hidden="true">{{ $icon }}</span> {{ $label }}
                @if (($unreadByKind[$key] ?? 0) > 0)<span class="rounded-full bg-red-500 px-1.5 text-xs text-white">{{ $unreadByKind[$key] }}</span>@endif
            </button>
        @endforeach
        <label class="ml-auto inline-flex min-h-[44px] items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" wire:model.live="unreadOnly" class="h-5 w-5 rounded"> New only
        </label>
    </div>

    @if ($items->isEmpty())
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center text-gray-500">
            <p class="text-3xl" aria-hidden="true">📭</p>
            <p class="mt-2 font-semibold text-gray-700">Nothing here{{ $kind !== '' || $unreadOnly ? ' for this filter' : ' yet' }}.</p>
            <p class="text-sm">New partner and franchise leads, call requests, documents to check, KYC requests, job applications and system alerts appear here as they arrive.</p>
        </div>
    @else
        <ul class="space-y-2">
            @foreach ($items as $item)
                @php([$label, $icon, $tone] = $kinds[$item->kind] ?? ['Update', '🔔', 'bg-gray-50 border-gray-300 text-gray-900'])
                <li wire:key="inbox-{{ $item->id }}" data-testid="inbox-item-{{ $item->id }}" data-unread="{{ $item->read_at ? '0' : '1' }}"
                    @class(['flex flex-wrap items-center gap-3 rounded-2xl border-2 p-3 sm:p-4', $tone => ! $item->read_at, 'bg-white border-gray-200 text-gray-700' => (bool) $item->read_at])>
                    <span class="text-2xl" aria-hidden="true">{{ $icon }}</span>
                    <div class="min-w-[12rem] flex-1">
                        <p class="text-xs font-semibold uppercase tracking-wide opacity-75">{{ $label }}@if ($item->city) · {{ $item->city }}@endif
                            @unless ($item->read_at)<span class="ml-1 rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold normal-case text-white">New</span>@endunless
                        </p>
                        <p @class(['text-gray-900', 'font-bold' => ! $item->read_at, 'font-medium' => (bool) $item->read_at])>{{ $item->title }}</p>
                        @if ($item->body)<p class="text-sm text-gray-600">{{ $item->body }}</p>@endif
                    </div>
                    <x-ui.datetime :at="$item->created_at" class="text-sm" />
                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="open({{ $item->id }})" data-testid="inbox-open-{{ $item->id }}"
                                class="inline-flex min-h-[44px] items-center rounded-xl bg-blue-600 px-5 font-semibold text-white hover:bg-blue-700">Open →</button>
                        @unless ($item->read_at)
                            <button type="button" wire:click="markRead({{ $item->id }})" title="Mark as read" aria-label="Mark as read"
                                    class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-gray-300 bg-white text-gray-600 hover:bg-gray-50">✓</button>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $items->links() }}</div>
    @endif
</div>
