<?php

namespace App\Livewire\Customer\Account;

use App\Models\PropertySale;
use App\Models\User;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * Account → Agents selling for you (owner 2026-12-12): every property an agent posted with this person's verified
 * number as the owner. The owner sees the price buyers see, OKs a new one, and can stop the agent any time.
 */
class PropertiesForMe extends Component
{
    public string $notice = '';

    /** Posts that name this person as the owner; none until their number is verified. */
    public static function query(User $user): Builder
    {
        $phone = $user->phone_verified_at !== null ? PropertySale::phoneKey($user->phone) : '';

        return PropertySale::query()->where('posted_by', 'agent')->where('user_id', '!=', $user->id)
            ->when($phone !== '', fn ($q) => $q->where('owner_phone', $phone), fn ($q) => $q->whereRaw('1 = 0'));
    }

    private function run(int $id, callable $action, string $done): void
    {
        $this->resetErrorBag();
        $this->notice = '';
        $sale = self::query(auth()->user())->findOrFail($id);
        try {
            $action(app(PropertySaleService::class), $sale);
            $this->notice = $done;
        } catch (\RuntimeException $e) {
            $this->addError('mine', $e->getMessage());
        }
    }

    public function allow(int $id, float $seen): void
    {
        $this->run($id, fn ($s, $sale) => $s->ownerConfirm(auth()->user(), $sale, $seen), 'Thank you. You allowed this agent.');
    }

    public function deny(int $id): void
    {
        $this->run($id, fn ($s, $sale) => $s->ownerDeny(auth()->user(), $sale), 'Done. This post is closed.');
    }

    public function okPrice(int $id, float $seen): void
    {
        $this->run($id, fn ($s, $sale) => $s->ownerApprovePrice(auth()->user(), $sale, $seen), 'Buyers now see the new price.');
    }

    public function noPrice(int $id): void
    {
        $this->run($id, fn ($s, $sale) => $s->ownerRejectPrice(auth()->user(), $sale), 'The old price stays.');
    }

    public function withdraw(int $id): void
    {
        $this->run($id, fn ($s, $sale) => $s->ownerWithdraw(auth()->user(), $sale), 'Stopped. Buyers no longer see this property.');
    }

    public function render()
    {
        return view('livewire.customer.account.properties-for-me', [
            'sales' => self::query(auth()->user())->with('user')->latest('id')->get(),
            'needsPhone' => auth()->user()->phone_verified_at === null,
        ])->layout('components.layouts.customer', ['title' => 'Agents selling for you']);
    }
}
