<?php

namespace App\Services\PropertySales;

use App\Contracts\PaymentGateway;
use App\Models\ListingFee;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Homes\ListingFeeService;
use App\Services\WalletService;
use App\Support\PropertySaleSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Property for sale (owner 2026-12-12): the papers check fee, and sending a post to the team.
 *
 * The fee runs through the listing fee engine (listing_fees, listing_type "property_sale", kind "check"): online through
 * the HQ gateway (the webhook activates it once, for the exact amount) or one wallet debit. It is a charge, not a
 * benefit: no coupon, discount or referral balance applies. It pays for the checking, so it is not returned when the
 * papers do not match (said before paying); a refund would be a manual money action under the approval model.
 * One fee covers the post, resent as often as the team asks, until the papers check runs out.
 */
class CheckFeeService
{
    /** listing_fees.listing_type for a papers check. */
    public const TYPE = 'property_sale';

    public const KIND = 'check';

    /** How long the wallet waits after an online payment was started, in case that money is on its way. */
    private const ONLINE_GRACE_MINUTES = 10;

    public function __construct(private WalletService $wallet, private PaymentGateway $gateway)
    {
    }

    private static function setting(PropertySale $sale, string $name): int
    {
        return max(0, (int) PropertySaleSettings::get('propsale.'.$name, $sale->scope()));
    }

    public static function price(PropertySale $sale): int
    {
        return self::setting($sale, $sale->isAgent() ? 'agent_check_fee' : 'owner_check_fee');
    }

    /** The owner's normal price to show crossed out, only when it is higher. */
    public static function normalPrice(PropertySale $sale): ?int
    {
        $normal = $sale->isAgent() ? 0 : self::setting($sale, 'owner_check_normal_fee');

        return $normal > self::price($sale) && self::price($sale) > 0 ? $normal : null;
    }

    /** This post's check is covered: its papers check is still good, or a fee was paid since the last one ran out. */
    public static function alreadyPaid(PropertySale $sale, ?int $exceptFeeId = null): bool
    {
        if ($sale->checkValid()) {
            return true;
        }

        return ListingFee::where('listing_type', self::TYPE)->where('kind', self::KIND)->where('listing_id', $sale->id)->where('status', 'paid')
            ->when($exceptFeeId, fn ($q) => $q->whereKeyNot($exceptFeeId))
            ->when($sale->check_expires_at, fn ($q) => $q->where('paid_at', '>', $sale->check_expires_at))->exists();
    }

    public function onlineAvailable(PropertySale $sale): bool
    {
        return Setting::get('payment.online_enabled', '1', $sale->scope()) === '1' && $this->gateway->isConfigured();
    }

    /** @throws \RuntimeException with a reason to show the person */
    private function assertCanSend(User $poster, PropertySale $sale): void
    {
        if ($sale->user_id !== $poster->id) {
            throw new \RuntimeException('This is not your post.');
        }
        if ($sale->isSold() || ! PropertySaleService::papersOpen($sale)) {
            throw new \RuntimeException('This post cannot be sent for a check now.');
        }
        if ($reason = PropertySaleService::cannotPostReason($poster, $sale->scope(), $sale->posted_by, $sale->id) ?? PropertySaleService::readyReason($sale)) {
            throw new \RuntimeException($reason);
        }
    }

    /** Send to the team: a free check, or one already paid for (after "Needs changes"). @throws \RuntimeException */
    public function submit(User $poster, PropertySale $sale): PropertySale
    {
        $this->assertCanSend($poster, $sale);
        if (self::price($sale) > 0 && ! self::alreadyPaid($sale)) {
            throw new \RuntimeException('Please pay for the papers check first.');
        }

        return self::send($sale);
    }

    private static function send(PropertySale $sale): PropertySale
    {
        // A free post that is up stays up while its papers are checked for the badge.
        $sale->update(($sale->status === 'approved' && $sale->free_ok_at !== null ? [] : ['status' => 'in_review', 'submitted_at' => now()])
            + ['check_requested_at' => now(), 'rejection_reason' => null]);

        return $sale->fresh();
    }

    private function assertCanPay(User $poster, PropertySale $sale): int
    {
        $this->assertCanSend($poster, $sale);
        if (self::alreadyPaid($sale)) {
            throw new \RuntimeException('This listing is already paid for its check.');
        }
        $price = self::price($sale);
        if ($price <= 0) {
            throw new \RuntimeException('There is no fee to pay. Just send it.');
        }

        return $price;
    }

