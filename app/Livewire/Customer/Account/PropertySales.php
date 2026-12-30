<?php

namespace App\Livewire\Customer\Account;

use App\Models\PropertySale;
use App\Services\PropertySales\CheckFeeService;
use App\Services\PropertySales\PropertySaleService;
use App\Support\PropertySaleSettings;
use Livewire\Component;

/**
 * Account → Sell land or a house (owner 2026-12-12): the person's property posts with a coloured status badge each, one
 * big "Sell a property" button, and one-tap Mark as sold / Not available now / Available again / Renew.
 */
class PropertySales extends Component
{
    /** Where the form leaves its "Sent!" line for this page. */
    public const NOTICE = 'property-sales.notice';

    public string $notice = '';

    public function mount(): void
    {
        $this->notice = (string) session(self::NOTICE, '');
    }

    private function run(int $id, callable $action, string $done): void
    {
        $this->resetErrorBag();
        $this->notice = '';
        $sale = PropertySale::where('user_id', auth()->id())->findOrFail($id);
        try {
            $action(app(PropertySaleService::class), $sale);
            $this->notice = $done;
        } catch (\RuntimeException $e) {
            $this->addError('sales', $e->getMessage());
        }
    }

    public function markSold(int $id): void
    {
        $this->run($id, fn ($s, $sale) => $s->markSold(auth()->user(), $sale), 'Marked sold. Well done! It no longer shows to buyers.');
    }

    public function notAvailable(int $id): void
    {
        $this->run($id, fn ($s, $sale) => $s->setAvailable(auth()->user(), $sale, false), 'Hidden. Tap "Show again" when you want buyers to see it.');
    }

    public function availableAgain(int $id): void
    {
        $this->run($id, fn ($s, $sale) => $s->setAvailable(auth()->user(), $sale, true), 'Shown again.');
    }

    public function renew(int $id): void
    {
        $this->run($id, fn ($s, $sale) => $s->renew(auth()->user(), $sale), 'Renewed. It shows for another '.PropertySaleSettings::get('propsale.listing_days').' days.');
    }

    public function render()
    {
        $sales = PropertySale::where('user_id', auth()->id())->with('franchise.city')->latest('id')->get();

        return view('livewire.customer.account.property-sales', [
            'sales' => $sales,
            'waiting' => $sales->filter(fn ($s) => PropertySaleService::papersOpen($s) && CheckFeeService::waitingForPayment($s))->pluck('id')->all(),
            'open' => ($zones = PropertySaleService::postingZones())->isNotEmpty(),
            'free' => $zones->contains(fn ($z) => PropertySaleService::freePosting(array_filter(['zone_id' => $z->id, 'franchise_id' => $z->franchise_id, 'city_id' => $z->franchise?->city_id, 'country_id' => $z->franchise?->country_id]))),
            'verify' => auth()->user()->phone_verified_at === null,
            'namesMe' => PropertiesForMe::query(auth()->user())->exists(),
        ])->layout('components.layouts.customer', ['title' => 'Sell land or a house']);
    }
}
