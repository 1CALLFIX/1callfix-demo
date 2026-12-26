<div wire:poll.4s>
    <x-provider.jobs-tabs active="offers" :offers="$offers->count()" />

    <h1 class="mt-4 text-xl font-bold tracking-tight">Job offers</h1>

    @if ($notice)
        <div role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $notice }}</div>
    @endif
    @if ($error)
        <div role="alert" class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $error }}</div>
    @endif

    @if ($activeJob)
        <a href="{{ route('provider.jobs.show', $activeJob) }}" wire:navigate
           class="mt-4 block rounded-xl border border-blue-200 bg-blue-50/70 p-4 hover:bg-blue-50">
            <p class="text-sm font-semibold text-slate-900">You're on a job — {{ $activeJob->service?->name ?? 'Service' }}</p>
            <p class="text-xs text-slate-600">{{ $activeJob->code }} · {{ str_replace('_', ' ', $activeJob->status) }} · tap to open</p>
        </a>
    @endif

    <div class="mt-4 space-y-3">
        @forelse ($offers as $offer)
            @php
                $b = $offer->booking;
                // Reuses dispatch.offer_timeout_seconds ($offerWindowSeconds) —
                // the same window ServiceMatchingJob times an offer out on and
                // the same value NewJobOffered::broadcastWith() ships as
                // expires_in_seconds. Not a new timer: the server still
                // re-filters stale offers out on the next poll; this is just
                // the visible countdown until then.
                //
                // REF 1CF-SCHEDULING-DISPATCH-001 — a scheduled booking's
                // offer is OPEN (no ASAP round timeout), so notified_at is
                // often far older than $offerWindowSeconds by design. Without
                // this branch the countdown below always clamped to 0,
                // misleadingly telling the provider a still-open offer was
                // about to vanish.
                $expiresIn = $b->scheduled_at
                    ? null
                    : max(0, (int) now()->diffInSeconds($offer->notified_at->copy()->addSeconds($offerWindowSeconds), false));
            @endphp
            <x-ui.card class="!p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold">{{ $b->service?->name ?? 'Service' }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ $b->code }}
                            @if ($offer->distance_km !== null) · {{ number_format((float) $offer->distance_km, 1) }} km @endif
                            @if ($b->scheduled_at) · {{ app(\App\Services\TimezoneResolver::class)->format($b->scheduled_at, $b->franchise, 'j M, g:i A') }} @else · ASAP @endif
                        </p>
                        <p class="mt-1 text-xs text-slate-500">{{ $b->address?->label }} — area only until accepted</p>
                        <p class="mt-1 text-sm font-medium">{{ $b->service?->isFree($b->franchise_id) ? 'Free visit, nothing to collect' : '₹'.number_format((float) $b->price_quoted, 2) }}</p>
                        {{-- The tapped answers only: the written note can hold an address or a phone number, so it waits for Accept. --}}
                        <x-booking-answers :booking="$b" :note="false" class="mt-2" />
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-2">
                        {{-- providerOfferCountdown (resources/js/provider-alerts.js):
                             the same visible countdown as before, but its 1s
                             timer is cleared in destroy(). The old inline
                             x-init setInterval outlived the page and kept
                             mutating a torn-down scope ("n is not defined").
                             x-data must stay CONSTANT: the changing seconds go
                             in data-seconds. An x-data value that changes on
                             every poll makes Alpine rebuild the component
                             while x-text stays bound to the old scope, which
                             freezes the pill between renders. --}}
                        @if ($expiresIn === null)
                            <span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-800">Open until accepted</span>
                        @else
                            <span role="timer"
                                  x-data="providerOfferCountdown"
                                  data-seconds="{{ $expiresIn }}"
                                  class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-amber-800"
                                  x-text="(n > 0 ? n : 0) + 's left'">{{ $expiresIn }}s left</span>
                        @endif
                        <div class="flex gap-2">
                            <button type="button" wire:click="decline({{ $offer->booking_id }})"
                                    class="min-h-10 rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                Decline
                            </button>
                            <button type="button" wire:click="accept({{ $offer->booking_id }})" wire:loading.attr="disabled"
                                    class="min-h-10 rounded-lg bg-emerald-600 px-4 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                                Accept
                            </button>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card class="!p-6 text-center text-sm text-slate-500">
                No live offers right now. This page refreshes on its own — keep it open and in the foreground.
                <a href="{{ route('provider.history') }}" wire:navigate
                   class="mx-auto mt-4 flex min-h-11 w-fit items-center rounded-xl bg-blue-50 px-4 font-semibold text-blue-700 hover:bg-blue-100">
                    See your past jobs →
                </a>
            </x-ui.card>
        @endforelse
    </div>
</div>
