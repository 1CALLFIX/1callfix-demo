<?php

namespace App\Livewire\Customer\Account;

use App\Exceptions\AccountAlreadyExistsException;
use App\Services\Customer\CustomerLocationContext;
use App\Support\RentalKinds;
use App\Support\RentOut;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Rent out a property, a function hall or a vehicle (owner 2026-12-30): one tap on the area (a hall also gives its
 * name), then straight into the add form. No documents and no joining form; the team checks the rental itself.
 */
class RentOutStart extends Component
{
    #[Locked]
    public string $kind = '';

    public string $hallName = '';

    public function mount(string $kind)
    {
        $this->kind = $kind;
        if ($form = RentOut::form($kind, auth()->user())) {
            return $this->redirect($form);
        }
    }

    public function start(int $zoneId)
    {
        $user = auth()->user();
        if ($form = RentOut::form($this->kind, $user)) {
            return $this->redirect($form); // a second tap, or another tab
        }
        if (RentOut::cannotStartReason($this->kind, $user) !== null) {
            return null; // the page already says why
        }
        $zone = RentOut::zones($this->kind)->firstWhere('id', $zoneId);
        if ($zone === null) {
            $this->addError('zone', 'Tap your area.');

            return null;
        }
        if ($this->kind === RentalKinds::HALLS) {
            $this->validate(['hallName' => ['required', 'string', 'min:3', 'max:120']], [
                'hallName.required' => 'Write the name of your hall.', 'hallName.min' => 'Write the full name of your hall.',
            ]);
        }
        try {
            return $this->redirect(RentOut::start($this->kind, $user, $zone, trim($this->hallName)));
        } catch (AccountAlreadyExistsException) {
            return $this->redirect(RentOut::form($this->kind, $user->fresh()) ?? route('customer.partners'));
        }
    }

    public function render(CustomerLocationContext $location)
    {
        $here = $location->zone()?->id;

        return view('livewire.customer.account.rent-out-start', [
            'zones' => RentOut::zones($this->kind)->sortByDesc(fn ($z) => $z->id === $here)->values(),
            'blocked' => RentOut::cannotStartReason($this->kind, auth()->user()),
            'needsPhone' => auth()->user()->phone_verified_at === null,
        ])->layout('components.layouts.customer', ['title' => 'Rent out yours']);
    }
}
