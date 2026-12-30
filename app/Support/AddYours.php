<?php

namespace App\Support;

use App\Models\User;
use App\Support\PartnerPage\PartnerPageData;

/**
 * "+ Add your shop / restaurant / hotel / event" on the module pages (owner 2026-12-30: "no shop owner will go to the
 * partners page by himself"; the way in belongs where the owner is already looking). The same idea as RentOut for
 * rentals, and no second sign-up: it opens the one partner sign-up page with the kind already picked, without the short
 * form on /partners first (owner 2026-12-30: "we already have the sign-up form"). Someone who already has that business
 * goes to their own app; staff, who cannot join themselves, still see the partner page. No button while the module takes no partners (Admin → Modules, the
 * early sign-up switches, or a card hidden on the partner page).
 */
final class AddYours
{
    /** partner role => where a person who already has one goes */
    private const OWN_APP = [
        'commerce' => 'seller.dashboard',
        'food' => 'seller.dashboard',
        'hotel' => 'hotel.dashboard',
        'events' => 'organiser.events.create', // "Add your event" is a new event every time
        'parcel' => 'rider.dashboard',
        'service' => 'provider.dashboard',
    ];

    /** @return array{url:string, label:string}|null null = no button */
    public static function button(string $role, ?User $user = null): ?array
    {
        if (! isset(self::OWN_APP[$role])) {
            return null;
        }
        // A shop and a restaurant share one seller app and the one-per-account rule, so either one opens it.
        if ($user?->holdsPartnerRole($role === 'food' ? 'commerce' : $role)) {
            return [
                'url' => route(self::OWN_APP[$role]),
                'label' => SiteText::get($role === 'events' ? 'add.events' : 'add.open'),
            ];
        }
        $card = collect(PartnerPageData::roles())->firstWhere('code', $role);
        if (! ($card['hands_off'] ?? false)) {
            return null;
        }

        $url = $user === null || $user->canApplyAsPartner($role)
            ? route('provider.register', ['as' => $role])
            : route('customer.partners', ['role' => $role]).'#formCard';

        return ['url' => $url, 'label' => SiteText::get('add.'.$role)];
    }
}
