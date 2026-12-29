<div class="space-y-5">
    <a href="{{ route('organiser.events') }}" wire:navigate class="text-sm text-slate-600 hover:text-slate-900">&larr; Your events</a>

    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-2xl font-bold tracking-tight">{{ $event ? $event->title : 'New event' }}</h1>
        @if ($event)
            <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-medium text-slate-700" data-testid="event-status">{{ $event->statusLabel() }}</span>
        @endif
    </div>

    @if ($event?->status === 'rejected' && $event->rejection_reason)
        <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-semibold">Please change this and send it again</p>
            <p class="mt-1">{{ $event->rejection_reason }}</p>
        </div>
    @elseif ($event?->status === 'in_review')
        <div role="status" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">We are checking this event. You will see the result here, usually within a day.</div>
    @elseif ($event?->status === 'approved')
        <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">Approved. Tickets go on sale when Events opens in your city. To change anything now, call us.</div>
    @endif

    @if ($sales)
        <section class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6" data-testid="event-sales">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">Sales</h2>
                @if ($event->status === 'approved')
                    <a href="{{ route('organiser.events.gate', $event->id) }}" wire:navigate class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white">Open gate scanner</a>
                @endif
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">Tickets sold</p><p class="text-xl font-bold">{{ $sales['tickets'] }}</p></div>
                <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">People in</p><p class="text-xl font-bold">{{ $sales['checked_in'] }} / {{ $sales['people'] }}</p></div>
                <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">Ticket sales</p><p class="text-xl font-bold">₹{{ number_format($sales['ticket_sales']) }}</p></div>
                <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">Your share (after commission)</p><p class="text-xl font-bold">₹{{ number_format($sales['organiser_share']) }}</p></div>
            </div>
            @foreach ($sales['types'] as $t)
                <div class="flex justify-between border-t pt-2 text-sm"><span>{{ $t['name'] }}</span><span>{{ $t['sold'] }} sold of {{ $t['of'] }}</span></div>
            @endforeach
            <p class="text-xs text-slate-500">Your share reaches your wallet after the event (Event Settings payout time), then goes out in your next payout.</p>
        </section>
    @endif

    @if ($event?->status === 'cancelled')
        <div role="status" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">Cancelled: {{ $event->cancellation_reason }}. Every buyer was refunded in full.</div>
    @endif

    @error('event') <div role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" data-testid="event-error">{{ $message }}</div> @enderror
    @if ($notice) <div role="status" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-testid="event-notice">{{ $notice }}</div> @endif

    <fieldset @disabled(! $editable) class="space-y-5">
        {{-- 2026-12-05 (owner): speak it instead of typing; the boxes below fill in. --}}
        <x-voice-fill :of="$this" title="Say the event" example="Music night on 25 December at 7 pm at Sri Krishna hall, ticket 300 rupees, 200 tickets" />
        <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
            <h2 class="font-semibold">The event</h2>
            <div>
                <label for="e-title" class="block text-sm font-medium text-slate-900">Event name</label>
                <input id="e-title" type="text" wire:model="title" placeholder="e.g. Year End Bash 2026" class="mt-1.5 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base">
                @error('title') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="e-cat" class="block text-sm font-medium text-slate-900">Kind of event</label>
                    <select id="e-cat" wire:model="category" class="mt-1.5 block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base">
                        <option value="">Choose one</option>
                        @foreach ($categories as $c) <option value="{{ $c }}">{{ $c }}</option> @endforeach
                    </select>
                    @error('category') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="e-age" class="block text-sm font-medium text-slate-900">Age limit</label>
                    <select id="e-age" wire:model="minAge" class="mt-1.5 block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base">
                        <option value="">All ages</option>
                        <option value="18">18 and above</option>
                        <option value="21">21 and above</option>
                    </select>
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="e-start" class="block text-sm font-medium text-slate-900">Starts</label>
                    <input id="e-start" type="datetime-local" wire:model="startsAt" class="mt-1.5 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base">
                    @error('startsAt') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="e-end" class="block text-sm font-medium text-slate-900">Ends</label>
                    <input id="e-end" type="datetime-local" wire:model="endsAt" class="mt-1.5 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base">
                    @error('endsAt') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label for="e-desc" class="block text-sm font-medium text-slate-900">About the event</label>
                <textarea id="e-desc" wire:model="description" rows="5" placeholder="Who is performing, what is included (food, drinks, parking), dress code..." class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base"></textarea>
                @error('description') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        </section>

        <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
            <h2 class="font-semibold">Venue</h2>
            <div>
                <label for="e-venue" class="block text-sm font-medium text-slate-900">Venue name</label>
                <input id="e-venue" type="text" wire:model="venueName" placeholder="e.g. Grand Convention Hall" class="mt-1.5 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base">
                @error('venueName') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="e-addr" class="block text-sm font-medium text-slate-900">Venue address</label>
                <input id="e-addr" type="text" wire:model="venueAddress" class="mt-1.5 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base">
                @error('venueAddress') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            {{-- Ease-of-use rule: never ask anyone to type latitude / longitude. One tap at the venue, optional. --}}
            <div x-data="{ busy: false, err: '' }">
                <p class="text-sm font-medium text-slate-900">Venue on the map <span class="font-normal text-slate-500">(optional)</span></p>
                <button type="button" x-bind:disabled="busy" class="mt-1.5 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border-2 border-amber-300 bg-amber-50 px-4 font-semibold text-amber-900 hover:border-amber-500" data-testid="event-locate"
                    x-on:click="busy = true; err = ''; navigator.geolocation ? navigator.geolocation.getCurrentPosition(
                        (p) => { $wire.set('lat', String(p.coords.latitude)); $wire.set('lng', String(p.coords.longitude)); busy = false },
                        () => { err = 'Location is off. Allow location for this app and try again.'; busy = false },
                        { enableHighAccuracy: true, timeout: 15000 }) : (err = 'This phone cannot share its location.', busy = false)">
                    📍 <span x-show="busy">Finding you…</span><span x-show="! busy">{{ $lat !== '' ? 'Location saved ✓ (tap to update)' : 'Use my current location' }}</span>
                </button>
                <p class="mt-1 text-xs text-slate-500">Stand at the venue and tap, so people get the right directions. You can skip this.</p>
                @if ($lat !== '')
                    <button type="button" wire:click="clearLocation" class="mt-1 min-h-11 text-sm font-medium text-slate-600 underline">Remove the location</button>
                @endif
                <p x-show="err" x-text="err" class="mt-1.5 text-sm text-red-700"></p>
                @error('lat') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                @error('lng') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        </section>

        <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
            <h2 class="font-semibold">Cover photo</h2>
            @if ($event?->coverUrl())
                <img src="{{ $event->coverUrl() }}" alt="Event cover" class="aspect-video w-full rounded-xl object-cover">
            @endif
            <input id="e-cover" type="file" data-crop="16:9" accept="image/jpeg,image/png,image/webp" wire:model="cover" aria-label="Cover photo" class="block w-full text-sm">
            <x-ui.image-size use="event_cover" />
            @error('cover') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
        </section>

        <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
            <div>
                <h2 class="font-semibold">Tickets</h2>
                <p class="mt-1 text-sm text-slate-600">Each kind of ticket has its own price and number. A "Couple" ticket can let 2 people in. Up to {{ $maxPerOrder }} tickets in one order.</p>
            </div>
            @error('tickets') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
            @foreach ($tickets as $i => $t)
                <div class="space-y-3 rounded-xl border border-slate-200 p-3" wire:key="ticket-{{ $i }}-{{ $t['id'] ?? 'new' }}" data-testid="ticket-row">
                    <div class="flex items-end gap-3">
                        <div class="min-w-0 flex-1">
                            <label class="block text-sm font-medium text-slate-900" for="t-name-{{ $i }}">Ticket name</label>
                            <input id="t-name-{{ $i }}" type="text" wire:model="tickets.{{ $i }}.name" placeholder="Early Bird, Regular, VIP..." class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-base">
                        </div>
                        @if (count($tickets) > 1)
                            <button type="button" wire:click="removeTicket({{ $i }})" class="min-h-11 rounded-lg px-3 text-sm text-red-700 hover:bg-red-50">Remove</button>
                        @endif
                    </div>
                    @error('tickets.'.$i.'.name') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-700" for="t-price-{{ $i }}">Price (₹)</label>
                            <input id="t-price-{{ $i }}" type="number" min="1" step="1" wire:model="tickets.{{ $i }}.price" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-base">
                            @error('tickets.'.$i.'.price') <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700" for="t-qty-{{ $i }}">How many</label>
                            <input id="t-qty-{{ $i }}" type="number" min="1" step="1" wire:model="tickets.{{ $i }}.quantity" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-base">
                            @error('tickets.'.$i.'.quantity') <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700" for="t-admits-{{ $i }}">People per ticket</label>
                            <input id="t-admits-{{ $i }}" type="number" min="1" max="10" step="1" wire:model="tickets.{{ $i }}.admits" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-base">
                            @error('tickets.'.$i.'.admits') <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700" for="t-max-{{ $i }}">Most per order</label>
                            <input id="t-max-{{ $i }}" type="number" min="1" max="{{ $maxPerOrder }}" step="1" wire:model="tickets.{{ $i }}.max_per_order" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-base">
                            @error('tickets.'.$i.'.max_per_order') <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700" for="t-desc-{{ $i }}">What it includes <span class="font-normal text-slate-500">(optional)</span></label>
                            <input id="t-desc-{{ $i }}" type="text" wire:model="tickets.{{ $i }}.description" placeholder="e.g. Entry + 1 drink" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-base">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700" for="t-end-{{ $i }}">Sales end <span class="font-normal text-slate-500">(optional, e.g. Early Bird)</span></label>
                            <input id="t-end-{{ $i }}" type="datetime-local" wire:model="tickets.{{ $i }}.sale_ends_at" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-base">
                            @error('tickets.'.$i.'.sale_ends_at') <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            @endforeach
            @if (count($tickets) < \App\Livewire\Organiser\EventEditor::MAX_TICKET_TYPES)
                <button type="button" wire:click="addTicket" class="min-h-11 rounded-lg border border-dashed border-slate-300 px-4 text-sm font-medium text-slate-700 hover:border-blue-400">+ Add another ticket type</button>
            @endif
        </section>

        <section class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
            <label for="e-terms" class="block font-semibold">Rules for ticket holders <span class="text-sm font-normal text-slate-500">(optional)</span></label>
            <textarea id="e-terms" wire:model="terms" rows="3" placeholder="e.g. Carry a photo ID. No outside food. Entry closes at 11 PM." class="block w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base"></textarea>
            @error('terms') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
        </section>
    </fieldset>

    @if (in_array($event?->status, ['in_review', 'approved'], true))
        <details class="rounded-2xl border border-red-200 bg-white p-4">
            <summary class="cursor-pointer text-sm font-semibold text-red-700">Cancel this event</summary>
            <div class="mt-3 space-y-2">
                <p class="text-sm text-slate-700">Every buyer gets all their money back and a message with your reason. This cannot be undone.</p>
                <input type="text" wire:model="cancelReason" maxlength="500" placeholder="Reason buyers will see, e.g. Venue not available" class="block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base">
                @error('cancelReason') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                <button type="button" wire:click="cancelEvent" wire:confirm="Cancel the event and refund every buyer in full?" class="min-h-11 rounded-lg bg-red-600 px-4 text-sm font-semibold text-white">Cancel event and refund everyone</button>
            </div>
        </details>
    @endif

    @if ($editable)
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button wire:click="submit" wire:loading.attr="disabled" wire:target="submit,save,cover" data-testid="send-for-review">Send for review</x-ui.button>
            <x-ui.button variant="secondary" wire:click="save" wire:loading.attr="disabled" wire:target="submit,save,cover">Save draft</x-ui.button>
            @if ($event?->status === 'draft')
                <button type="button" wire:click="deleteDraft" wire:confirm="Delete this draft?" class="ml-auto text-sm text-red-700 hover:underline">Delete draft</button>
            @endif
        </div>
    @endif
</div>
