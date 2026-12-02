<?php

namespace App\Support\Partners;

use App\Models\User;

/**
 * The partner's own app frame (hotel, events, rentals, shop / restaurant, rider, service partner), never another
 * role's tabs. Shared by "Go live" and the partner How-to videos screen.
 */
final class PortalLayout
{
    public static function for(User $u): string
    {
        return match (true) {
            $u->holdsPartnerRole('hotel') && ! $u->holdsPartnerRole('service') => 'components.layouts.hotel',
            $u->holdsPartnerRole('events') && ! $u->holdsPartnerRole('service') && ! $u->holdsPartnerRole('commerce') => 'components.layouts.organiser',
            ($u->holdsPartnerRole('halls') || $u->holdsPartnerRole('homes') || $u->holdsPartnerRole('vehicles')) && ! $u->holdsPartnerRole('service') && ! $u->holdsPartnerRole('commerce') => 'components.layouts.venue',
            $u->holdsPartnerRole('commerce') && ! $u->holdsPartnerRole('service') => 'components.layouts.seller',
            $u->holdsPartnerRole('parcel') && ! $u->providerProfile()->exists() => 'components.layouts.rider',
            default => 'components.layouts.provider',
        };
    }
}
