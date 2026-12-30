<?php

namespace App\Support;

use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\HouseListing;
use App\Models\Provider;
use App\Models\VehicleListing;
use App\Services\Kyc\KycDocumentService;

/**
 * Do we ask a rental owner for documents? (Owner 2026-12-30: "in starting only we ask for documents then nobody will
 * add function halls & vehicles ... we can restrict later once completely live".) Someone who only rents out a
 * property, a hall or a vehicle is not asked, until the Super Admin turns on Rental Settings → "Ask owners for
 * documents", or a customer books their hall (then we hold money for them). Anyone who also has a shop, a hotel,
 * events or services is asked as before. The withdrawal rule for missing documents (KycWithdrawalPolicyService) is
 * separate and unchanged.
 */
final class RentalDocuments
{
    public const SETTING = 'rental.ask_documents';

    public static function askedOf(Provider $provider): bool
    {
        return ! self::rentalOnly($provider)
            || self::required($provider)
            || HallBooking::whereHas('hall', fn ($q) => $q->where('provider_id', $provider->id))->where('status', 'confirmed')->exists();
    }

    /** Why this owner cannot send a rental for checking yet, or null. Only while the switch is on for their area. */
    public static function stops(Provider $provider, array $scope): ?string
    {
        if ($provider->kyc_status === 'approved' || ! RentalSettings::on(self::SETTING, $scope)) {
            return null;
        }
        $provider->loadMissing('franchise');
        $missing = count(app(KycDocumentService::class)->missingRequiredForSubmission($provider, $provider->franchise?->country_id));

        return $missing > 0 ? 'Please upload your documents first. Open Home and tap "Upload documents".' : null;
    }

    private static function required(Provider $provider): bool
    {
        $provider->loadMissing('franchise');

        return RentalSettings::on(self::SETTING, array_filter([
            'zone_id' => $provider->zone_id, 'franchise_id' => $provider->franchise_id,
            'city_id' => $provider->franchise?->city_id, 'country_id' => $provider->franchise?->country_id,
        ]));
    }

    private static function rentalOnly(Provider $provider): bool
    {
        return empty($provider->skills)
            && collect([Hall::class, HouseListing::class, VehicleListing::class])->contains(fn ($m) => $m::where('provider_id', $provider->id)->exists())
            && ! $provider->stores()->exists()
            && ! \App\Models\Accommodation::where('provider_id', $provider->id)->exists()
            && ! \App\Models\EventOrganiser::where('provider_id', $provider->id)->exists();
    }
}
