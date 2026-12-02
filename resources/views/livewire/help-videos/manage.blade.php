<div class="space-y-6" data-testid="help-videos-admin">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold">How-to videos</h1>
            <p class="text-sm text-gray-500">Paste a YouTube link: the video stays on YouTube, so the app stays light. Customers see them on the
                <a href="{{ route('customer.videos') }}" target="_blank" class="text-blue-600 underline">How-to videos page</a>; partners and riders also in their app (More → How-to videos, and "Watch how" on Go live).
                Upload the video to the 1CallFix YouTube channel first (Unlisted is fine).</p>
        </div>
    </div>

    <div class="flex flex-wrap gap-2" role="tablist">
        @foreach (\App\Support\HelpVideos::AUDIENCES as $a)
            <button type="button" role="tab" wire:click="$set('audience', '{{ $a }}')" aria-selected="{{ $audience === $a ? 'true' : 'false' }}" data-testid="admin-videos-tab-{{ $a }}"
                    @class(['min-h-10 rounded-full border px-4 text-sm font-medium', 'border-indigo-600 bg-indigo-600 text-white' => $audience === $a, 'border-gray-300 bg-white text-gray-700' => $audience !== $a])>
                {{ ['customer' => '🛒 Customers', 'partner' => '🏪 Partners', 'rider' => '🛵 Riders'][$a] }} ({{ (int) ($counts[$a] ?? 0) }})
            </button>
        @endforeach
    </div>

    @if ($notice) <div role="status" class="rounded bg-green-50 px-3 py-2 text-sm text-green-800">{{ $notice }}</div> @endif

    <x-ui.card>
        <form wire:submit="save" class="space-y-4" data-testid="help-video-form">
            <h2 class="font-semibold">{{ $editingId ? 'Change video' : 'Add a video' }}</h2>
            <div>
                <p class="mb-1 text-sm font-medium text-gray-700">1. Topic</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($topics as $key => $label)
                        <button type="button" wire:click="$set('topic', '{{ $key }}')" aria-pressed="{{ $topic === $key ? 'true' : 'false' }}"
                                @class(['min-h-10 rounded-full border px-3 text-sm', 'border-blue-600 bg-blue-600 text-white' => $topic === $key, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $topic !== $key])>{{ $label }}</button>
                    @endforeach
                </div>
                @error('topic') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="hv-link" class="mb-1 block text-sm font-medium text-gray-700">2. YouTube link</label>
                    <input id="hv-link" type="url" wire:model.live.debounce.400ms="link" placeholder="https://youtu.be/..." class="w-full rounded border px-3 py-2 text-sm">
                    @error('link') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    @if ($this->previewId)
                        <img src="https://i.ytimg.com/vi/{{ $this->previewId }}/mqdefault.jpg" alt="Video picture" class="mt-2 w-48 rounded border" data-testid="help-video-preview">
                    @endif
                </div>
                <div>
                    <label for="hv-title" class="mb-1 block text-sm font-medium text-gray-700">3. Title people see</label>
                    <input id="hv-title" type="text" wire:model="title" maxlength="150" placeholder="e.g. How to book an AC service" class="w-full rounded border px-3 py-2 text-sm">
                    @error('title') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    <p class="mb-1 mt-3 text-sm font-medium text-gray-700">4. Language spoken</p>
                    <div class="flex gap-2">
                        @foreach (\App\Support\HelpVideos::LANGUAGES as $code => $name)
                            <button type="button" wire:click="$set('language', '{{ $code }}')" aria-pressed="{{ $language === $code ? 'true' : 'false' }}"
                                    @class(['min-h-10 rounded-full border px-4 text-sm', 'border-blue-600 bg-blue-600 text-white' => $language === $code, 'border-gray-300 bg-white text-gray-700' => $language !== $code])>{{ $name }}</button>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="flex gap-2">
                <x-ui.button type="submit">{{ $editingId ? 'Save' : 'Add video' }}</x-ui.button>
                @if ($editingId)<x-ui.button type="button" variant="ghost" wire:click="cancel">Cancel</x-ui.button>@endif
            </div>
        </form>
    </x-ui.card>

    @forelse ($videos as $topicKey => $list)
        <x-ui.card>
            <h2 class="mb-3 font-semibold">▶ {{ $topics[$topicKey] ?? $topicKey }}</h2>
            <ul class="divide-y divide-gray-100">
                @foreach ($list as $v)
                    <li class="flex flex-wrap items-center gap-3 py-3" wire:key="hv-{{ $v->id }}" data-testid="help-video-row">
                        <a href="{{ $v->watchUrl() }}" target="_blank" rel="noopener" class="shrink-0"><img src="{{ $v->thumbnailUrl() }}" alt="" loading="lazy" class="h-14 w-24 rounded object-cover"></a>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium">{{ $v->title }}</p>
                            <p class="text-xs text-gray-500">{{ \App\Support\HelpVideos::LANGUAGES[$v->language] ?? $v->language }} · {{ $v->is_active ? 'On' : 'Off' }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1">
                            <x-ui.button variant="ghost" wire:click="move({{ $v->id }}, -1)" aria-label="Move up">↑</x-ui.button>
                            <x-ui.button variant="ghost" wire:click="move({{ $v->id }}, 1)" aria-label="Move down">↓</x-ui.button>
                            <x-ui.button variant="ghost" wire:click="toggle({{ $v->id }})">{{ $v->is_active ? 'Switch off' : 'Switch on' }}</x-ui.button>
                            <x-ui.button variant="ghost" wire:click="edit({{ $v->id }})">Edit</x-ui.button>
                            <x-ui.button variant="ghost" wire:click="delete({{ $v->id }})" wire:confirm="Remove “{{ $v->title }}” from the app? It stays on YouTube.">Delete</x-ui.button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @empty
        <p class="text-sm text-gray-500">No videos for {{ ['customer' => 'customers', 'partner' => 'partners', 'rider' => 'riders'][$audience] }} yet.</p>
    @endforelse
</div>
