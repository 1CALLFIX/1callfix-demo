<?php

namespace App\Actions;

use App\Exceptions\AccountAlreadyExistsException;
use App\Models\Provider;
use App\Models\User;
use App\Models\Zone;
use App\Services\ActivityLogger;
use App\Support\FillIn;
use App\Support\Modules;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Staff add a partner who sent their details on WhatsApp (owner 2026-12-25). The same sign-up actions as the partner
 * page, so the business waits for documents and approval as always. Two differences: no password is made (the owner
 * signs in with a code on their own mobile), and the number is NOT marked as proven until they do.
 */
class AddPartnerForThemAction
{
    /**
     * @param  array{kind: string, owner: string, phone: string, business: string, address: string, lat: ?float, lng: ?float, shop_type?: ?string, hotel_type?: ?string, skills?: int[]}  $d
     * @return array{provider: Provider, business: ?Model}
     *
     * @throws AccountAlreadyExistsException
     */
    public function execute(User $staff, Zone $zone, array $d): array
    {
        return DB::transaction(function () use ($staff, $zone, $d) {
            $phone = PhoneNumber::national($d['phone']);
            $existing = User::withTrashed()->where('phone', $phone)->lockForUpdate()->first();
            if ($existing?->trashed() || ($existing && (! $existing->canApplyAsPartner($d['kind']) || $existing->roleAssignments()->exists()))) {
                throw new AccountAlreadyExistsException('mobile number');
            }
            $provenAt = $existing?->phone_verified_at;
            $common = ['zone' => $zone, 'existing' => $existing, 'registration' => ['address' => $d['address'], 'lat' => $d['lat'], 'lng' => $d['lng']],
                'name' => $d['owner'], 'nationalPhone' => $phone];

            $business = match ($d['kind']) {
                'commerce' => app(RegisterSellerAction::class)->execute(...$common, storeName: $d['business']),
                'food' => app(RegisterSellerAction::class)->execute(...$common, storeName: $d['business'], module: Modules::FOOD),
                'hotel' => app(RegisterHotelAction::class)->execute(...$common, hotelName: $d['business'], typeSlug: (string) ($d['hotel_type'] ?? '')),
                'halls' => app(RegisterHallAction::class)->execute(...$common, hallName: $d['business']),
                'homes' => app(RegisterHomeOwnerAction::class)->execute(...$common),
                'vehicles' => app(RegisterVehicleOwnerAction::class)->execute(...$common),
                'events' => app(RegisterOrganiserAction::class)->execute(...$common, organiserName: $d['business']),
                'service' => null,
            };
            if ($d['kind'] === 'commerce' && filled($d['shop_type'] ?? null)) {
                $business->update(['shop_type' => $d['shop_type']]);
            }
            $actions = app(RegisterProviderAction::class);
            $provider = $business?->provider ?? ($existing
                ? $actions->forExistingCustomer($existing, $zone->franchise_id, $zone->id, $common['registration'], $d['skills'] ?? [])
                : $actions->execute(name: $d['owner'], phone: $phone, franchiseId: $zone->franchise_id, zoneId: $zone->id,
                    registration: $common['registration'], skills: $d['skills'] ?? []));
            // Nobody has shown this number is theirs yet; their own first sign-in with a code does.
            $provider->user()->update(['phone_verified_at' => $provenAt]);
            ActivityLogger::logModel($staff, $business ?? $provider, 'Partner added by the team from details they shared', ['kind' => FillIn::KINDS[$d['kind']][0], 'they_asked' => true]);

            return ['provider' => $provider->fresh('user'), 'business' => $business];
        });
    }
}
