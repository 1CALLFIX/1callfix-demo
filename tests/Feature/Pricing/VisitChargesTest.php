<?php

namespace Tests\Feature\Pricing;

use App\Actions\CreateBookingAction;
use App\Livewire\Customer\Booking\Wizard;
use App\Livewire\Customer\Cart\Index as CartIndex;
use App\Livewire\Customer\Checkout;
use App\Livewire\Services\VisitChargesCard;
use App\Models\Booking;
use App\Models\BookingBundle;
use App\Models\Coupon;
use App\Models\CouponTarget;
use App\Models\Setting;
use App\Services\Customer\ServiceCartService;
use App\Services\VisitCharges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Feature\CustomerWeb\Support\CatalogFixtures;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/** Owner 2026-12-30: ₹199 minimum bill per visit; +₹50 for 5-10 km, +₹100 above 10 km, shown before booking. */
class VisitChargesTest extends TestCase
{
    use BookingFixtureHelpers;
    use CatalogFixtures;
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $category = $this->makeCategory(['module' => 'service']);
        $customer = $this->makeCustomer();
        $this->w = [
            'franchise' => $franchise, 'zone' => $zone, 'category' => $category, 'customer' => $customer,
            'address' => $this->makeAddress($customer, $franchise, $zone), // 1.0, 1.0
            'tap' => $this->makeService($category, ['name' => 'Tap Repair', 'base_price' => 149]),
            'switch' => $this->makeService($category, ['name' => 'Switch Repair', 'base_price' => 149]),
            'ac' => $this->makeService($category, ['name' => 'AC Service', 'base_price' => 500]),
            'provider' => $this->makeProviderIn($franchise, $zone),
        ];
        Setting::set('payment.cash_enabled', '1');
        Setting::set('payment.online_enabled', '1');
        Setting::set(VisitCharges::MINIMUM, '199');
        Setting::set(VisitCharges::MID, '50');
        Setting::set(VisitCharges::FAR, '100');
        $this->partnerAt(1);
    }

    /** One degree of latitude is about 111.2 km. */
    private function partnerAt(float $km): void
    {
        $this->w['provider']->forceFill(['skills' => [$this->w['category']->id], 'current_lat' => 1 + $km / 111.195, 'current_lng' => 1.0])->save();
    }

    private function book(string $service, array $extra = []): Booking
    {
        return app(CreateBookingAction::class)->execute($extra + [
            'customer_id' => $this->w['customer']->id, 'service_id' => $this->w[$service]->id, 'address_id' => $this->w['address']->id,
            'franchise_id' => $this->w['franchise']->id, 'zone_id' => $this->w['zone']->id, 'payment_method' => 'cash',
        ])->fresh();
    }

    private function coupon(): void
    {
        Setting::set('coupons.enabled', '1');
        Setting::set('coupons.unpaid_hold_minutes', '30');
        $coupon = Coupon::create(['code' => 'HALF', 'name' => 'Half', 'status' => 'active', 'is_active' => true, 'module' => 'service',
            'discount_type' => 'percent', 'value' => 50, 'min_order_value' => 0, 'per_user_limit' => 5]);
        CouponTarget::create(['coupon_id' => $coupon->id, 'target_type' => 'global', 'operator' => 'include']);
    }

    public function test_a_small_job_is_billed_at_the_minimum_and_a_bigger_one_is_untouched(): void
    {
        $small = $this->book('tap');
        $this->assertEquals([199, 50, 149], [(float) $small->price_quoted, (float) $small->minimum_topup, $small->servicePrice()]);
        $this->assertEquals([500, 0, 0], [(float) ($b = $this->book('ac'))->price_quoted, (float) $b->minimum_topup, (float) $b->distance_charge]);
    }

    public function test_distance_bands(): void
    {
        foreach ([[4.9, 500], [5.5, 550], [9.9, 550], [10.5, 600]] as [$km, $price]) {
            $this->partnerAt($km);
            $this->assertEquals($price, (float) $this->book('ac')->price_quoted, "$km km");
        }
    }

    public function test_nearest_real_partner_of_that_trade_counts_and_none_known_is_free(): void
    {
        $this->partnerAt(8);
        $near = $this->makeProviderIn($this->w['franchise'], $this->w['zone']);
        $near->forceFill(['skills' => [999], 'current_lat' => 1.0, 'current_lng' => 1.0])->save();
        $this->assertEquals(50, (float) $this->book('ac')->distance_charge, 'another trade does not count');

        $near->forceFill(['skills' => [$this->w['category']->id]])->save();
        $near->user->forceFill(['email' => 'demo@1callfix.test'])->save();
        $this->assertEquals(50, (float) $this->book('ac')->distance_charge, 'a test login does not count');

        $near->user->forceFill(['email' => null])->save();
        $this->assertEquals(0, (float) $this->book('ac')->distance_charge);

        \App\Models\Provider::query()->update(['current_lat' => null]);
        $this->assertEquals(0, (float) $this->book('ac')->distance_charge);
    }

    public function test_off_by_default_and_a_phone_price_is_final(): void
    {
        $this->partnerAt(8);
        $this->assertEquals(120, (float) $this->book('tap', ['price_quoted' => 120])->price_quoted);
        Setting::query()->where('key', 'like', 'service.%')->delete();
        cache()->flush();
        $this->assertEquals(149, (float) $this->book('tap')->price_quoted);
    }

    public function test_a_coupon_never_reduces_the_charges_and_the_charges_never_take_the_coupon_back(): void
    {
        $this->coupon();
        $this->partnerAt(8);
        $b = $this->book('tap', ['payment_method' => 'online', 'coupon_code' => 'HALF']);
        $this->assertEquals(74.5, (float) $b->coupon_discount_amount); // half of 149 only
        $this->assertEquals(249, (float) $b->price_quoted);
        $this->assertEquals(174.5, $b->amountPayable());
    }

    public function test_a_flash_offer_is_not_taken_back_by_the_minimum(): void
    {
        $this->makeFlashSale([$this->w['tap']], ['discount_type' => 'percent', 'discount_value' => 20]);
        $b = $this->book('tap', ['payment_method' => 'online']);
        $this->assertEquals(50, (float) $b->minimum_topup);
        $this->assertEquals(169.2, (float) $b->price_quoted); // 119.20 + 50
    }

    private function checkout(array $services): BookingBundle
    {
        foreach ($services as $s) {
            app(ServiceCartService::class)->add($this->w['customer'], $this->w[$s]);
        }
        Livewire::actingAs($this->w['customer'])->test(Checkout::class)->set('addressId', $this->w['address']->id)
            ->set('paymentMethod', 'online')->call('place');

        return BookingBundle::latest('id')->firstOrFail();
    }

    public function test_one_visit_pays_once_and_two_small_jobs_reach_the_minimum(): void
    {
        $this->partnerAt(8);
        $bundle = $this->checkout(['tap', 'switch']); // 298 is over the minimum
        $this->assertEquals(348, (float) $bundle->total_price_quoted);
        $this->assertEquals(348, (float) $bundle->children()->sum('price_quoted'));
        $this->assertEquals([0, 50], [(float) $bundle->children()->sum('minimum_topup'), (float) $bundle->children()->sum('distance_charge')]);
        $this->get(route('customer.bundles.show', $bundle))->assertOk()->assertSee('Distance charge')->assertSee('348.00');
    }

    public function test_one_small_job_in_the_cart_is_topped_up(): void
    {
        app(ServiceCartService::class)->add($this->w['customer'], $this->w['tap']);
        Livewire::actingAs($this->w['customer'])->test(CartIndex::class)->assertSee('Small-job minimum')->assertSee('199.00')->assertSee('Add one more job');
        app(ServiceCartService::class)->clear($this->w['customer']);
        $this->assertEquals(199, (float) $this->checkout(['tap'])->total_price_quoted);
    }

    public function test_the_customer_sees_it_first_and_never_pays_more_distance_than_shown(): void
    {
        $screen = Livewire::actingAs($this->w['customer'])->test(Wizard::class, ['service' => $this->w['tap']])
            ->set('addressId', $this->w['address']->id)->assertSee('Small-job minimum')->assertSee('199.00')->assertDontSee('Distance charge');
        $this->partnerAt(12); // the partner drove away while the customer was reading
        $screen->call('next')->call('next')->call('next');
        $screen->assertSee('Distance charge')->assertSee('299.00');
        $this->partnerAt(8);
        $screen->set('paymentMethod', 'cash')->assertSee('249.00');
        $this->partnerAt(12);
        $screen->call('placeBooking');
        $booking = Booking::latest('id')->firstOrFail();
        $this->assertEquals(249, (float) $booking->price_quoted);
        $this->get(route('customer.orders.show', $booking))->assertOk()->assertSee('Small-job minimum')->assertSee('Distance charge')->assertSee('149.00');
    }

    public function test_the_shown_amount_cannot_be_changed_from_the_browser(): void
    {
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->w['customer'])->test(Wizard::class, ['service' => $this->w['tap']])->set('distanceShown', 0);
    }

    public function test_only_super_admin_changes_the_amounts_by_tapping(): void
    {
        $admin = $this->makeCustomer();
        $admin->forceFill(['role' => 'super_admin'])->save();
        Livewire::actingAs($admin)->test(VisitChargesCard::class)->assertSee('Small jobs and far places')->assertSet('minimum', '199')->set('minimum', '249')->call('saveMinimum')->assertSee('Saved')->call('choose', VisitCharges::MID, 70);
        $this->assertEquals(70, VisitCharges::amount(VisitCharges::MID));
        $this->assertEquals(249, VisitCharges::amount(VisitCharges::MINIMUM));
        Livewire::actingAs($admin)->test(VisitChargesCard::class)->set('minimum', '5000')->call('saveMinimum')->assertHasErrors('minimum');
        Livewire::actingAs($admin)->test(VisitChargesCard::class)->call('choose', VisitCharges::MID, 5000)->assertStatus(422);
        $this->assertEquals(249, VisitCharges::amount(VisitCharges::MINIMUM));
        Livewire::actingAs($admin)->test(VisitChargesCard::class)->set('minimum', '')->call('saveMinimum');
        $this->assertEquals(0, VisitCharges::amount(VisitCharges::MINIMUM));
        Livewire::actingAs($admin)->test(VisitChargesCard::class)->call('choose', 'payment.cash_enabled', 0)->assertStatus(422);
        Livewire::actingAs($this->w['customer'])->test(VisitChargesCard::class)->assertDontSee('Small jobs')->call('choose', VisitCharges::MID, 0)->assertForbidden();
        Livewire::actingAs($this->w['customer'])->test(VisitChargesCard::class)->call('saveMinimum')->assertForbidden();
    }
}
