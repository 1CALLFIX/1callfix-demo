<?php

namespace App\Livewire\PropertySales;

use App\Models\ListingFee;
use App\Models\PropertySale;
use App\Services\ActivityLogger;
use App\Services\AuthorizationService;
use App\Services\PropertySales\CheckFeeService;
use App\Services\PropertySales\PropertySaleService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin → Rental → Property for sale (owner 2026-12-12). The franchise team or HQ opens the ownership papers, checks
 * the name and the government record, and taps Verify, Needs changes or Refuse; one check is enough. Row scope:
 * `property_sales.check` on the post's own zone / franchise / city / country. Nobody checks their own post.
 */
class Manage extends Component
{
    use WithPagination;

    public const TABS = ['in_review' => 'Waiting for you', 'badge' => 'Want the badge', 'reported' => 'Reported', 'approved' => 'Up', 'rejected' => 'Needs changes', 'refused' => 'Refused', '' => 'All'];

    private const PERMISSION = 'property_sales.check';

    private const COLUMNS = ['zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id'];

    private const NO_TICKS = ['name_ok' => false, 'record_ok' => false, 'ec_ok' => false, 'owner_called' => false];

    #[Url(as: 'status')]
    public string $statusFilter = 'in_review';

    public ?int $selectedId = null;

    /** What the checker ticked for the open post. */
    public array $ticks = self::NO_TICKS;

    public string $note = '';

    public string $reason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionAnywhere(self::PERMISSION), 403, 'You do not have permission to check property for sale.');
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
        $this->backToList();
    }

    private static function scoped($query)
    {
        return app(AuthorizationService::class)->scopeQuery($query, auth()->user(), self::PERMISSION, self::COLUMNS);
    }

    /** The open post, read again inside this person's own area on every tap. */
    private function selected(): PropertySale
    {
        return self::scoped(PropertySale::query())->with(['user', 'owner', 'checker', 'franchise', 'zone', 'documents', 'reports.user'])->find($this->selectedId) ?? abort(404);
    }

    public function view(int $id): void
    {
        $this->backToList();
        $this->selectedId = $id;
        $this->selected();
    }

    public function backToList(): void
    {
        $this->reset('selectedId', 'ticks', 'note', 'reason');
        $this->resetErrorBag();
    }

    private function run(string $log, callable $action, string $done): void
    {
        $sale = $this->selected();
        $this->resetErrorBag();
        try {
            $action(app(PropertySaleService::class), $sale);
        } catch (\RuntimeException $e) {
            $this->addError('check', $e->getMessage());

            return;
        }
        ActivityLogger::logModel(auth()->user(), $sale, $log, array_filter(['reason' => trim($this->reason), 'note' => trim($this->note)]));
        $this->backToList();
        session()->flash('message', $done);
        $this->dispatch('sale-message'); // the buttons are far down: bring the message into view
    }

    private function needReason(string $message): void
    {
        $this->validate(['reason' => 'required|string|min:5|max:500'], ['reason.required' => $message, 'reason.min' => $message]);
    }

    public function verify(): void
    {
        $this->validate(['note' => 'nullable|string|max:1000']);
        $this->run('Property papers verified (admin)', fn ($s, $sale) => $s->verify(auth()->user(), $sale, $this->ticks, $this->note), 'Verified. Buyers see it with the ✓ Verified badge.');
    }

    public function showWithoutBadge(): void
    {
        $this->validate(['note' => 'nullable|string|max:1000']);
        $this->run('Property post shown without a papers check (admin)', fn ($s, $sale) => $s->showWithoutBadge(auth()->user(), $sale, (bool) ($this->ticks['owner_called'] ?? false), $this->note), 'Up. Buyers see it, marked "Papers not checked yet".');
    }

    public function askForPapers(): void
    {
        $this->needReason('Tell the person which paper is missing or not clear.');
        $this->run('Clearer papers asked for (admin)', fn ($s, $sale) => $s->askForPapers(auth()->user(), $sale, $this->reason), 'Asked. The post stays up without the badge.');
    }

    public function sendBack(): void
    {
        $this->needReason('Tell the person what to change.');
        $this->run('Property post sent back (admin)', fn ($s, $sale) => $s->sendBack(auth()->user(), $sale, $this->reason), 'Sent back with your reason. They can send it again, free.');
    }

    public function refuse(): void
    {
        $this->needReason('Tell the person why it is refused.');
        $this->run('Property post refused (admin)', fn ($s, $sale) => $s->refuse(auth()->user(), $sale, $this->reason), 'Refused. This post is closed for good.');
    }

    public function priceOkByCall(): void
    {
        $this->validate(['note' => 'nullable|string|max:1000']);
        $this->run('Owner agreed to a new price on a call (admin)', fn ($s, $sale) => $s->priceOkByCall(auth()->user(), $sale, $this->note), 'Saved. Buyers see the new price.');
    }

    public function dismissReports(): void
    {
        $this->run('Property reports dismissed (admin)', fn ($s, $sale) => $s->dismissReports(auth()->user(), $sale), 'Reports closed.');
    }

    public function upholdReports(): void
    {
        $this->needReason('Tell the person why it was taken down.');
        $this->run('Property reports upheld (admin)', fn ($s, $sale) => $s->upholdReports(auth()->user(), $sale, $this->reason), 'Taken down and sent back with your reason.');
    }

    /** Free posts that are up and wait for the papers check. */
    private function wantBadge($q): void
    {
        $q->where('status', 'approved')->whereNotNull('check_requested_at')->whereNull('sold_at');
    }

    /** Check fees paid this month in this person's area, and the franchise's share (fixed on each fee when paid). */
    private function feeMoney(): array
    {
        $fees = app(AuthorizationService::class)->scopeQuery(ListingFee::query(), auth()->user(), self::PERMISSION, ['franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id'])
            ->where('listing_type', CheckFeeService::TYPE)->where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth());

        return ['count' => (clone $fees)->count(), 'total' => (float) (clone $fees)->sum('amount'), 'share' => (float) (clone $fees)->sum('franchise_share')];
    }

    public function render()
    {
        $data = [
            'inReview' => self::scoped(PropertySale::query())->where('status', 'in_review')->count(),
            'wantBadge' => self::scoped(PropertySale::query())->where($this->wantBadge(...))->count(),
            'reported' => self::scoped(PropertySale::query())->where('open_reports', '>', 0)->count(),
            'feeMoney' => $this->feeMoney(),
        ];
        if ($this->selectedId) {
            $data['sale'] = $this->selected();
            $data['free'] = PropertySaleService::freePosting($data['sale']->scope());
            $data['otherPosts'] = PropertySaleService::otherPostsBy($data['sale']);
        } else {
            $data['sales'] = self::scoped(PropertySale::query())->with(['user', 'franchise', 'zone'])
                ->when($this->statusFilter === 'reported', fn ($q) => $q->where('open_reports', '>', 0)->orderByRaw('hidden_for_reports_at is null')->orderByDesc('open_reports'))
                ->when($this->statusFilter === 'badge', fn ($q) => $q->where($this->wantBadge(...))->oldest('check_requested_at'))
                ->when(array_key_exists($this->statusFilter, PropertySale::STATUS_LABELS), fn ($q) => $q->where('status', $this->statusFilter))
                ->when($this->statusFilter === '', fn ($q) => $q->where('status', '!=', 'draft'))
                ->orderByRaw("status = 'in_review' desc")->oldest('submitted_at')->latest('id')->paginate(20);
        }

        return view('livewire.property-sales.manage', $data)->layout('layouts.admin', ['title' => 'Property for sale']);
    }
}
