<?php

namespace App\Livewire\Stores;

use App\Livewire\Concerns\HasRowArchive;
use Illuminate\Database\Eloquent\Model;
use App\Livewire\Concerns\ScopesOwnerProviders;
use App\Models\Store;
use App\Models\Zone;
use App\Services\ActivityLogger;
use App\Services\AuthorizationService;
use App\Support\Modules;
use Livewire\Component;
use Livewire\WithPagination;

/** Phase 24 (Marketplace Foundation) admin screen — the catalog-management counterpart to Properties\Manage. Row-scoped the same way. */
class Manage extends Component
{
    use ScopesOwnerProviders;
    use WithPagination;
    use HasRowArchive;

    public string $search = '';
    public string $moduleFilter = '';

    /** Admin menu 2026-11-03: Food → Restaurants opens this screen with ?moduleFilter=food. */
    protected $queryString = ['moduleFilter' => ['except' => '']];

    /** E-commerce Phase 1: '' | pending | approved | rejected (shops sellers opened through /partners). */
    public string $approvalFilter = '';

    /** Owner 2026-12-02: the shop whose owner's documents block approval, so the error can link to them. */
    public ?int $docsStoreId = null;

    /** Just approved: the banner with the WhatsApp message shows for this one (owner 2026-12-29). */
    public ?int $approvedId = null;

    /** The shop just made with "Create Store": its owner gets the Go live link (message, plus a WhatsApp button). */
    public ?int $newStoreId = null;

    public ?int $rejectStoreId = null;
    public string $rejectNote = '';

    public ?int $providerId = null;
    public ?int $zoneId = null;
    public string $module = 'commerce';
    public string $name = '';
    public string $addressLine = '';
    public ?float $lat = null;
    public ?float $lng = null;
    public string $phone = '';

