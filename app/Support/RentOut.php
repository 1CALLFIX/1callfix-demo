<?php

namespace App\Support;

use App\Actions\RegisterHallAction;
use App\Actions\RegisterHomeOwnerAction;
use App\Actions\RegisterVehicleOwnerAction;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Collection;

/**
 * "Rent out yours" on the rental pages (owner 2026-12-30: "rent a property, function hall, car: I am unable to find
 * anything"). An owner who already has a rental goes straight to the add form in the Rental portal; anyone else taps
 * their area once (Account\RentOutStart) and lands in the same form: no documents, no long joining form. The team
 * still checks every rental before customers see it. "Rent anything" keeps its own form.
 */
final class RentOut
{
    /** kind => [partner role, add form, edit form] */
    private const KINDS = [
        RentalKinds::PROPERTIES => ['homes', 'venue.homes.create', 'venue.homes.edit'],
        RentalKinds::HALLS => ['halls', 'venue.halls.create', 'venue.halls.edit'],
        RentalKinds::VEHICLES => ['vehicles', 'venue.vehicles.create', 'venue.vehicles.edit'],
    ];

    /** Where this visitor adds a rental of this kind; null while no area takes that kind. */
    public static function url(string $kind, ?User $user = null): ?string
    {
        if ($kind === RentalKinds::ITEMS) {
            return route('customer.rent-items.create');
        }
        if (! isset(self::KINDS[$kind])) {
            return null;
        }

        return self::form($kind, $user) ?? (self::zones($kind)->isNotEmpty() ? route('customer.rent-out.start', $kind) : null);
    }

    /** The add form, for someone who can already open the Rental portal. */
    public static function form(string $kind, ?User $user): ?string
    {
        return $user && collect(self::KINDS)->contains(fn ($k) => $user->holdsPartnerRole($k[0])) ? route(self::KINDS[$kind][1]) : null;
    }

    /** Areas where customers can rent this kind. @return Collection<int, Zone> */
    public static function zones(string $kind): Collection
    {
        return Zone::query()->with('franchise')->where('is_active', true)
            ->whereHas('franchise', fn ($q) => $q->where('status', 'active'))->orderBy('name')->get()
            ->filter(fn (Zone $z) => RentalKinds::active($kind, array_filter([
                'zone_id' => $z->id, 'franchise_id' => $z->franchise_id,
                'city_id' => $z->franchise?->city_id, 'country_id' => $z->franchise?->country_id,
            ])))->values();
    }

    /** Null when this person may start, else a plain reason. */
    public static function cannotStartReason(string $kind, User $user): ?string
    {
        return match (true) {
            blank($user->phone) || $user->phone_verified_at === null => 'Please verify your mobile number first. It keeps everyone safe.',
            ! $user->canApplyAsPartner(self::KINDS[$kind][0]) => 'This account cannot add rentals. Please sign in with your own customer account.',
            default => null,
        };
    }

    /** Makes the owner's first draft in this area and returns its form. */
    public static function start(string $kind, User $user, Zone $zone, string $hallName = ''): string
    {
        $draft = match ($kind) {
            RentalKinds::HALLS => app(RegisterHallAction::class)->execute($zone, $hallName, $user, []),
            RentalKinds::VEHICLES => app(RegisterVehicleOwnerAction::class)->execute($zone, $user, []),
            RentalKinds::PROPERTIES => app(RegisterHomeOwnerAction::class)->execute($zone, $user, []),
        };

        return route(self::KINDS[$kind][2], $draft->id);
    }
}