    private function newFee(User $poster, PropertySale $sale, int $price, string $method, array $extra = []): ListingFee
    {
        return ListingFee::create($extra + [
            'listing_type' => self::TYPE, 'listing_id' => $sale->id, 'user_id' => $poster->id, 'franchise_id' => $sale->franchise_id,
            'kind' => self::KIND, 'amount' => $price, 'franchise_share' => round($price * min(100, self::setting($sale, 'franchise_share_percent')) / 100, 2),
            'days' => max(1, self::setting($sale, 'check_valid_days')), 'method' => $method, 'status' => 'pending',
        ]);
    }

    /** An online payment started and not finished yet. */
    private static function openOnline(PropertySale $sale)
    {
        return ListingFee::where('listing_type', self::TYPE)->where('listing_id', $sale->id)->where('method', 'online')->where('status', 'pending')->latest('id');
    }

    /** An online payment was started minutes ago and its money has not reached us yet. */
    public static function waitingForPayment(PropertySale $sale): bool
    {
        return ! self::alreadyPaid($sale) && self::openOnline($sale)->where('updated_at', '>', now()->subMinutes(self::ONLINE_GRACE_MINUTES))->exists();
    }

    /** Pay from the wallet: one debit, then the post goes to the team. @throws \RuntimeException */
    public function payFromWallet(User $poster, PropertySale $sale): ListingFee
    {
        return DB::transaction(function () use ($poster, $sale) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail(); // two taps pay once
            $price = $this->assertCanPay($poster, $sale);
            if (self::openOnline($sale)->where('updated_at', '>', now()->subMinutes(self::ONLINE_GRACE_MINUTES))->exists()) {
                throw new \RuntimeException('An online payment was just started for this post. Finish it, or wait '.self::ONLINE_GRACE_MINUTES.' minutes to pay from your wallet.');
            }
            if ($this->wallet->isFrozen($poster)) {
                throw new \RuntimeException('Your wallet is on hold. Please pay online or contact us.');
            }
            if ($this->wallet->balance($poster) < $price) {
                throw new \RuntimeException('Your wallet has less than ₹'.number_format($price).'. Pay online, or add money first.');
            }
            $fee = $this->newFee($poster, $sale, $price, 'wallet');
            $this->wallet->debit($poster, (float) $price, 'Papers check: '.$sale->title, 'listingfee:'.$fee->id);
            app(ListingFeeService::class)->markPaid($fee);

            return $fee->fresh();
        });
    }

    /**
     * Start (or reopen) an online payment: the Razorpay order for the checkout. The webhook sends the post to the team.
     * A payment window closed by mistake opens the same order again, and one order can only be paid once.
     *
     * @throws \RuntimeException
     */
    public function startOnline(User $poster, PropertySale $sale): array
    {
        return Cache::lock('propsale-pay:'.$sale->id, 30)->block(15, function () use ($poster, $sale) {
            $price = $this->assertCanPay($poster, $sale->fresh() ?? $sale);
            if (! $this->onlineAvailable($sale)) {
                throw new \RuntimeException('Online payment is not available right now. Try your wallet.');
            }
            $open = self::openOnline($sale)->where('amount', $price)->first();
            if ($open && ($order = Cache::get(self::orderKey($open)))) {
                $open->touch();

                return $order;
            }
            $order = $this->gateway->createRawOrder((float) $price, 'propcheck-'.Str::random(8), ['user_id' => $poster->id, 'purpose' => 'listing_fee', 'kind' => self::KIND]);
            $fee = $this->newFee($poster, $sale, $price, 'online', ['gateway' => $this->gateway->identifier(), 'gateway_order_id' => $order['razorpay_order_id']]);
            Cache::put(self::orderKey($fee), $order, now()->addDays(7));

            return $order;
        });
    }

    private static function orderKey(ListingFee $fee): string
    {
        return 'propsale-order:'.$fee->id;
    }

    /** Called once by ListingFeeService::markPaid, right after the fee turns paid. Never throws: the money is in. */
    public function activate(ListingFee $fee): void
    {
        $sale = PropertySale::find($fee->listing_id);
        if (! $sale) {
            return;
        }
        ActivityLogger::logModel($fee->user, $sale, 'Papers check fee paid: ₹'.number_format((float) $fee->amount).' ('.$fee->method.')');
        if (self::alreadyPaid($sale, $fee->id)) {
            Log::warning('Property for sale: the papers check was paid twice; a refund goes through the manual money approval.', ['property_sale_id' => $sale->id, 'listing_fee_id' => $fee->id]);

            return;
        }
        // Changed while paying (papers taken off, the limit reached by other posts, ...): it stays a paid draft, and
        // sending it later is free.
        if (! $sale->isSold() && PropertySaleService::papersOpen($sale) && PropertySaleService::readyReason($sale) === null
            && PropertySaleService::cannotPostReason($sale->user, $sale->scope(), $sale->posted_by, $sale->id) === null) {
            self::send($sale);
        }
    }
}