    public bool $showEditModal = false;
    public ?int $editStoreId = null;
    public string $editName = '';
    public bool $editIsActive = true;
    public bool $editIsOpen = true;
    public bool $editPrescriptionRequired = false;
    /** Shop types (owner 2026-12-06): what the shop sells; decides its Add a product form. */
    public string $editShopType = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionAnywhere('stores.manage'), 403, 'You do not have permission to manage stores.');
    }

    private function scopeColumns(): array
    {
        return ['zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id'];
    }

    protected function archiveModel(): string
    {
        return \App\Models\Store::class;
    }

    /** stores.manage within the admin's own scope (a crafted id outside it is refused). */
    protected function canArchiveRow(Model $row): bool
    {
        if (! auth()->user()->hasPermissionAnywhere('stores.manage')) {
            return false;
        }

        $q = $this->scopedStoresQuery();

        return ($row->trashed() ? $q->onlyTrashed() : $q)->whereKey($row->getKey())->exists();
    }

    protected function archiveLabel(Model $row): string
    {
        return $row->name ?: '#'.$row->getKey();
    }

    private function scopedStoresQuery()
    {
        return app(AuthorizationService::class)
            ->scopeQuery(Store::query(), auth()->user(), 'stores.manage', $this->scopeColumns())
            ->with(['provider.user', 'franchise']);
    }

    public function createStore(): void
    {
        $this->validate([
            'providerId' => 'required|exists:providers,id',
            'zoneId' => 'required|exists:zones,id',
            'module' => 'required|in:'.implode(',', array_keys(Modules::ALL)),
            'name' => 'required|string|max:255',
            'addressLine' => 'required|string',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        $zone = Zone::with('franchise')->findOrFail($this->zoneId);

        // Same gap as the other catalog Manage screens -- the zones dropdown
        // is unscoped, so a zone-scoped actor holding stores.manage only in
        // Zone A could otherwise create a store under any other
        // zone/franchise platform-wide. edit/saveEdit were already safe
        // (scopedStoresQuery() 404s out-of-scope); create had no check.
        if (! auth()->user()->hasPermission('stores.manage', [
            'zone_id' => $zone->id, 'franchise_id' => $zone->franchise_id,
            'city_id' => $zone->franchise?->city_id, 'country_id' => $zone->franchise?->country_id,
        ])) {
            $this->addError('zoneId', 'You do not have permission to create a store in this zone.');
            return;
        }

        if (! $this->ownerProviderAllowed('stores.manage')) {
            return;
        }

        $store = Store::create([
            'provider_id' => $this->providerId, 'franchise_id' => $zone->franchise_id, 'zone_id' => $zone->id,
            'module' => $this->module, 'name' => $this->name, 'address_line' => $this->addressLine,
            'lat' => $this->lat, 'lng' => $this->lng, 'phone' => $this->phone ?: null,
            'is_active' => true, 'is_open' => true,
        ]);

        $this->reset(['providerId', 'zoneId', 'name', 'addressLine', 'lat', 'lng', 'phone']);
        $this->newStoreId = $store->id;
        $owner = $store->provider()->with('user')->first();
        // Owner 2026-12-02: a shop made here told its owner nothing. Until their documents are approved, the owner
        // gets "upload your documents" with the Go live link (message channels as set in Notifications).
        if ($owner?->user && $owner->kyc_status !== 'approved') {
            rescue(fn () => $owner->user->notify(new \App\Notifications\KycNotification('store_added',
                \App\Notifications\Support\ChannelResolver::resolve(array_filter(['zone_id' => $zone->id, 'franchise_id' => $zone->franchise_id])),
                ['store' => $store->name, 'place' => $store->isRestaurant() ? 'restaurant' : 'shop'])));
            session()->flash('message', "Store created. We sent {$owner->user->name} the link to upload their documents.");

            return;
        }
        session()->flash('message', 'Store created.');
    }

    public function editStore(int $storeId): void
    {
        $store = $this->scopedStoresQuery()->find($storeId);
        abort_if(! $store, 404);

        $this->editStoreId = $store->id;
        $this->editName = $store->name;
        $this->editIsActive = $store->is_active;
        $this->editIsOpen = $store->is_open;
        $this->editPrescriptionRequired = $store->prescription_required;
        $this->editShopType = (string) $store->shop_type;
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
    }

    public function saveEdit(): void
    {
        $store = $this->scopedStoresQuery()->find($this->editStoreId);
        abort_if(! $store, 404);

        $this->validate([
            'editName' => 'required|string|max:255',
            'editShopType' => ['nullable', 'in:'.implode(',', array_keys(\App\Support\ShopTypes::TYPES))],
        ]);
        // Pharmacy stays closed until Shop Settings opens it (owner 2026-12-06): a live shop cannot become one before.
        if ($this->editShopType !== '' && $this->editShopType !== (string) $store->shop_type
            && $store->approval_status === 'approved' && ! \App\Support\ShopTypes::isOpen($this->editShopType)) {
            $this->addError('editShopType', \App\Support\Fresh::isKind($this->editShopType) ? 'Fresh shops cannot join yet (Fresh Settings → Fresh shops can join).' : 'Pharmacy shops are not open yet (Shop Settings).');

            return;
        }

        $store->update([
            'name' => $this->editName, 'is_active' => $this->editIsActive,
            'is_open' => $this->editIsOpen, 'prescription_required' => $this->editPrescriptionRequired,
            'shop_type' => $store->isRestaurant() ? $store->shop_type : ($this->editShopType ?: null),
        ]);

        $this->showEditModal = false;
        session()->flash('message', 'Store updated.');
    }

    /**
     * E-commerce Phase 1: approve a shop a seller opened through /partners. Only once the seller's documents are
     * approved (the provider KYC queue); approving switches the shop on, and the seller opens it from their portal.
     */
    public function approveStore(int $storeId): void
    {
        $store = $this->scopedStoresQuery()->find($storeId);
        abort_if(! $store, 404);

        $this->docsStoreId = $this->approvedId = null;
        if ($store->provider?->kyc_status !== 'approved') {
            $this->docsStoreId = $store->id;
            session()->flash('error', "Approve {$store->provider?->user?->name}'s documents first, then the shop.");

            return;
        }

        // Food F1: no restaurant is approved without its FSSAI licence while Food Settings needs it.
        if ($store->missingFssai()) {
            session()->flash('error', "{$store->name} has no FSSAI licence number yet. The ".($store->isFreshShop() ? 'shop adds it in Shop details' : 'restaurant adds it on its Restaurant page').', then approve.');

            return;
        }

        // Pharmacy (owner 2026-12-06): closed until Shop Settings opens it, and never without its drug licence number.
        if ($store->shop_type && ! \App\Support\ShopTypes::isOpen($store->shop_type)) {
            session()->flash('error', $store->isFreshShop()
                ? "{$store->name} is a fresh shop. Fresh shops cannot join yet (Fresh Settings → Fresh shops can join)."
                : "{$store->name} is a pharmacy. Pharmacy shops are not open yet (Shop Settings → Pharmacy shops can open).");

            return;
        }
        if ($store->shop_type === 'pharmacy' && blank($store->drug_licence)) {
            session()->flash('error', "{$store->name} has no drug licence number yet. The shop adds it in Shop details, then approve.");

            return;
        }

        $store->update(['approval_status' => 'approved', 'approval_note' => null, 'approved_at' => now(), 'approved_by' => auth()->id(), 'is_active' => true]);
        ActivityLogger::logModel(auth()->user(), $store, 'Shop approved');
        // Automatic checks (2026-12-06): products added while the shop waited are checked again now it is approved.
        $store->refresh();
        foreach (\App\Models\Product::where('store_id', $store->id)->where('is_approved', false)->whereNull('refused_at')->get() as $waiting) {
            \App\Services\Catalog\ProductApproval::settle($waiting, $store);
        }
        // Field associates: the "shop live" reward is written now, at today's amount (never blocks the approval).
        rescue(fn () => app(\App\Services\FieldAssociates\FieldAssociateTracker::class)->syncStore($store));
        \App\Support\Partners\ApprovedMessage::notifyBusiness($store);
        $this->approvedId = $store->id;
        session()->flash('message', "{$store->name} approved. The seller can open it now.");
    }

    public function startRejectStore(int $storeId): void
    {
        abort_if(! $this->scopedStoresQuery()->find($storeId), 404);
        $this->rejectStoreId = $storeId;
        $this->rejectNote = '';
    }

    public function rejectStore(): void
    {
        $store = $this->scopedStoresQuery()->find($this->rejectStoreId);
        abort_if(! $store, 404);
        $this->validate(['rejectNote' => 'required|string|min:5|max:500'], ['rejectNote.required' => 'Tell the seller what to fix.']);

        $store->update(['approval_status' => 'rejected', 'approval_note' => trim($this->rejectNote), 'is_active' => false, 'is_open' => false]);
        ActivityLogger::logModel(auth()->user(), $store, 'Shop not approved', ['note' => trim($this->rejectNote)]);
        $this->rejectStoreId = null;
        session()->flash('message', "{$store->name} not approved. The seller sees your note.");
    }

    public function render()
    {
        $stores = $this->applyActiveFilter($this->scopedStoresQuery())
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
            ->when($this->moduleFilter !== '', fn ($q) => $q->where('module', $this->moduleFilter))
            ->when($this->approvalFilter !== '', fn ($q) => $q->where('approval_status', $this->approvalFilter))
            ->latest('id')
            ->paginate(20);

        return view('livewire.stores.manage', [
            'canManage' => auth()->user()->hasPermissionAnywhere('stores.manage'),
            'canForce' => $this->isSuperAdminUser(),
            'archiveBars' => $this->archiveBars(),
            'stores' => $stores,
            'providers' => $this->ownerProviderOptions('stores.manage'),
            'zones' => Zone::where('is_active', true)->orderBy('name')->get(),
            'modules' => Modules::ALL,
            // Phones get these as cards with big buttons at the top (owner 2026-12-29: approving on the field).
            'waitingShops' => $this->scopedStoresQuery()->where('approval_status', 'pending')->with('provider.user')->oldest('id')->limit(20)->get(),
            'pendingApprovals' => $this->scopedStoresQuery()->where('approval_status', 'pending')->count(),
            'canSeeProviders' => auth()->user()->hasPermissionAnywhere('providers.view'),
            'docsStore' => $this->docsStoreId ? $this->scopedStoresQuery()->find($this->docsStoreId) : null,
            'approvedStore' => $this->approvedId ? $this->scopedStoresQuery()->with('provider.user')->find($this->approvedId) : null,
            'newStore' => $this->newStoreId ? $this->scopedStoresQuery()->find($this->newStoreId) : null,
        ])->layout('layouts.admin', ['title' => 'Stores']);
    }
}
