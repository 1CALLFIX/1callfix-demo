<?php

namespace App\Livewire\Customer\Account;

use App\Models\PropertySale;
use App\Services\PropertySales\PropertySaleService;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Property for sale (owner 2026-12-12): the page behind the link an agent sends. The real owner, signed in with the
 * mobile number the agent gave, taps "Yes, I allow this agent" or "No, I did not allow this". Anyone else is only told
 * which number to sign in with (last four digits), nothing about the property.
 */
class PropertyConfirm extends Component
{
    #[Locked]
    public int $saleId;

    /** The price on the owner's screen: a yes is only for this price. */
    #[Locked]
    public float $seenPrice = 0;

    public string $done = '';

    public function mount(string $token): void
    {
        $sale = PropertySale::where('owner_confirm_token', $token)->firstOrFail();
        $this->saleId = $sale->id;
        // Kept out of the page for anyone who is not the owner.
        $this->seenPrice = PropertySaleService::isNamedOwner(auth()->user(), $sale) ? PropertySaleService::askedPrice($sale) : 0;
    }

    private function answer(callable $action, string $done): void
    {
        $this->resetErrorBag();
        $sale = PropertySale::findOrFail($this->saleId);
        try {
            $action(app(PropertySaleService::class), $sale);
            $this->done = $done;
        } catch (\RuntimeException $e) {
            $this->addError('confirm', $e->getMessage());
            $sale = $sale->fresh();
            $this->seenPrice = PropertySaleService::isNamedOwner(auth()->user(), $sale) ? PropertySaleService::askedPrice($sale) : 0;
        }
    }

    public function yes(): void
    {
        $this->answer(fn ($service, $sale) => $service->ownerConfirm(auth()->user(), $sale, $this->seenPrice), 'yes');
    }

    public function no(): void
    {
        $this->answer(fn ($service, $sale) => $service->ownerDeny(auth()->user(), $sale), 'no');
    }

    /** The agent wants a new price: the owner's yes to the agent stays either way. */
    public function okPrice(): void
    {
        $this->answer(fn ($service, $sale) => $service->ownerApprovePrice(auth()->user(), $sale, $this->seenPrice), 'yes');
    }

    public function keepPrice(): void
    {
        $this->answer(function ($service, $sale) {
            $this->seenPrice = PropertySaleService::askedPrice($service->ownerRejectPrice(auth()->user(), $sale));
        }, 'yes');
    }

    public function render()
    {
        $sale = PropertySale::with('user')->findOrFail($this->saleId);

        return view('livewire.customer.account.property-confirm', [
            'sale' => $sale,
            'isOwner' => PropertySaleService::isNamedOwner(auth()->user(), $sale),
            'isAgent' => $sale->user_id === auth()->id(),
            'last4' => substr((string) $sale->owner_phone, -4),
            'closed' => $sale->status === 'refused' || $sale->isSold(),
        ])->layout('components.layouts.customer', ['title' => 'Is this your property?']);
    }
}
