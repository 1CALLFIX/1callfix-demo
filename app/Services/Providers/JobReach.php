<?php

namespace App\Services\Providers;

use App\Models\Provider;
use App\Models\Setting;
use App\Support\PushApp;
use Illuminate\Database\Eloquent\Builder;

/**
 * Can a "book now" job reach this online partner right now? The ONE rule behind job offers (DispatchService), the
 * auto-offline sweep (providers:expire-stale-online), the partner's "Will you get jobs?" panel and the admin badge.
 *
 * The page can only send the location while the app is on screen. Pressing Home stops it, so partners were switched
 * off provider.location_stale_after_minutes later although job alerts ring on a closed app (owner 2026-12-31:
 * "service providers going offline even though they just press home button"). So, reachable =
 *   - the location is fresh (the app is open, or was until a moment ago), or
 *   - the app is closed but this phone can ring for a service job, and the app was open in the last
 *     provider.closed_app_online_days days (0 = only a fresh location counts). The last known location is used.
 *
 * An uninstalled app stops counting by itself: FCM reports the token dead and PushApp::forget() removes it.
 */
class JobReach
{
    public const CLOSED_APP_DAYS = 'provider.closed_app_online_days';

    public static function closedAppDays(): int
    {
        return max(0, min(30, (int) Setting::get(self::CLOSED_APP_DAYS, 7)));
    }

    public static function reachable(Provider $provider): bool
    {
        $at = $provider->location_updated_at;
        if ($at === null) {
            return false;
        }

        return $at->greaterThan(now()->subMinutes(ShiftSchedule::staleMinutes()))
            || ($at->greaterThan(now()->subDays(self::closedAppDays())) && self::phoneRings($provider));
    }

    /** The same rule for a providers query. */
    public static function scope(Builder $providers): Builder
    {
        return $providers->whereNotNull('location_updated_at')->where(fn (Builder $q) => $q
            ->where('location_updated_at', '>', now()->subMinutes(ShiftSchedule::staleMinutes()))
            ->orWhere(fn (Builder $q) => $q
                ->where('location_updated_at', '>', now()->subDays(self::closedAppDays()))
                ->whereHas('user', fn (Builder $user) => PushApp::whereRings($user, 'partner'))));
    }

    /** Are job alerts on, so an offer rings on this partner's phone with the app closed? */
    public static function phoneRings(Provider $provider): bool
    {
        return $provider->user !== null && PushApp::rings($provider->user, 'partner');
    }
}
