<?php

namespace Tests\Feature\ProviderWeb;

use App\Jobs\ServiceMatchingJob;
use App\Livewire\Provider\Dashboard;
use App\Livewire\Providers\Availability;
use App\Livewire\Providers\Index;
use App\Models\Provider;
use App\Models\Setting;
use App\Notifications\ProviderJobOfferNotification;
use App\Notifications\ProviderWakeUpNotification;
use App\Services\DispatchService;
use App\Services\Providers\JobReach;
use App\Services\Providers\OfflineWakeUp;
use App\Support\PushApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-31: "service providers going offline even though they just press home button". The page can only send
 * the location while the app is on screen, so four hours after Home was pressed the partner was switched off and got
 * no more offers, although job alerts ring on a closed app. A partner whose phone can ring now stays online and keeps
 * getting offers until they switch off (or have not opened the app for provider.closed_app_online_days).
 */
class StayOnlineWithAppClosedTest extends TestCase
{
    use BookingFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Queue::fake();
        Setting::set('notifications.channels', 'mail,push');
        Setting::set(OfflineWakeUp::QUIET_FROM, '00:00');
        Setting::set(OfflineWakeUp::QUIET_UNTIL, '00:00');
    }

    /** An online partner who could take the searching job; the app was last on screen $closedFor ago. */
    private function partner(\DateTimeInterface $lastLocation, ?string $alertsOn = 'partner'): array
    {
        $s = $this->makeBookingScenario('searching_provider');
        $s['provider']->update([
            'skills' => [$s['category']->id], 'current_lat' => 1.001, 'current_lng' => 1.001,
            'location_updated_at' => $lastLocation, 'is_online' => true,
        ]);
        if ($alertsOn !== null) {
            PushApp::register($s['provider']->user, $alertsOn, 'phone-'.$s['provider']->id);
        }
        $s['provider'] = $s['provider']->fresh();

        return $s;
    }

    private function sweep(): void
    {
        $this->artisan('providers:expire-stale-online')->assertSuccessful();
    }

    private function isOnline(array $s): bool
    {
        return (bool) $s['provider']->fresh()->is_online;
    }

    /** The batch search, the accept check and the wake-up list must always agree. */
    private function assertGetsOffers(bool $expected, array $s): void
    {
        $dispatch = app(DispatchService::class);
        $id = $s['provider']->id;
        $this->assertSame($expected, $dispatch->findCandidates($s['booking'], 5)->pluck('provider.id')->contains($id), 'findCandidates');
        $this->assertSame($expected, $dispatch->providerEligibleForBooking($s['provider']->fresh(), $s['booking']), 'providerEligibleForBooking');
        $this->assertSame(! $expected, $dispatch->findWakeUpCandidates($s['booking'])->pluck('provider.id')->contains($id), 'findWakeUpCandidates');
    }

    public function test_pressing_home_keeps_the_partner_online_and_the_job_rings_on_the_phone(): void
    {
        $s = $this->partner(now()->subHours(9));

        $this->sweep();

        $this->assertTrue($this->isOnline($s));
        $this->assertGetsOffers(true, $s);

        (new ServiceMatchingJob($s['booking']->id, 1))->handle(app(DispatchService::class));
        Notification::assertSentTo($s['provider']->user, ProviderJobOfferNotification::class);
        Notification::assertNotSentTo($s['provider']->user, ProviderWakeUpNotification::class);
    }

    public function test_alerts_allowed_in_a_phone_browser_count_too(): void
    {
        $s = $this->partner(now()->subHours(9), null);
        $s['provider']->user->forceFill(['fcm_token' => 'browser-token'])->save();

        $this->sweep();

        $this->assertTrue($this->isOnline($s));
        $this->assertGetsOffers(true, $s);
    }

    public function test_a_phone_that_cannot_ring_still_goes_offline(): void
    {
        $noAlerts = $this->partner(now()->subHours(9), null);
        $riderAppOnly = $this->partner(now()->subHours(9), 'rider'); // a service job never rings on the Rider app

        $this->assertGetsOffers(false, $noAlerts);
        $this->assertGetsOffers(false, $riderAppOnly);

        $this->sweep();

        $this->assertFalse($this->isOnline($noAlerts));
        $this->assertFalse($this->isOnline($riderAppOnly));
    }

    public function test_removing_the_app_ends_it(): void
    {
        $s = $this->partner(now()->subHours(9));
        PushApp::forget('phone-'.$s['provider']->id); // what a failed push does once the app is uninstalled

        $this->assertGetsOffers(false, $s);
        $this->sweep();
        $this->assertFalse($this->isOnline($s));
    }

    public function test_an_app_not_opened_for_the_whole_limit_goes_offline(): void
    {
        $inside = $this->partner(now()->subDays(7)->addHour());
        $outside = $this->partner(now()->subDays(7)->subHour());

        $this->assertGetsOffers(true, $inside);
        $this->assertGetsOffers(false, $outside);

        $this->sweep();

        $this->assertTrue($this->isOnline($inside));
        $this->assertFalse($this->isOnline($outside));
    }

    public function test_zero_days_is_the_old_rule(): void
    {
        Setting::set(JobReach::CLOSED_APP_DAYS, '0');
        $s = $this->partner(now()->subHours(9));

        $this->assertGetsOffers(false, $s);
        $this->sweep();
        $this->assertFalse($this->isOnline($s));
    }

    public function test_the_partner_who_switches_off_stays_off(): void
    {
        $s = $this->partner(now()->subHours(9));
        Livewire::actingAs($s['provider']->user)->test(Dashboard::class)->call('goOffline');

        $this->assertFalse($this->isOnline($s));
        $this->assertGetsOffers(false, $s);
    }

    public function test_signing_out_switches_the_partner_off(): void
    {
        $s = $this->partner(now());
        $this->actingAs($s['provider']->user)->post(route('provider.logout'))->assertRedirect();

        $this->assertGuest();
        $this->assertFalse($this->isOnline($s));
    }

    public function test_the_partner_home_says_the_truth_about_a_closed_app(): void
    {
        $ok = $this->partner(now()->subHours(9));
        Livewire::actingAs($ok['provider']->user)->test(Dashboard::class)
            ->assertSee("You're eligible for dispatch", false)
            ->assertDontSee("Your location hasn't updated", false)
            ->assertDontSee('Job alerts are off');

        // Alerts off: a warning (they still get jobs while the app is open), with what to do.
        $silent = $this->partner(now(), null);
        Livewire::actingAs($silent['provider']->user)->test(Dashboard::class)
            ->assertSee("You're eligible for dispatch", false)
            ->assertSee('Job alerts are off');
    }

    public function test_the_admin_list_shows_a_closed_app_partner_as_taking_jobs(): void
    {
        $this->actingAs($this->makeSuperAdmin());

        $this->partner(now()->subHours(9));
        Livewire::test(Index::class)->set('statusFilter', 'approved')->assertSeeHtml('data-presence="taking-jobs"');

        Provider::query()->delete();
        $this->partner(now()->subHours(9), null);
        Livewire::test(Index::class)->set('statusFilter', 'approved')->assertSeeHtml('data-presence="no-location"');
    }

    public function test_super_admin_sets_the_days(): void
    {
        $this->actingAs($this->makeSuperAdmin());

        Livewire::test(Availability::class)
            ->assertSet('closedAppDays', '7')
            ->set('closedAppDays', '14')->call('saveSettings')->assertHasNoErrors();
        $this->assertSame(14, JobReach::closedAppDays());

        Livewire::test(Availability::class)->set('closedAppDays', '31')->call('saveSettings')->assertHasErrors('closedAppDays');
    }
}
