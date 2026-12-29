<div>
    @if (session('message'))
        <div class="mb-4 bg-green-50 text-green-700 text-sm px-4 py-2 rounded" data-flash>{{ session('message') }}
            @if ($newStore) <x-shop.owner-documents-links :store="$newStore" :can-see-providers="$canSeeProviders" class="mt-2" /> @endif
        </div>
    @endif
    @if (session('error'))
        <div class="mb-4 bg-red-50 text-red-700 text-sm px-4 py-2 rounded">{{ session('error') }}
            @if ($docsStore) <x-shop.owner-documents-links :store="$docsStore" :can-see-providers="$canSeeProviders" class="mt-2" /> @endif
        </div>
    @endif
    <x-partner.approved-whatsapp :subject="$approvedStore" banner />
    @if ($pendingApprovals > 0)
        <button type="button" wire:click="$set('approvalFilter', 'pending')" class="mb-4 block w-full rounded border border-amber-300 bg-amber-50 px-4 py-2 text-left text-sm text-amber-900">
            {{ $pendingApprovals }} {{ $pendingApprovals === 1 ? 'shop' : 'shops' }} waiting for approval — show them
        </button>
    @endif

    {{-- Phones only: approve on the field without scrolling the wide table sideways (owner 2026-12-29). --}}
    @if ($waitingShops->isNotEmpty())
        <div class="mb-6 space-y-3 md:hidden" data-testid="waiting-shops">
            @foreach ($waitingShops as $w)
                <div wire:key="waiting-{{ $w->id }}" class="rounded-xl border-2 border-amber-300 bg-white p-4">
                    <div class="flex items-start justify-between gap-2">
                        <p class="min-w-0 text-base font-semibold">🏪 {{ $w->name }}</p>
                        <x-ui.badge color="amber">Waiting</x-ui.badge>
                    </div>
                    <p class="mt-1 text-sm text-gray-600">{{ \App\Support\Modules::label($w->module) }} · {{ $w->provider?->user?->name }}</p>
                    <p class="text-sm text-gray-600">Documents: {{ ucfirst($w->provider?->kyc_status ?? 'pending') }}</p>
                    <x-shop.owner-documents-links :store="$w" :can-see-providers="$canSeeProviders" class="mt-2" />
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <button type="button" wire:click="approveStore({{ $w->id }})" wire:loading.attr="disabled" class="min-h-11 rounded-lg bg-emerald-600 px-3 text-sm font-semibold text-white">Approve</button>
                        <button type="button" wire:click="startRejectStore({{ $w->id }})" class="min-h-11 rounded-lg border-2 border-red-300 bg-white px-3 text-sm font-semibold text-red-700">Not approve</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <x-ui.card class="mb-6">
        <h2 class="text-lg font-bold mb-3">New Store</h2>

        <div class="grid gap-4 mb-3 sm:grid-cols-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Owner (Provider)</label>
                <select wire:model="providerId" class="border rounded px-3 py-2 text-sm w-full">
                    <option value="">Select owner...</option>
                    @foreach ($providers as $p)
                        <option value="{{ $p->id }}">{{ $p->user?->name }}</option>
                    @endforeach
                </select>
                @error('providerId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Zone</label>
                <select wire:model="zoneId" class="border rounded px-3 py-2 text-sm w-full">
                    <option value="">Select zone...</option>
                    @foreach ($zones as $z)
                        <option value="{{ $z->id }}">{{ $z->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Module</label>
                <select wire:model="module" class="border rounded px-3 py-2 text-sm w-full">
                    @foreach ($modules as $slug => $label)
                        <option value="{{ $slug }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid gap-4 mb-3 sm:grid-cols-2">
            <input type="text" wire:model="name" placeholder="Store name" class="border rounded px-3 py-2 text-sm">
            <input type="text" wire:model="addressLine" placeholder="Address" class="border rounded px-3 py-2 text-sm">
        </div>

        <div class="grid gap-4 mb-3 sm:grid-cols-3">
            <input type="number" step="any" wire:model="lat" placeholder="Lat" class="border rounded px-3 py-2 text-sm">
            <input type="number" step="any" wire:model="lng" placeholder="Lng" class="border rounded px-3 py-2 text-sm">
            <input type="text" wire:model="phone" placeholder="Phone" class="border rounded px-3 py-2 text-sm">
        </div>

        <x-ui.button wire:click="createStore">Create Store</x-ui.button>
    </x-ui.card>

    <h1 class="text-2xl font-bold mb-4">Stores</h1>

    <div class="mb-4 flex flex-wrap gap-3">
        <input type="text" wire:model.live.debounce.400ms="search" placeholder="Search by name..." class="border rounded px-3 py-2 text-sm w-96 max-w-full">
        <select wire:model.live="moduleFilter" class="border rounded px-3 py-2 text-sm">
            <option value="">All modules</option>
            @foreach ($modules as $slug => $label)
                <option value="{{ $slug }}">{{ $label }}</option>
            @endforeach
        </select>
        <select wire:model.live="approvalFilter" class="border rounded px-3 py-2 text-sm">
            <option value="">Any approval</option>
            <option value="pending">Waiting for approval</option>
            <option value="approved">Approved</option>
            <option value="rejected">Not approved</option>
        </select>
    </div>

    <x-ui.archive-bars :bars="$archiveBars" />

    <x-ui.filter-tabs class="mb-3" :tabs="['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive', 'archived' => 'Archived']"
                      :active="$activeFilter" model="activeFilter" />

    <x-ui.table>
        <x-slot:footer>{{ $stores->links() }}</x-slot:footer>

        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <x-ui.sno-th />
                <th class="px-4 py-2">Name</th>
                <th class="px-4 py-2">Module</th>
                <th class="px-4 py-2">Owner</th>
                <th class="px-4 py-2">Open</th>
                <th class="px-4 py-2">Status</th>
                <th class="px-4 py-2">Approval</th>
                <th class="px-4 py-2"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($stores as $s)
                <tr class="border-t">
                    <x-ui.sno :rows="$stores" :loop="$loop" />
                    <td class="px-4 py-2">{{ $s->name }}</td>
                    <td class="px-4 py-2">{{ \App\Support\Modules::label($s->module) }}</td>
                    <td class="px-4 py-2">{{ $s->provider?->user?->name }}</td>
                    <td class="px-4 py-2">
                        @if ($s->is_open) <x-ui.badge color="green">Open</x-ui.badge> @else <x-ui.badge color="gray">Closed</x-ui.badge> @endif
                    </td>
                    <td class="px-4 py-2">
                        @if ($s->is_active) <x-ui.badge color="green">Active</x-ui.badge> @else <x-ui.badge color="gray">Inactive</x-ui.badge> @endif
                    </td>
                    <td class="px-4 py-2">
                        @if ($s->approval_status === 'pending')
                            <x-ui.badge color="amber">Waiting</x-ui.badge>
                            <span class="block text-xs text-gray-500">Documents: {{ ucfirst($s->provider?->kyc_status ?? 'pending') }}</span>
                            @unless ($s->trashed())<x-shop.owner-documents-links :store="$s" :can-see-providers="$canSeeProviders" class="mt-1" />@endunless
                            @unless ($s->trashed())
                                <span class="mt-1 flex gap-2">
                                    <x-ui.button variant="ghost" wire:click="approveStore({{ $s->id }})">Approve</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="startRejectStore({{ $s->id }})">Not approve</x-ui.button>
                                </span>
                            @endunless
                        @elseif ($s->approval_status === 'rejected')
                            <x-ui.badge color="red">Not approved</x-ui.badge>
                            @unless ($s->trashed())<x-ui.button variant="ghost" wire:click="approveStore({{ $s->id }})">Approve</x-ui.button>@endunless
                        @else
                            <x-ui.badge color="green">Approved</x-ui.badge>
                            @if (! $s->trashed() && $s->approved_at?->gt(now()->subDays(14))) <span class="mt-1 block"><x-partner.approved-whatsapp :subject="$s" /></span> @endif
                        @endif
                    </td>
                    <td class="px-4 py-2 text-right whitespace-nowrap"><div class="flex items-center justify-end gap-1">@unless ($s->trashed())<x-ui.button variant="ghost" wire:click="editStore({{ $s->id }})">Edit</x-ui.button>@endunless<x-ui.row-actions :id="$s->id" :archived="$s->trashed()" :can-manage="$canManage" :can-force="$canForce" /></div></td>
                </tr>
            @endforeach
        </tbody>
    </x-ui.table>

    <x-ui.modal :show="$rejectStoreId !== null" title="Not approve this shop">
        <label class="block text-sm mb-1">What should the seller fix? They see this on their portal.</label>
        <textarea rows="3" wire:model="rejectNote" class="border rounded px-3 py-2 text-sm w-full"></textarea>
        @error('rejectNote') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('rejectStoreId', null)">Cancel</x-ui.button>
            <x-ui.button variant="danger" wire:click="rejectStore">Not approve</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$showEditModal" title="Edit Store">
        <input type="text" wire:model="editName" class="border rounded px-3 py-2 text-sm w-full mb-3">
        <label class="flex items-center gap-2 text-sm mb-2">
            <input type="checkbox" wire:model="editIsActive"> Active
        </label>
        <label class="flex items-center gap-2 text-sm mb-2">
            <input type="checkbox" wire:model="editIsOpen"> Open right now
        </label>
        <label class="flex items-center gap-2 text-sm mb-3">
            <input type="checkbox" wire:model="editPrescriptionRequired"> Requires prescription upload (Pharmacy)
        </label>
        <label class="block text-sm mb-3">
            <span class="font-medium">Kind of shop</span>
            <select wire:model="editShopType" class="mt-1 border rounded px-3 py-2 text-sm w-full" data-testid="edit-shop-type">
                <option value="">Not chosen</option>
                @foreach (\App\Support\ShopTypes::TYPES as $key => $t)
                    <option value="{{ $key }}">{{ $t['icon'] }} {{ $t['label'] }}{{ $showEditModal && ! \App\Support\ShopTypes::isOpen($key) ? ' (not open yet)' : '' }}</option>
                @endforeach
            </select>
            @error('editShopType') <span class="text-red-700">{{ $message }}</span> @enderror
        </label>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="closeEditModal">Cancel</x-ui.button>
            <x-ui.button wire:click="saveEdit">Save</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
