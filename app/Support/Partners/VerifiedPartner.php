<?php

namespace App\Support\Partners;

use App\Models\Hall;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Model;

/**
 * The ✓ Verified badge on shops, restaurants, hotels, halls and service partners (owner 2026-12-30). It is earned, never
 * bought or typed: our team approved this person's KYC, approved the business, and both are switched on now. It goes by
 * itself the moment any of that changes.
 */
class VerifiedPartner
{
    public static function is(?Model $partner): bool
    {
        $provider = $partner instanceof Provider ? $partner : $partner?->provider;
        if (! $provider || $provider->kyc_status !== 'approved' || ! $provider->is_active || $provider->user?->status !== 'active') {
            return false;
        }

        return $partner instanceof Provider
            || ($partner->is_active && ($partner instanceof Hall ? $partner->status : $partner->approval_status) === 'approved');
    }
}
