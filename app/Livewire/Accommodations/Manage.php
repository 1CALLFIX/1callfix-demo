<?php

namespace App\Livewire\Accommodations;

use App\Livewire\Concerns\HasRowArchive;
use Illuminate\Database\Eloquent\Model;
use App\Models\Accommodation;
use App\Models\AccommodationType;
use App\Models\HotelRatePlan;
use App\Models\HotelRoomType;
use App\Livewire\Concerns\ScopesOwnerProviders;
use App\Models\Zone;
use App\Services\AuthorizationService;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * HOTEL / STAY BOOKING MODULE admin screen — the catalog-management
 * counterpart to `Properties\Manage`, extended to cover the room-type/
 * rate-plan/inventory layer this vertical actually needs. All four
 * (Accommodations, Room Types, Rate Plans, Room Inventory) live behind the
 * single `accommodations.manage` permission and this one screen — same
 * scope-per-permission ratio `properties.manage` already establishes for a
 * comparable catalog surface, not four separate permissions with no real
 * access-control distinction between them.
 */
class Manage extends Component
{
    use ScopesOwnerProviders;
    use WithPagination;
    use HasRowArchive;

    /** Just approved: the banner with the WhatsApp message shows for this one (owner 2026-12-29). */
    public ?int $approvedId = null;

    public string $search = '';
    public ?int $selectedAccommodationId = null;

    // New accommodation form
    public ?int $providerId = null;
    public ?int $accommodationTypeId = null;
    public ?int $zoneId = null;
    public string $name = '';
    public string $addressLine = '';
    public ?float $lat = null;
    public ?float $lng = null;

    // Edit accommodation modal
    public bool $showEditModal = false;
    public ?int $editAccommodationId = null;
    public string $editName = '';
    public bool $editIsActive = true;
    public bool $editIsFeatured = false;
    /** '' = follow Hotel Settings, '1' = must accept, '0' = confirmed at once. */
    public string $editNeedsAcceptance = '';

    /** Hotels H1: list filter — '' all, or pending / approved / rejected. */
    public string $approvalFilter = '';
    public string $rejectReason = '';

    // New room type form
    public string $roomTypeName = '';
    public string $roomTypeMaxAdults = '2';
    public string $roomTypeMaxChildren = '0';
    public string $roomTypeTotalInventory = '1';

