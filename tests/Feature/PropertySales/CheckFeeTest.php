<?php

namespace Tests\Feature\PropertySales;

use App\Contracts\PaymentGateway;
use App\Models\ListingFee;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\User;
use App\Services\Homes\ListingFeeService;
use App\Services\PropertySales\CheckFeeService;
use App\Services\PropertySales\PropertySaleService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/**
 * Property for sale (owner 2026-12-12): the papers check fee. A charge, not a benefit: the full amount, online through
 * the HQ gateway (activated once by the webhook, for the exact amount) or one wallet debit; resending is free.
 */
class CheckFeeTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    private CheckFeeService $fees;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openPropertySale();
        $mock = Mockery::mock(PaymentGateway::class);
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('identifier')->andReturn('razorpay');
        $mock->shouldReceive('createRawOrder')->andReturnUsing(fn ($amount) => [
            'razorpay_order_id' => 'order_'.(++$this->orders), 'amount' => (int) round($amount * 100), 'currency' => 'INR', 'key_id' => 'rzp_test',
        ]);
        $this->app->instance(PaymentGateway::class, $mock);
        $this->fees = app(CheckFeeService::class);
    }

    private function draft(User $poster, array $extra = [], bool $papers = true): PropertySale
    {
        $agent = ($extra['posted_by'] ?? '') === 'agent' ? ['owner_name' => 'Lakshmi', 'owner_phone' => '9000011111'] : [];
        [$sale] = app(PropertySaleService::class)->save($poster, null, $this->saleFields($extra + $agent));
        if ($papers) {
            $sale->documents()->create(['kind' => 'passbook', 'path' => 'property-sales/x.jpg']);
        }

        return $sale->fresh();
    }

    private function fund(User $u, int $rupees): void
    {
        app(WalletService::class)->credit($u, (float) $rupees, 'test top-up', 'test:ps:'.Str::random(6));
    }

    private function refuses(string $message, callable $action): void
    {
        try {
            $action();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Expected: {$message}");
    }

    public function test_owner_pays_launch_price_and_goes_to_check(): void
    {
        $owner = $this->person();
        $this->fund($owner, 500);
        $sale = $this->draft($owner);
        $this->assertSame(199, CheckFeeService::price($sale));
        $this->assertSame(299, CheckFeeService::normalPrice($sale));

        $fee = $this->fees->payFromWallet($owner, $sale);

        $this->assertSame('paid', $fee->status);
        $this->assertSame(['property_sale', 'check', 'wallet'], [$fee->listing_type, $fee->kind, $fee->method]);
        $this->assertEquals(199, $fee->amount);
        $this->assertEquals(99.50, $fee->franchise_share);
        $this->assertSame($this->franchise->id, $fee->franchise_id);
        $this->assertSame('in_review', $sale->fresh()->status);
        $this->assertNotNull($sale->fresh()->submitted_at);
        $this->assertEquals(301, app(WalletService::class)->balance($owner));
    }

    public function test_agent_pays_agent_price(): void
    {
        $agent = $this->person();
        $this->fund($agent, 600);
        $sale = $this->draft($agent, ['posted_by' => 'agent']);

        $this->assertNull(CheckFeeService::normalPrice($sale));
        $this->assertEquals(499, $this->fees->payFromWallet($agent, $sale)->amount);
    }

    public function test_free_check_when_fee_is_zero(): void
    {
        Setting::set('propsale.owner_check_fee', '0');
        $owner = $this->person();
        $sale = $this->draft($owner);

        $this->assertSame('in_review', $this->fees->submit($owner, $sale)->status);
        $this->assertSame(0, ListingFee::count());
    }

    public function test_sending_without_paying_is_refused(): void
    {
        $owner = $this->person();
        $sale = $this->draft($owner);

        $this->refuses('pay for the papers check', fn () => $this->fees->submit($owner, $sale));
        $this->refuses('wallet has less', fn () => $this->fees->payFromWallet($owner, $sale));
        $this->refuses('not your post', fn () => $this->fees->payFromWallet($this->person(), $sale));
        $this->assertSame('draft', $sale->fresh()->status);
    }

    public function test_webhook_activates_once_for_exact_amount(): void
    {
        $owner = $this->person();
        $sale = $this->draft($owner);
        $order = $this->fees->startOnline($owner, $sale);
        $this->assertSame('draft', $sale->fresh()->status, 'not before the money arrives');
        $engine = app(ListingFeeService::class);

        $this->assertSame('amount_mismatch', $engine->handleCaptured($order['razorpay_order_id'], 'pay_1', 100)['outcome']);
        $this->assertSame('draft', $sale->fresh()->status);

        $this->assertSame('captured', $engine->handleCaptured($order['razorpay_order_id'], 'pay_1', 19900)['outcome']);
        $this->assertSame('in_review', $sale->fresh()->status);

        $sale->update(['status' => 'approved']);
        $this->assertSame('already_processed', $engine->handleCaptured($order['razorpay_order_id'], 'pay_1', 19900)['outcome']);
        $this->assertSame('approved', $sale->fresh()->status);
    }

    /** Review Focus 4. */
    public function test_second_payment_refused(): void
    {
        $owner = $this->person();
        $this->fund($owner, 1000);
        $paid = $this->draft($owner);
        $this->fees->payFromWallet($owner, $paid);
        $paid->update(['status' => 'rejected']);
        $this->refuses('already paid for its check', fn () => $this->fees->payFromWallet($owner, $paid->fresh()));
        $this->refuses('already paid for its check', fn () => $this->fees->startOnline($owner, $paid->fresh()));

        // Two taps on "Pay online" open the same order, so it can only be paid once...
        $sale = $this->draft($owner);
        $first = $this->fees->startOnline($owner, $sale);
        $this->travel(5)->minutes();
        $this->assertSame($first, $this->fees->startOnline($owner, $sale->fresh()));
        $this->assertSame(1, ListingFee::where('listing_id', $sale->id)->count());

        // ...and the wallet waits a few minutes in case that payment is on its way.
        $this->refuses('online payment was just started', fn () => $this->fees->payFromWallet($owner, $sale->fresh()));
        $this->travel(11)->minutes();
        $this->assertSame('paid', $this->fees->payFromWallet($owner, $sale->fresh())->status);
        $this->assertEquals(1000 - 398, app(WalletService::class)->balance($owner));
    }

    public function test_a_late_online_payment_after_the_wallet_one_changes_nothing(): void
    {
        $owner = $this->person();
        $this->fund($owner, 500);
        $sale = $this->draft($owner);
        $order = $this->fees->startOnline($owner, $sale);
        $this->travel(11)->minutes();
        $this->fees->payFromWallet($owner, $sale->fresh());
        $sale->refresh()->update(['status' => 'rejected']);

        app(ListingFeeService::class)->handleCaptured($order['razorpay_order_id'], 'pay_9', 19900);

        $this->assertSame('rejected', $sale->fresh()->status, 'the person still fixes it first');
    }

    public function test_money_is_kept_safe_when_the_post_was_changed_while_paying(): void
    {
        $owner = $this->person();
        $sale = $this->draft($owner);
        $order = $this->fees->startOnline($owner, $sale);
        $sale->documents()->delete();

        $this->assertSame('captured', app(ListingFeeService::class)->handleCaptured($order['razorpay_order_id'], 'pay_1', 19900)['outcome']);
        $this->assertSame('draft', $sale->fresh()->status);
        $this->assertTrue(CheckFeeService::alreadyPaid($sale->fresh()));

        $sale->documents()->create(['kind' => 'passbook', 'path' => 'x']);
        $this->assertSame('in_review', $this->fees->submit($owner, $sale->fresh())->status);
    }

    public function test_resend_after_needs_changes_is_free(): void
    {
        $owner = $this->person();
        $this->fund($owner, 199);
        $sale = $this->draft($owner);
        $this->fees->payFromWallet($owner, $sale);
        $sale->refresh()->update(['status' => 'rejected', 'rejection_reason' => 'Photo is blurred']);

        $sent = $this->fees->submit($owner, $sale->fresh());

        $this->assertSame('in_review', $sent->status);
        $this->assertNull($sent->rejection_reason);
        $this->assertSame(1, ListingFee::count());
    }

    public function test_a_check_older_than_its_year_needs_a_new_fee(): void
    {
        $owner = $this->person();
        $this->fund($owner, 1000);
        $sale = $this->draft($owner);
        $this->fees->payFromWallet($owner, $sale);
        $sale->refresh()->update(['status' => 'approved', 'checked_at' => now(), 'check_expires_at' => now()->addDays(365), 'check_requested_at' => null]);

        $this->travel(366)->days();
        $this->assertFalse(CheckFeeService::alreadyPaid($sale->fresh()));
        $this->refuses('pay for the papers check', fn () => $this->fees->submit($owner, $sale->fresh()));
        $this->fees->payFromWallet($owner, $sale->fresh());
        $this->assertSame('in_review', $sale->fresh()->status);
        $this->assertSame(2, ListingFee::where('status', 'paid')->count());
    }

    public function test_no_coupon_or_referral_balance_applies(): void
    {
        $owner = $this->person();
        $this->fund($owner, 199);
        $sale = $this->draft($owner);
        foreach (['payFromWallet', 'startOnline'] as $method) {
            $this->assertSame(['poster', 'sale'], array_map(fn ($p) => $p->getName(), (new \ReflectionMethod(CheckFeeService::class, $method))->getParameters()), 'nothing to pass a discount in');
        }
        $this->assertEquals(CheckFeeService::price($sale), $this->fees->payFromWallet($owner, $sale)->amount);
        $this->assertEquals(0, app(WalletService::class)->balance($owner));
    }

    public function test_not_ready_cannot_pay(): void
    {
        $owner = $this->person();
        $this->fund($owner, 500);
        $sale = $this->draft($owner, [], papers: false);

        $this->refuses('Please add a photo of one ownership paper.', fn () => $this->fees->payFromWallet($owner, $sale));
        $this->refuses('Please add a photo of one ownership paper.', fn () => $this->fees->startOnline($owner, $sale));
        $this->assertSame(0, ListingFee::count());
    }

    public function test_refused_and_sold_posts_and_people_over_the_limit_cannot_pay(): void
    {
        $owner = $this->person();
        $this->fund($owner, 500);
        $this->refuses('cannot be sent', fn () => $this->fees->payFromWallet($owner, $this->sale($owner, ['status' => 'refused'])));
        $this->refuses('cannot be sent', fn () => $this->fees->payFromWallet($owner, $this->sale($owner, ['sold_at' => now()])));

        $sale = $this->draft($owner);
        foreach (range(1, 3) as $i) {
            $this->sale($owner);
        }
        $this->refuses('3 posts', fn () => $this->fees->payFromWallet($owner, $sale));
    }
}
