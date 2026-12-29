<?php

namespace App\Livewire\Workers;

use App\Actions\ReviewFieldWorkerKycAction;
use App\Models\FieldWorker;
use App\Models\FieldWorkerCapability;
use App\Services\AuthorizationService;
use App\Support\WorkerTypes;
use Livewire\Component;

/** Mirrors Providers\Show exactly (KYC approve/reject), plus B0.1's capability model management — the piece B0.1/B0.2 built and tested end-to-end but never gave an admin screen. */
class Show extends Component
{
    public FieldWorker $fieldWorker;
    public string $rejectionReason = '';

    /** Per-document rejection reasons, keyed by document id (same as Providers\Show). */
    public array $documentRejectionReason = [];
    public string $flashMessage = '';
    public string $flashType = 'success';

    public string $newCapabilityType = 'service_technician';

    /** Parcel Stage 3 (goods vehicles): the vehicle this rider drives and its number plate (riders only get orders for their vehicle). */
    public string $vehicleType = 'two_wheeler';
    public string $vehicleNumber = '';
    public ?int $newCapabilityServiceCategoryId = null;

    /** workers.view was seeded (2026_08_11_047000) but never checked on this detail screen (only approve/reject were gated, via canReview()'s workers.review_kyc) -- see Commissions\Index's identical fix for the full reasoning. */
    public function mount(int $workerId)
    {
        abort_unless(auth()->user()->hasPermissionAnywhere('workers.view'), 403, 'You do not have permission to view workers.');

        $columns = ['zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id'];

        // ->first() + abort_if(), not findOrFail() -- see Bookings\Show::mount()'s
        // identical comment for why ModelNotFoundException isn't safe here.
        $fieldWorker = app(AuthorizationService::class)
            ->scopeQuery(FieldWorker::query(), auth()->user(), 'workers.view', $columns)
            ->with(['user', 'zone', 'franchise.country', 'documents', 'capabilities.serviceCategory', 'partnerLinks.provider.user'])
            ->find($workerId);

        abort_if(! $fieldWorker, 404);

        $this->fieldWorker = $fieldWorker;
        $this->vehicleType = $fieldWorker->vehicle_type ?: 'two_wheeler';
        $this->vehicleNumber = (string) $fieldWorker->vehicle_number;
    }

    /** Stage 3: correct the rider's vehicle (e.g. they switched from a bike to a mini truck); audit-logged. */
    public function saveVehicle(): void
    {
        if (! $this->canReview()) {
            $this->flashType = 'error';
            $this->flashMessage = 'You do not have permission to change this worker.';

            return;
        }
        $this->validate([
            'vehicleType' => ['required', 'in:'.implode(',', array_keys(\App\Services\Parcel\ParcelSettings::VEHICLES))],
            'vehicleNumber' => [\App\Services\Parcel\ParcelSettings::isGoodsVehicle($this->vehicleType) ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 \-]{4,20}$/'],
        ], ['vehicleNumber.required' => 'A goods vehicle needs its number plate.', 'vehicleNumber.regex' => 'Enter the number plate as written, e.g. AP 26 TA 1234.']);

        $before = ['vehicle_type' => $this->fieldWorker->vehicle_type, 'vehicle_number' => $this->fieldWorker->vehicle_number];
        $this->fieldWorker->forceFill([
            'vehicle_type' => $this->vehicleType,
            'vehicle_number' => \App\Actions\CreateParcelRiderAction::normalisePlate($this->vehicleNumber),
        ])->save();
        \App\Services\ActivityLogger::logModel(auth()->user(), $this->fieldWorker, 'Rider vehicle changed', [
            'before' => $before, 'after' => ['vehicle_type' => $this->fieldWorker->vehicle_type, 'vehicle_number' => $this->fieldWorker->vehicle_number],
        ]);
        $this->vehicleNumber = (string) $this->fieldWorker->vehicle_number;
        $this->flashType = 'success';
        $this->flashMessage = 'Vehicle saved.';
    }

    public function workerTypeOptions(): array
    {
        return WorkerTypes::ALL;
    }

    private function canReview(): bool
    {
        return auth()->user()->hasPermission('workers.review_kyc', array_filter([
            'zone_id' => $this->fieldWorker->zone_id,
            'franchise_id' => $this->fieldWorker->franchise_id,
        ]));
    }

    /**
     * Per-document review, copied from Providers\Show: approve() requires every required document to be approved
     * first, and a rider who signed up on /partners arrives with all of them 'pending' — without this the worker
     * could never be approved.
     */
    public function approveDocument(int $documentId): void
    {
        $this->reviewDocument($documentId, 'approved');
    }

    public function rejectDocument(int $documentId): void
    {
        $reason = trim($this->documentRejectionReason[$documentId] ?? '');

        if ($reason === '') {
            $this->flashType = 'error';
            $this->flashMessage = 'Enter a reason before rejecting a document.';
            return;
        }

        $this->reviewDocument($documentId, 'rejected', $reason);
    }

