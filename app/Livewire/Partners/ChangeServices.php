<?php

namespace App\Livewire\Partners;

use App\Actions\ChangePartnerServicesAction;
use App\Models\Provider;
use App\Models\ServiceCategory;
use App\Services\AuthorizationService;
use App\Support\HomeTrades;
use App\Support\Modules;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Change services (owner 2026-12-27): everyone who registered for home services in one list, each with their trades as
 * chips to tap and one Save. Super Admin sees everyone; franchise and zone staff see their own area only, the same
 * people whose partner page already let them change this.
 */
class ChangeServices extends Component
{
    use WithPagination;

    public const PERMISSION = 'providers.review_kyc';

    /** home | all | none */
    #[Url]
    public string $show = 'home';

    #[Url]
    public string $search = '';

    /** @var array<int, array<int|string>> partner id => ticked category ids (strings, as checkboxes send them) */
    public array $picked = [];

    public ?int $savedId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionAnywhere(self::PERMISSION), 403, 'You do not have permission to change partner services.');
        if (! in_array($this->show, ['home', 'all', 'none'], true)) {
            $this->show = 'home';
        }
    }

    public function updatedSearch(): void
    {
        $this->startOver();
    }

    public function showOnly(string $show): void
    {
        $this->show = in_array($show, ['home', 'all', 'none'], true) ? $show : 'home';
        $this->startOver();
    }

    public function save(int $partnerId, ChangePartnerServicesAction $change): void
    {
        $partner = $this->mine()->find($partnerId);
        abort_if($partner === null, 404);

        $this->savedId = null;
        $this->resetErrorBag();
        $offered = $this->services()->pluck('id')->all();
        $ticked = array_values(array_intersect($offered, array_map('intval', (array) ($this->picked[$partnerId] ?? []))));
        if ($ticked === []) {
            $this->addError('picked.'.$partnerId, 'Tick at least one service.');

            return;
        }

        // Categories of other modules are not on this screen, so they stay as they are.
        $others = array_diff(array_map('intval', $partner->skills ?? []), $offered);
        $this->picked[$partnerId] = array_map('strval', $change->handle(auth()->user(), $partner, array_merge($others, $ticked)));
        $this->savedId = $partnerId;
    }

    private function startOver(): void
    {
        $this->resetPage();
        $this->picked = [];
        $this->savedId = null;
        $this->resetErrorBag();
    }

    /** Partners in the user's own area. */
    private function mine()
    {
        return app(AuthorizationService::class)->scopeQuery(Provider::query(), auth()->user(), self::PERMISSION, [
            'zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id',
        ]);
    }

    /** Partners with any of these categories. Old rows hold the ids as text, so both forms are matched. */
    private function doing($query, array $ids)
    {
        return $query->where(function ($q) use ($ids) {
            $q->whereRaw('1 = 0');
            foreach ($ids as $id) {
                $q->orWhereJsonContains('skills', (int) $id)->orWhereJsonContains('skills', (string) $id);
            }
        });
    }

    private function services()
    {
        return once(fn () => ServiceCategory::query()->where('module', Modules::SERVICE)->assignableByStaff()
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name']));
    }

    private function partners()
    {
        $find = trim($this->search);
        $query = $this->mine()->with(['user', 'zone', 'franchise.city'])
            ->when($find !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where(fn ($w) => $w->where('name', 'like', "%{$find}%")->orWhere('phone', 'like', "%{$find}%"))));

        $query = match ($this->show) {
            'none' => $query->serviceProfessionals()->where(fn ($q) => $q->whereNull('skills')->orWhereJsonLength('skills', 0)),
            'all' => $this->doing($query, $this->services()->pluck('id')->all()),
            default => $this->doing($query, HomeTrades::ids()),
        };

        return $query->latest()->orderByDesc('id')->paginate(10);
    }

    public function render()
    {
        $partners = $this->partners();
        foreach ($partners as $partner) {
            $this->picked[$partner->id] ??= array_map('strval', $partner->skills ?? []);
        }

        [$home, $other] = $this->services()->partition(fn ($c) => in_array($c->id, HomeTrades::ids(), true));

        return view('livewire.partners.change-services', compact('partners', 'home', 'other'))
            ->layout('layouts.admin', ['title' => 'Change services']);
    }
}
