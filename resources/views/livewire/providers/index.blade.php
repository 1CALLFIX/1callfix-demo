<div>
    <div class="flex items-center justify-between mb-4">
        @unless ($embedded)<h1 class="text-2xl font-bold">Providers</h1>@else<span></span>@endunless
        <div class="flex gap-2 text-sm">
            <x-ui.button variant="secondary" size="sm" wire:click="exportProvidersCsv" title="Export the current filtered view as CSV">Export CSV</x-ui.button>
            <x-ui.button variant="secondary" size="sm" wire:click="toggleProvidersPrereg">
                {{ $showProvidersPrereg ? 'Cancel' : 'Bulk Pre-Register' }}
            </x-ui.button>
        </div>
    </div>

    @error('permission') <div class="bg-red-50 text-red-700 rounded p-3 mb-4 text-sm">{{ $message }}</div> @enderror

    @if ($showProvidersPrereg)
        <x-prereg-panel label="Providers"
            file-model="providersPreregFile"
            validate-method="validateProvidersPrereg"
            commit-method="commitProvidersPrereg"
            cancel-method="toggleProvidersPrereg"
            template-method="downloadPreregTemplate"
            warning="Creates PENDING account shells only — kyc_status starts at the platform's normal 'pending' state, exactly like any other new provider. Each one still needs to submit and pass real KYC review before they're eligible for dispatch. Columns: name, phone, franchise_id (required), zone_id (optional)."
            :row-errors="$providersPreregErrors"
            :rows="$providersPreregRows"
            :message="$providersPreregMessage"
            :run="$providersPreregRun" />
    @endif

    <x-ui.archive-bars :bars="$archiveBars" />

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <x-ui.filter-tabs :tabs="$statusTabs" :active="$statusFilter" model="statusFilter" :counts="$counts" :alerts="['review' => $counts['overdue'] ?? 0]" />

        <div class="flex flex-wrap items-center gap-3">
            <label class="flex items-center gap-1.5 text-sm text-gray-600 whitespace-nowrap">
                <input type="checkbox" wire:model.live="onlineOnly" class="rounded border-gray-300">
                Online now
            </label>
            <input type="text" wire:model.live.debounce.400ms="search" placeholder="Search by name or phone…"
                   class="border rounded px-3 py-2 text-sm w-64">
        </div>
    </div>

    @include('livewire.partners.partials.filters', ['typeLabel' => 'All businesses'])

    @if (in_array($statusFilter, ['pending', 'review'], true) && $providers->total() > 0)
        {{-- Admin Polish + AI session, Part 1 item 3 — makes the queue
             framing explicit rather than implicit in the sort order alone. --}}
        <p class="text-xs text-gray-500 mb-3">
            <x-icon name="clock" class="w-3.5 h-3.5 inline" />
            Oldest applications first — {{ $providers->total() }} waiting for review.
        </p>
    @endif

    <x-ui.table>
        <x-slot:footer>{{ $providers->links() }}</x-slot:footer>

        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <x-ui.sno-th />
                <th class="px-4 py-2">Name</th>
                <th class="px-4 py-2">Phone</th>
                <th class="px-4 py-2">City / zone</th>
                <th class="px-4 py-2">Type</th>
                <th class="px-4 py-2">Status</th>
                <th class="px-4 py-2">Documents</th>
                <th class="px-4 py-2">{{ in_array($statusFilter, ['pending', 'review'], true) ? 'Waiting' : 'Applied' }}</th>
                <th class="px-4 py-2">Online</th>
                <th class="px-4 py-2"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($providers as $provider)
                @php $overdue = $statusFilter === 'review' && \App\Support\PartnerReview::level(\App\Support\PartnerReview::hours($provider->waiting_since)) === 'red'; @endphp
                <tr @class(['border-t', 'border-l-4 border-l-red-600 bg-red-50 hover:bg-red-100' => $overdue, 'hover:bg-gray-50' => ! $overdue])>
                    <x-ui.sno :rows="$providers" :loop="$loop" />
                    <td class="px-4 py-2"><a href="{{ route('admin.providers.show', $provider->id) }}" class="inline-flex min-h-11 items-center font-medium text-blue-600 hover:underline">{{ $provider->user->name ?? '—' }}</a></td>
                    <td class="px-4 py-2">{{ $provider->user->phone ?? '—' }}</td>
                    <td class="px-4 py-2">{{ $provider->franchise?->city?->name ?? '—' }}<span class="block text-xs text-gray-500">{{ $provider->zone->name ?? '' }}</span></td>
                    <td class="px-4 py-2">{{ ucfirst($provider->provider_type) }}</td>
                    <td class="px-4 py-2"><x-ui.status-badge type="provider_kyc" :status="$provider->kyc_status" /></td>
                    <td class="px-4 py-2">{{ $provider->documents->count() }} uploaded</td>
                    <td class="px-4 py-2 text-gray-500">@include('livewire.partners.partials.waiting', ['row' => $provider])</td>
                    <td class="px-4 py-2"><x-ui.presence :user="$provider->user" :on-duty="(bool) $provider->is_online" :location-at="$provider->location_updated_at" :reachable="$provider->is_online && \App\Services\Providers\JobReach::reachable($provider)" /></td>
                    <td class="px-4 py-2">
                        <x-ui.row-actions :id="$provider->id" :archived="$provider->trashed()" :can-manage="$canManage" :can-force="$canForce"
                                          :view-href="route('admin.providers.show', $provider->id)" view-label="Review"
                                          :edit-href="route('admin.providers.show', $provider->id)" />
                    </td>
                </tr>
            @empty
                <tr><td colspan="10">
                    <x-ui.empty-state icon="check-circle" :title="in_array($statusFilter, ['pending', 'review'], true) ? 'Queue is clear' : 'No providers match these filters'" :description="in_array($statusFilter, ['pending', 'review'], true) ? 'No pending applications need review right now.' : null" />
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</div>
