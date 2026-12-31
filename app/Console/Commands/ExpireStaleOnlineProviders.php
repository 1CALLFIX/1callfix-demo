<?php

namespace App\Console\Commands;

use App\Models\Provider;
use App\Services\Providers\JobReach;
use Illuminate\Console\Command;

/**
 * Switches off the partners a job can no longer reach, by the same rule dispatch
 * uses (App\Services\Providers\JobReach), so admin lists and the partner's own
 * header never claim they are available when no offer would reach them.
 *
 * Closing the app or pressing Home does not switch a partner off (owner
 * 2026-12-31): their phone still rings for jobs. Only a phone that cannot ring
 * (job alerts off, app removed) goes off after
 * `provider.location_stale_after_minutes`, and an app not opened for
 * `provider.closed_app_online_days`. Offline is written directly (no
 * coordinates touched); the partner simply taps "Go online" to return.
 */
class ExpireStaleOnlineProviders extends Command
{
    protected $signature = 'providers:expire-stale-online';

    protected $description = 'Sets providers offline whom a job can no longer reach (app closed and the phone cannot ring, or not opened for days)';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(\App\Services\Providers\ShiftSchedule::staleMinutes());

        // Owner 2026-11-09: never switched off on the way to a job or while working on it.
        $onAJob = \App\Models\Booking::whereIn('status', ['provider_en_route', 'in_progress'])->whereNotNull('provider_id')->pluck('provider_id');

        $count = Provider::query()
            ->where('is_online', true)
            ->whereNotIn('id', $onAJob)
            ->where(function ($q) use ($cutoff) {
                $q->where(fn ($q) => $q->whereNotNull('location_updated_at')->whereNot(fn ($q) => JobReach::scope($q)))
                    ->orWhere(function ($q) use ($cutoff) {
                        $q->whereNull('location_updated_at')->where('updated_at', '<', $cutoff);
                    });
            })
            ->update(['is_online' => false]);

        // Shifts required: anyone still online outside every chosen shift (past the admin's grace) goes offline too.
        $outOfShift = 0;
        if (\App\Services\Providers\ShiftSchedule::mode() === 'required') {
            $schedule = app(\App\Services\Providers\ShiftSchedule::class);
            $grace = \App\Services\Providers\ShiftSchedule::graceMinutes();

            Provider::query()->where('is_online', true)->whereNotIn('id', $onAJob)->with('franchise.country')->get()
                ->each(function (Provider $provider) use ($schedule, $grace, &$outOfShift) {
                    if (! $schedule->isWithinShift($provider, now(), $grace)) {
                        $provider->forceFill(['is_online' => false])->save();
                        $outOfShift++;
                    }
                });
        }

        $this->info("Set {$count} stale provider(s) offline" . ($outOfShift ? " and {$outOfShift} outside their shift." : '.'));

        return self::SUCCESS;
    }
}