    // New rate plan form (per room type)
    public ?int $ratePlanRoomTypeId = null;
    public string $ratePlanName = '';
    public string $ratePlanMealPlan = 'room_only';
    public string $ratePlanCancellationLabel = 'flexible';
    public string $ratePlanNightlyRate = '0';

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionAnywhere('accommodations.manage'), 403, 'You do not have permission to manage accommodations.');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingApprovalFilter(): void
    {
        $this->resetPage();
    }

    private function scopeColumns(): array
    {
        return ['zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id'];
    }

    protected function archiveModel(): string
    {
        return \App\Models\Accommodation::class;
    }

    /** accommodations.manage within the admin's own scope (a crafted id outside it is refused). */
    protected function canArchiveRow(Model $row): bool
    {
        if (! auth()->user()->hasPermissionAnywhere('accommodations.manage')) {
            return false;
        }

        $q = $this->scopedAccommodationsQuery();

        return ($row->trashed() ? $q->onlyTrashed() : $q)->whereKey($row->getKey())->exists();
    }

    protected function archiveLabel(Model $row): string
    {
        return $row->name ?: '#'.$row->getKey();
    }

    private function scopedAccommodationsQuery()
    {
        return app(AuthorizationService::class)
            ->scopeQuery(Accommodation::query(), auth()->user(), 'accommodations.manage', $this->scopeColumns())
            ->with(['provider.user', 'accommodationType', 'franchise']);
    }

    public function createAccommodation(): void
    {
        $this->validate([
            'providerId' => 'required|exists:providers,id',
            'accommodationTypeId' => 'required|exists:accommodation_types,id',
            'zoneId' => 'required|exists:zones,id',
            'name' => 'required|string|max:255',
            'addressLine' => 'required|string',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        $zone = Zone::with('franchise')->findOrFail($this->zoneId);

        // Same gap as the other catalog Manage screens -- the zones dropdown
        // is unscoped, so a zone-scoped actor holding accommodations.manage
        // only in Zone A could otherwise create an accommodation under any
        // other zone/franchise platform-wide. edit/saveEdit and the nested
        // room-type/rate-plan creators were already safe (they all resolve
        // through scopedAccommodationsQuery()->find(), which 404s
        // out-of-scope); create had no check.
        if (! auth()->user()->hasPermission('accommodations.manage', [
            'zone_id' => $zone->id, 'franchise_id' => $zone->franchise_id,
            'city_id' => $zone->franchise?->city_id, 'country_id' => $zone->franchise?->country_id,
        ])) {
            $this->addError('zoneId', 'You do not have permission to create an accommodation in this zone.');
            return;
        }

        if (! $this->ownerProviderAllowed('accommodations.manage')) {
            return;
        }

        Accommodation::create([
            'provider_id' => $this->providerId, 'accommodation_type_id' => $this->accommodationTypeId,
            'franchise_id' => $zone->franchise_id, 'zone_id' => $zone->id,
            'name' => $this->name, 'address_line' => $this->addressLine, 'lat' => $this->lat, 'lng' => $this->lng,
            'is_active' => true,
            // Added by an admin: already checked, so approved (a partner sign-up waits as 'pending').
            'approval_status' => 'approved', 'approved_at' => now(),
        ]);

        $this->reset(['providerId', 'accommodationTypeId', 'zoneId', 'name', 'addressLine', 'lat', 'lng']);
        session()->flash('message', 'Accommodation created.');
    }

    public function editAccommodation(int $accommodationId): void
    {
        $accommodation = $this->scopedAccommodationsQuery()->find($accommodationId);
        abort_if(! $accommodation, 404);

        $this->editAccommodationId = $accommodation->id;
        $this->editName = $accommodation->name;
        $this->editIsActive = $accommodation->is_active;
        $this->editIsFeatured = (bool) $accommodation->is_featured;
        $this->editNeedsAcceptance = $accommodation->needs_acceptance === null ? '' : ($accommodation->needs_acceptance ? '1' : '0');
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
    }

    public function saveEdit(): void
    {
        $accommodation = $this->scopedAccommodationsQuery()->find($this->editAccommodationId);
        abort_if(! $accommodation, 404);

        $this->validate(['editName' => 'required|string|max:255', 'editNeedsAcceptance' => 'in:,0,1']);

        // A hotel goes live only after approval (Hotels H1): switching on a pending / rejected hotel is refused.
        if ($this->editIsActive && ! $accommodation->isApproved()) {
            $this->addError('editIsActive', 'Approve this hotel first.');

            return;
        }
        $accommodation->update([
            'name' => $this->editName, 'is_active' => $this->editIsActive, 'is_featured' => $this->editIsFeatured,
            'needs_acceptance' => $this->editNeedsAcceptance === '' ? null : $this->editNeedsAcceptance === '1',
        ]);
        \App\Services\ActivityLogger::logModel(auth()->user(), $accommodation, 'Accommodation edited (admin)', [
            'active' => $this->editIsActive, 'featured' => $this->editIsFeatured, 'needs_acceptance' => $this->editNeedsAcceptance ?: 'settings',
        ]);

        $this->showEditModal = false;
        session()->flash('message', 'Accommodation updated.');
    }

    /**
     * Hotels H1: approve a hotel that joined through /partners. Refused until it has the Hotel Settings minimum of
     * photos and at least one room with a price, so customers never see an empty listing. Approving switches it on.
     */
    public function approve(int $accommodationId): void
    {
        $accommodation = $this->scopedAccommodationsQuery()->find($accommodationId);
        abort_if(! $accommodation, 404);

        $this->approvedId = null;
        $missing = collect(\App\Livewire\Hotel\Dashboard::checklist($accommodation, array_filter([
            'zone_id' => $accommodation->zone_id, 'franchise_id' => $accommodation->franchise_id,
            'city_id' => $accommodation->franchise?->city_id, 'country_id' => $accommodation->franchise?->country_id,
        ])))->reject(fn ($i) => $i['done'])->pluck('label');
        if ($missing->isNotEmpty()) {
            session()->flash('error', 'Not ready to approve: '.$missing->implode(', ').'.');

            return;
        }

        $accommodation->update(['approval_status' => 'approved', 'approved_at' => now(), 'rejection_reason' => null, 'is_active' => true]);
        \App\Services\ActivityLogger::logModel(auth()->user(), $accommodation, 'Hotel approved (admin)');
        \App\Support\Partners\ApprovedMessage::notifyBusiness($accommodation);
        $this->approvedId = $accommodation->id;
        session()->flash('message', "{$accommodation->name} approved and switched on.");
    }

    public function reject(int $accommodationId): void
    {
        $accommodation = $this->scopedAccommodationsQuery()->find($accommodationId);
        abort_if(! $accommodation, 404);
        $this->validate(['rejectReason' => 'required|string|min:5|max:500'], ['rejectReason.required' => 'Tell the hotel what to fix.']);

        $accommodation->update(['approval_status' => 'rejected', 'rejection_reason' => trim($this->rejectReason), 'is_active' => false]);
        \App\Services\ActivityLogger::logModel(auth()->user(), $accommodation, 'Hotel not approved (admin)', ['reason' => trim($this->rejectReason)]);
        $this->reset('rejectReason');
        session()->flash('message', "{$accommodation->name} marked not approved. The hotel sees your reason in its portal.");
    }

    // ============================== Room types + rate plans (nested, per selected accommodation) ==============================

    public function viewAccommodation(int $accommodationId): void
    {
        $accommodation = $this->scopedAccommodationsQuery()->find($accommodationId);
        abort_if(! $accommodation, 404);

        $this->selectedAccommodationId = $accommodationId;
    }

    public function backToList(): void
    {
        $this->selectedAccommodationId = null;
    }

    private function assertSelectedAccommodation(): Accommodation
    {
        $accommodation = $this->scopedAccommodationsQuery()->find($this->selectedAccommodationId);
        abort_if(! $accommodation, 404);

        return $accommodation;
    }

    public function createRoomType(): void
    {
        $accommodation = $this->assertSelectedAccommodation();

        $this->validate([
            'roomTypeName' => 'required|string|max:255',
            'roomTypeMaxAdults' => 'required|integer|min:1',
            'roomTypeMaxChildren' => 'required|integer|min:0',
            'roomTypeTotalInventory' => 'required|integer|min:1',
        ]);

        HotelRoomType::create([
            'accommodation_id' => $accommodation->id,
            'name' => $this->roomTypeName,
            'max_adults' => $this->roomTypeMaxAdults,
            'max_children' => $this->roomTypeMaxChildren,
            'total_inventory' => $this->roomTypeTotalInventory,
            'is_active' => true,
        ]);

        $this->reset(['roomTypeName', 'roomTypeMaxAdults', 'roomTypeMaxChildren', 'roomTypeTotalInventory']);
        $this->roomTypeMaxAdults = '2';
        $this->roomTypeMaxChildren = '0';
        $this->roomTypeTotalInventory = '1';
        session()->flash('message', 'Room type created.');
    }

    public function toggleRoomTypeActive(int $roomTypeId): void
    {
        $accommodation = $this->assertSelectedAccommodation();
        $roomType = HotelRoomType::where('accommodation_id', $accommodation->id)->findOrFail($roomTypeId);
        $roomType->update(['is_active' => ! $roomType->is_active]);
    }

    public function createRatePlan(): void
    {
        $accommodation = $this->assertSelectedAccommodation();

        $this->validate([
            'ratePlanRoomTypeId' => 'required|exists:hotel_room_types,id',
            'ratePlanName' => 'required|string|max:255',
            'ratePlanMealPlan' => 'required|in:room_only,breakfast,half_board,full_board',
            'ratePlanCancellationLabel' => 'required|in:flexible,non_refundable',
            'ratePlanNightlyRate' => 'required|numeric|min:0',
        ]);

        $roomType = HotelRoomType::where('accommodation_id', $accommodation->id)->findOrFail($this->ratePlanRoomTypeId);

        HotelRatePlan::create([
            'hotel_room_type_id' => $roomType->id,
            'name' => $this->ratePlanName,
            'meal_plan' => $this->ratePlanMealPlan,
            'cancellation_policy_label' => $this->ratePlanCancellationLabel,
            'nightly_rate' => $this->ratePlanNightlyRate,
            'is_active' => true,
        ]);

        $this->reset(['ratePlanRoomTypeId', 'ratePlanName', 'ratePlanMealPlan', 'ratePlanCancellationLabel', 'ratePlanNightlyRate']);
        $this->ratePlanMealPlan = 'room_only';
        $this->ratePlanCancellationLabel = 'flexible';
        $this->ratePlanNightlyRate = '0';
        session()->flash('message', 'Rate plan created.');
    }

    public function toggleRatePlanActive(int $ratePlanId): void
    {
        $accommodation = $this->assertSelectedAccommodation();
        $ratePlan = HotelRatePlan::whereHas('roomType', fn ($q) => $q->where('accommodation_id', $accommodation->id))->findOrFail($ratePlanId);
        $ratePlan->update(['is_active' => ! $ratePlan->is_active]);
    }

    public function render()
    {
        if ($this->selectedAccommodationId) {
            $accommodation = $this->assertSelectedAccommodation();
            $roomTypes = HotelRoomType::where('accommodation_id', $accommodation->id)->with('ratePlans')->orderBy('name')->get();

            return view('livewire.accommodations.manage', [
                'canManage' => false, 'canForce' => false, 'archiveBars' => $this->archiveBars(),
                'accommodation' => $accommodation, 'accommodations' => null, 'roomTypes' => $roomTypes,
            ])->layout('layouts.admin', ['title' => 'Accommodations']);
        }

        $accommodations = $this->applyActiveFilter($this->scopedAccommodationsQuery())
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
            ->when(in_array($this->approvalFilter, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('approval_status', $this->approvalFilter))
            ->latest('id')
            ->paginate(20);

        return view('livewire.accommodations.manage', [
            'canManage' => auth()->user()->hasPermissionAnywhere('accommodations.manage'),
            'canForce' => $this->isSuperAdminUser(),
            'archiveBars' => $this->archiveBars(),
            'approvedHotel' => $this->approvedId ? $this->scopedAccommodationsQuery()->find($this->approvedId) : null,
            'accommodation' => null, 'accommodations' => $accommodations, 'roomTypes' => null,
            'providers' => $this->ownerProviderOptions('accommodations.manage'),
            'accommodationTypes' => AccommodationType::where('is_active', true)->orderBy('name')->get(),
            'zones' => Zone::where('is_active', true)->orderBy('name')->get(),
            'pendingCount' => $this->scopedAccommodationsQuery()->where('approval_status', 'pending')->count(),
        ])->layout('layouts.admin', ['title' => 'Accommodations']);
    }
}
