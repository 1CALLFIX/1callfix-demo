<?php

namespace App\Livewire\Services;

use App\Services\SettingsAuditor;
use App\Services\VisitCharges;
use Livewire\Component;

/** Admin → Services: the minimum bill and the distance charge, one tap each. Super Admin only. */
class VisitChargesCard extends Component
{
    public string $saved = '';

    public string $minimum = '';

    public function mount(): void
    {
        $now = VisitCharges::amount(VisitCharges::MINIMUM);
        $this->minimum = $now > 0 ? (string) (int) $now : '';
    }

    public function saveMinimum(): void
    {
        abort_unless(auth()->user()?->role === 'super_admin', 403, 'Only Super Admin can change these amounts.');
        $this->saved = '';
        $this->validate(['minimum' => 'nullable|integer|min:0|max:'.VisitCharges::MINIMUM_LIMIT], [], ['minimum' => 'smallest bill']);
        SettingsAuditor::put(auth()->user(), VisitCharges::MINIMUM, $this->minimum === '' ? '0' : (string) (int) $this->minimum);
        $this->saved = 'Saved. New bookings use it now; bookings already made keep their price.';
    }

    public function choose(string $key, int $amount): void
    {
        abort_unless(auth()->user()?->role === 'super_admin', 403, 'Only Super Admin can change these amounts.');
        abort_unless(in_array($amount, VisitCharges::CHOICES[$key][1] ?? [], true), 422);
        SettingsAuditor::put(auth()->user(), $key, (string) $amount);
        $this->saved = 'Saved. New bookings use it now; bookings already made keep their price.';
    }

    public function render()
    {
        return view('livewire.services.visit-charges-card', ['choices' => VisitCharges::CHOICES]);
    }
}
