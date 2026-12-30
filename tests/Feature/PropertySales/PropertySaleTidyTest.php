<?php

namespace Tests\Feature\PropertySales;

use App\Notifications\PropertySaleOwnerNotice;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale (owner 2026-12-12): the daily job takes down posts whose papers check is over a year old. */
class PropertySaleTidyTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openPropertySale();
    }

    public function test_tidy_switches_off_expired_checks(): void
    {
        Notification::fake();
        $old = $this->sale(null, ['check_expires_at' => now()->subHour()]);
        $good = $this->sale();
        $sold = $this->sale(null, ['check_expires_at' => now()->subHour(), 'sold_at' => now()->subDay()]);

        $this->artisan('homes:tidy')->expectsOutputToContain('1 property post(s)')->assertSuccessful();
        $this->artisan('homes:tidy')->assertSuccessful();

        $this->assertFalse($old->fresh()->is_active);
        $this->assertTrue($good->fresh()->isLive());
        $this->assertTrue($sold->fresh()->is_active, 'a sold page is left alone');
        Notification::assertSentToTimes($old->user, PropertySaleOwnerNotice::class, 1);
        Notification::assertNotSentTo($good->user, PropertySaleOwnerNotice::class);
        Notification::assertSentTo($old->user, PropertySaleOwnerNotice::class, fn ($n) => $n->eventKey() === 'property_sale.check_expired'
            && str_contains($n->toSms($old->user), 'over a year old') && $n->pushLink($old->user) === route('customer.property-sales'));
    }

    public function test_a_post_switched_off_by_the_tidy_comes_back_after_a_new_check(): void
    {
        $sale = $this->sale(null, ['check_expires_at' => now()->subHour()]);
        $this->artisan('homes:tidy')->assertSuccessful();
        $sale->fresh()->update(['status' => 'in_review']);
        $sale->documents()->create(['kind' => 'passbook', 'path' => 'property-sales/1/a.jpg']);

        $boss = $this->person('Boss');
        $boss->forceFill(['role' => 'super_admin'])->save();
        app(PropertySaleService::class)->verify($boss, $sale->fresh(), ['name_ok' => true, 'record_ok' => true], '');
        $this->assertTrue($sale->fresh()->isLive());
    }
}