    private function reviewDocument(int $documentId, string $status, ?string $reason = null): void
    {
        if (! $this->canReview()) {
            $this->flashType = 'error';
            $this->flashMessage = 'You do not have permission to review this worker\'s documents.';
            return;
        }

        // The id comes from client-editable Livewire state — only this worker's own current documents.
        $document = $this->fieldWorker->documents()->where('is_current', true)->find($documentId);

        if (! $document) {
            $this->flashType = 'error';
            $this->flashMessage = 'That document is no longer available for review.';
            return;
        }

        $document->update([
            'status' => $status,
            'rejection_reason' => $status === 'rejected' ? $reason : null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        unset($this->documentRejectionReason[$documentId]);
        $this->fieldWorker->load(['documents', 'currentDocuments']);

        if ($status === 'rejected') {
            app(\App\Services\Kyc\KycDocumentService::class)->tellRejected($this->fieldWorker, $document);
        }

        $this->flashType = 'success';
        $this->flashMessage = $status === 'rejected' ? 'Asked to upload it again. If they do not use email or the app, tap "Tell them on WhatsApp".' : 'Document approved.';
    }

    /** Approved on this visit: the WhatsApp banner shows (owner 2026-12-29). */
    public bool $justApproved = false;

    public function approve(ReviewFieldWorkerKycAction $action)
    {
        if (! $this->canReview()) {
            $this->flashType = 'error';
            $this->flashMessage = 'You do not have permission to review this worker.';
            return;
        }

        try {
            $this->fieldWorker = $action->approve($this->fieldWorker->id);
            $this->fieldWorker->load('documents');
            $this->justApproved = true;
            $this->flashType = 'success';
            $this->flashMessage = 'Worker approved. They can now go online and be assigned jobs.';
        } catch (\Throwable $e) {
            $this->flashType = 'error';
            $this->flashMessage = $e->getMessage();
        }
    }

    public function reject(ReviewFieldWorkerKycAction $action)
    {
        if (! $this->canReview()) {
            $this->flashType = 'error';
            $this->flashMessage = 'You do not have permission to review this worker.';
            return;
        }

        if (! $this->rejectionReason) {
            $this->flashType = 'error';
            $this->flashMessage = 'Enter a reason for rejection.';
            return;
        }

        $this->fieldWorker = $action->reject($this->fieldWorker->id, $this->rejectionReason);
        $this->fieldWorker->load('documents');
        $this->flashType = 'success';
        $this->flashMessage = 'Worker rejected.';
        $this->rejectionReason = '';
    }

    public function toggleActive()
    {
        if (! $this->canReview()) {
            $this->flashType = 'error';
            $this->flashMessage = 'You do not have permission to change this worker\'s status.';
            return;
        }

        $this->fieldWorker->is_active = ! $this->fieldWorker->is_active;
        $this->fieldWorker->save();
        $this->flashType = 'success';
        $this->flashMessage = $this->fieldWorker->is_active ? 'Worker activated.' : 'Worker deactivated.';
    }

    public function addCapability()
    {
        if (! $this->canReview()) {
            $this->flashType = 'error';
            $this->flashMessage = 'You do not have permission to manage this worker\'s capabilities.';
            return;
        }

        $this->validate([
            'newCapabilityType' => ['required', 'in:' . implode(',', WorkerTypes::slugs())],
        ]);

        $alreadyHas = $this->fieldWorker->capabilities()
            ->where('capability_type', $this->newCapabilityType)
            ->where('service_category_id', $this->newCapabilityServiceCategoryId)
            ->exists();

        if ($alreadyHas) {
            $this->flashType = 'error';
            $this->flashMessage = 'This worker already has that exact capability.';
            return;
        }

        FieldWorkerCapability::create([
            'field_worker_id' => $this->fieldWorker->id,
            'capability_type' => $this->newCapabilityType,
            'service_category_id' => $this->newCapabilityServiceCategoryId,
        ]);

        $this->fieldWorker->load('capabilities.serviceCategory');
        $this->newCapabilityServiceCategoryId = null;
        $this->flashType = 'success';
        $this->flashMessage = 'Capability added.';
    }

    public function removeCapability(int $capabilityId)
    {
        if (! $this->canReview()) {
            $this->flashType = 'error';
            $this->flashMessage = 'You do not have permission to manage this worker\'s capabilities.';
            return;
        }

        FieldWorkerCapability::where('id', $capabilityId)
            ->where('field_worker_id', $this->fieldWorker->id)
            ->delete();

        $this->fieldWorker->load('capabilities.serviceCategory');
        $this->flashType = 'success';
        $this->flashMessage = 'Capability removed.';
    }

    public function render()
    {
        return view('livewire.workers.show')
            ->layout('layouts.admin', ['title' => 'Review Worker']);
    }
}
