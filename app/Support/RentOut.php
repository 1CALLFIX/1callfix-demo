<?php

namespace App\Support;

use App\Models\User;
use App\Support\PartnerPage\PartnerPageData;

/**
 * "Rent out yours" on the rental pages (owner 2026-12-30: "rent a property, function hall, car: I am unable to find
 * anything"). Only points to what exists: an owner who already has a rental goes straight to the add form in the Rental
 * portal; anyone else goes to the one partner sign-up with the right card chosen. "Rent anything" keeps its own form.
 */
final class RentOut
{
    /** kind => [partner role, add form in the Rental portal] */
    private const KINDS = [
        RentalKinds::PROPERTIES => ['homes', 'venue.homes.create'],
        RentalKinds::HALLS => ['halls', 'venue.halls.create'],
        RentalKinds::VEHICLES => ['vehicles', 'venue.vehicles.create'],
    ];

    /** Where this visitor adds a rental of this kind; null while that kind takes no sign-ups. */
    public static function url(string $kind, ?User $user = null): ?string
    {
        if ($kind === RentalKinds::ITEMS) {
            return route('customer.rent-items.create');
        }
        if (! isset(self::KINDS[$kind])) {
            return null;
        }
        [$role, $form] = self::KINDS[$kind];
        if ($user && collect(self::KINDS)->contains(fn ($k) => $user->holdsPartnerRole($k[0]))) {
            return route($form);
        }
        $open = collect(PartnerPageData::roles())->firstWhere('code', $role)['hands_off'] ?? false;

        return $open ? route('customer.partners', ['role' => $role]).'#formCard' : null;
    }
}
