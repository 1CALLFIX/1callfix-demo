<?php

namespace App\Support;

use App\Models\LoyaltyPoint;
use Illuminate\Database\Eloquent\Builder;

/**
 * REF 1CF-PROMPT-20260925-EARN3 — D6. wallet_transactions has no source
 * column (approved decision: none added); the source of every row is
 * encoded in its unique `ref`. This is the ONE map from ref shape to a
 * human label — used by the customer Wallet tab, the admin ledger viewer and
 * the Earnings Control monitoring totals.
 *
 * Each rule has a regex (authoritative, for labelling one row) and SQL LIKE
 * include/exclude patterns (for filtering a query by label). Rules are
 * checked in order; the first match wins.
 *
 * WalletSourceLabelCoverageTest fails if any wallet writer in app/ writes a
 * ref shape with no rule here — add the rule in the same change as the
 * writer. Every writer is listed in WRITERS below.
 */
final class WalletSourceLabel
{
    public const UNKNOWN = 'unknown';

    /**
     * @var array<string, array{label: string, regex: string, like: array<int, string>, not_like?: array<int, string>}>
     */
    private const RULES = [
        'topup' => [
            'label' => 'Wallet top-up',
            'regex' => '/^topup:\d+$/',
            'like' => ['topup:%'],
        ],
        'wallet_payment' => [
            'label' => 'Paid from wallet',
            'regex' => '/^(booking|booking_bundle|event_order|hall_booking|hall_booking_balance|hotel_reservation|marketplace_order|parcel_order|parcel_pack_purchase|property_reservation|rental_reservation|taxi_ride):\d+:wallet-payment$/',
            'like' => ['%:wallet-payment'],
        ],
        'refund' => [
            'label' => 'Refund',
            // booking_bundle refunds carry a per-event suffix since EARN3
            // (`:{childId}` or `:settle-{paise}`); the bare legacy form is
            // still matched for rows written before.
            'regex' => '/^(booking|booking_bundle|event_order|hall_booking|hotel_reservation|marketplace_order|parcel_order|property_reservation|rental_reservation|taxi_ride):\d+:wallet-refund(:[\w-]+)?$/',
            'like' => ['%:wallet-refund', '%:wallet-refund:%'],
        ],
        'job_earning' => [
            'label' => 'Job earnings',
            'regex' => '/^[a-z_]+:\d+:(provider|worker)-earning$/',
            'like' => ['%:provider-earning', '%:worker-earning'],
        ],
        // Parcel Stage 2 (2026-10-31): the item price a rider collected for the sender, paid once the rider settled it.
        'cod_remittance' => [
            'label' => 'Cash on delivery collected for you',
            'regex' => '/^parcel_order:\d+:cod-remit$/',
            'like' => ['%:cod-remit'],
        ],
        // Function halls R4 (2026-11-13): the hall's part of a deposit after a damage claim (approval model).
        'hall_damage_claim' => [
            'label' => 'Hall damage claim',
            'regex' => '/^hall_booking:\d+:damage-claim-\d+$/',
            'like' => ['%:damage-claim-%'],
        ],
        // Listing fee (2026-11-17): an owner pays to show or feature a property or vehicle, from the wallet; also a
        // paid pack for a rent / second-hand post (PostPackService, 2026-11-19). Same listing_fees row, same ref.
        'listing_fee' => [
            'label' => 'Listing fee, post pack or papers check',
            'regex' => '/^listingfee:\d+$/',
            'like' => ['listingfee:%'],
        ],
        // Parcel Stage 2 (2026-10-31): a protection claim paid into the customer's wallet (approval model).
        'protection_payout' => [
            'label' => 'Parcel protection payout',
            'regex' => '/^parcel_order:\d+:protection-claim-\d+$/',
            'like' => ['%:protection-claim-%'],
        ],
        // Shop go-live (2026-10-31): a rider's fee for bringing a shop return back to the shop (paid by the seller).
        'return_pickup_pay' => [
            'label' => 'Return pickup pay',
            'regex' => '/^marketplace_return:\d+:pickup-earning$/',
            'like' => ['marketplace_return:%:pickup-earning'],
        ],
        // Parcel pickup safety (2026-10-29): trip pay to a rider who refused a parcel at the pickup point.
        'refused_trip_pay' => [
            'label' => 'Trip pay (refused parcel)',
            'regex' => '/^parcel_order:\d+:refusal-pay$/',
            'like' => ['%:refusal-pay'],
        ],
        // REF 1CF-CANCEL-POLICY-001 — interim-work payout on a customer-cancelled job, and the customer's cancellation charge
        'interim_earning' => [
            'label' => 'Interim-work earnings',
            'regex' => '/^booking:\d+:(interim-payout|interim-franchise)$/',
            'like' => ['%:interim-payout', '%:interim-franchise'],
        ],
        // A3 — the provider's share of a pricing-dispute refund (direct, and the payout-time sweep of what the wallet could not cover)
        'dispute_deduction' => [
            'label' => 'Pricing-dispute deduction',
            'regex' => '/^(booking:\\d+:dispute-share:\\d+|dispute-debt:\\d+:settle:[\\w-]+)$/',
            'like' => ['%:dispute-share:%', 'dispute-debt:%:settle:%'],
        ],
        'cancel_charge' => [
            'label' => 'Cancellation charge',
            'regex' => '/^booking:\d+:cancel-charge:\d+$/',
            'like' => ['%:cancel-charge:%'],
            'not_like' => ['%:cancel-charge:%:%'],
        ],
        'cancel_charge_returned' => [
            'label' => 'Cancellation charge returned',
            'regex' => '/^booking:\d+:cancel-charge:\d+:(reversal|difference)$/',
            'like' => ['%:cancel-charge:%:%'],
        ],
        'franchise_earning' => [
            'label' => 'Franchise revenue share',
            // E-commerce Phase 0: marketplace delivery-fee share, and the share of cash a rider/seller paid back.
            'regex' => '/^([a-z_]+:\d+:(delivery-)?franchise-earning|(cash-commission|rider-cash-due|mkt-cash-due):\d+:franchise-earning:[\w-]+)$/',
            'like' => ['%:franchise-earning', '%:delivery-franchise-earning', 'cash-commission:%:franchise-earning:%', 'rider-cash-due:%:franchise-earning:%', 'mkt-cash-due:%:franchise-earning:%'],
        ],
        'cash_commission' => [
            'label' => 'Cash-job commission settled',
            // Parcel (2026-10-23): a rider's cash dues settled from their wallet (FieldWorkerCashDueService).
            'regex' => '/^(cash-commission|rider-cash-due|mkt-cash-due):\d+:settle:[\w-]+$/',
            'like' => ['cash-commission:%:settle:%', 'rider-cash-due:%:settle:%', 'mkt-cash-due:%:settle:%'],
        ],
        'payout_reversal' => [
            'label' => 'Payout returned',
            'regex' => '/^payout:\d+:refund$/',
            'like' => ['payout:%:refund'],
        ],
        'payout' => [
            'label' => 'Payout',
            'regex' => '/^payout:[0-9a-f-]{36}$/',
            'like' => ['payout:%'],
            'not_like' => ['payout:%:refund'],
        ],
        'loyalty_redemption' => [
            'label' => 'Loyalty points redeemed',
            'regex' => '/^loyalty-redeem:[0-9a-f-]{36}$/',
            'like' => ['loyalty-redeem:%'],
        ],
        'referral_reward' => [
            'label' => 'Referral reward',
            'regex' => '/^referral:\d+:reward$/',
            'like' => ['referral:%:reward'],
        ],
        'referee_reward' => [
            'label' => 'Referral welcome reward',
            'regex' => '/^referral:\d+:referee-reward$/',
            'like' => ['referral:%:referee-reward'],
        ],
        'referral_clawback' => [
            'label' => 'Referral reward reversed',
            'regex' => '/^referral:\d+:(referee-)?clawback$/',
            'like' => ['referral:%:clawback', 'referral:%:referee-clawback'],
        ],
        'compensation' => [
            'label' => 'Compensation',
            'regex' => '/^compensation:\d+:[a-z_]+:[0-9a-f-]{36}$/',
            'like' => ['compensation:%'],
        ],
        'tip_paid' => [
            'label' => 'Tip paid',
            'regex' => '/^tip:\d+:[0-9a-f-]{36}:debit$/',
            'like' => ['tip:%:debit'],
        ],
        'tip_received' => [
            'label' => 'Tip received',
            'regex' => '/^tip:\d+:[0-9a-f-]{36}:credit$/',
            'like' => ['tip:%:credit'],
        ],
        'campaign_reward' => [
            'label' => 'Campaign reward',
            'regex' => '/^perf_campaign:\d+:participant:\d+$/',
            'like' => ['perf_campaign:%'],
        ],
        'admin_adjustment' => [
            'label' => 'Admin adjustment',
            'regex' => '/^admin-adjust:[0-9a-f-]{36}$/',
            'like' => ['admin-adjust:%'],
        ],
    ];

    /**
     * Every wallet writer in app/ (file => one sample ref per credit/debit
     * call site, in source order). WalletSourceLabelCoverageTest counts the
     * real call sites per file and fails on any drift, then asserts every
     * sample maps to a rule.
     *
     * @var array<string, array<int, string>>
     */
    public const WRITERS = [
        'app/Actions/CreateBookingAction.php' => ['booking:1:wallet-payment'],
        'app/Actions/CustomerCancelBookingAction.php' => [
            'booking:1:cancel-charge:2', 'booking:1:cancel-charge:2:reversal', 'booking:1:cancel-charge:2:difference',
        ],
        'app/Actions/CreateBookingBundleAction.php' => ['booking_bundle:1:wallet-payment'],
        'app/Actions/CreateHotelReservationAction.php' => ['hotel_reservation:1:wallet-payment'],
        'app/Actions/CreateMarketplaceOrderAction.php' => ['marketplace_order:1:wallet-payment'],
        'app/Actions/CreateParcelOrderAction.php' => ['parcel_order:1:wallet-payment'],
        'app/Actions/RefuseParcelAtPickupAction.php' => ['parcel_order:1:refusal-pay'],
        'app/Actions/CreatePropertyReservationAction.php' => ['property_reservation:1:wallet-payment'],
        'app/Actions/CreateRentalReservationAction.php' => ['rental_reservation:1:wallet-payment'],
        'app/Actions/CreateTaxiRideAction.php' => ['taxi_ride:1:wallet-payment'],
        'app/Services/BookingDisputeService.php' => ['booking:1:wallet-refund:dispute-2', 'booking:1:dispute-share:2'],
        'app/Services/BundleSettlementService.php' => ['booking_bundle:1:wallet-refund:2'],
        'app/Services/ChargeWaiverService.php' => ['booking:1:wallet-refund:fee-waiver-2'],
        'app/Services/CancellationService.php' => [
            'booking:1:wallet-refund', 'parcel_order:1:wallet-refund', 'taxi_ride:1:wallet-refund',
            'property_reservation:1:wallet-refund', 'rental_reservation:1:wallet-refund',
            'hotel_reservation:1:wallet-refund', 'marketplace_order:1:wallet-refund',
        ],
        'app/Services/CommissionService.php' => [
            'booking:1:provider-earning', 'booking:1:franchise-earning',
            'parcel_order_id:1:worker-earning', 'parcel_order_id:1:franchise-earning',
            'booking:1:interim-payout', 'booking:1:interim-franchise',
        ],
        // Events E2/E3: tickets paid from the wallet, and their refund (event cancelled / buyer cancelled).
        'app/Services/Events/EventTicketService.php' => ['event_order:1:wallet-payment', 'event_order:1:wallet-refund'],
        // Function halls R2: the advance paid from the wallet, and its refund (declined / not answered).
        'app/Services/Halls/HallBookingService.php' => ['hall_booking:1:wallet-payment', 'hall_booking_balance:1:wallet-payment', 'hall_booking:1:wallet-refund:cancel-1'],
        'app/Services/CompensationService.php' => ['compensation:1:overtime:00000000-0000-0000-0000-000000000000'],
        // E-commerce Phase 3b: a shop return refunded to the wallet (wallet / cash orders) — labelled "Refund".
        'app/Services/Marketplace/MarketplaceReturnService.php' => ['marketplace_order:1:wallet-refund:return-2'],
        'app/Services/Marketplace/MarketplaceReturnPickupService.php' => ['marketplace_return:1:pickup-earning'],
        'app/Services/Marketplace/MarketplaceSettlementService.php' => [
            'marketplace_order:1:worker-earning', 'marketplace_order:1:delivery-franchise-earning',
            'marketplace_order:1:provider-earning', 'marketplace_order:1:franchise-earning',
            'mkt-cash-due:1:settle:00000000-0000-0000-0000-000000000000',
            'mkt-cash-due:1:franchise-earning:00000000-0000-0000-0000-000000000000',
        ],
        'app/Services/Parcel/ParcelProtectionClaimService.php' => ['parcel_order:1:protection-claim-2'],
        'app/Services/Halls/HallDamageClaimService.php' => ['hall_booking:1:damage-claim-2'],
        'app/Services/Homes/ListingFeeService.php' => ['listingfee:1'],
        'app/Services/Parcel/ParcelPackService.php' => ['parcel_pack_purchase:1:wallet-payment'],
        'app/Services/Parcel/FieldWorkerCashDueService.php' => [
            'rider-cash-due:1:settle:00000000-0000-0000-0000-000000000000',
            'rider-cash-due:1:franchise-earning:00000000-0000-0000-0000-000000000000',
            'parcel_order:1:cod-remit',
        ],
        'app/Services/LoyaltyService.php' => ['loyalty-redeem:00000000-0000-0000-0000-000000000000'],
        'app/Services/PayoutService.php' => [
            'payout:00000000-0000-0000-0000-000000000000',
            'cash-commission:1:settle:00000000-0000-0000-0000-000000000000',
            'cash-commission:1:franchise-earning:00000000-0000-0000-0000-000000000000',
            'payout:1:refund',
            'dispute-debt:1:settle:00000000-0000-0000-0000-000000000000',
        ],
        'app/Services/PerformanceCampaignService.php' => ['perf_campaign:1:participant:2'],
        'app/Services/RentalItems/PostPackService.php' => ['listingfee:1'],
        'app/Services/PropertySales/CheckFeeService.php' => ['listingfee:1'],
        'app/Services/TipService.php' => [
            'tip:1:00000000-0000-0000-0000-000000000000:debit',
            'tip:1:00000000-0000-0000-0000-000000000000:credit',
        ],
        'app/Services/WalletTopUpService.php' => ['topup:1'],
        'app/Services/Earnings/WalletAdjustmentService.php' => ['admin-adjust:00000000-0000-0000-0000-000000000000', 'admin-adjust:00000000-0000-0000-0000-000000000000'],
    ];

    public static function keyFor(?string $ref): string
    {
        if ($ref === null || $ref === '') {
            return self::UNKNOWN;
        }

        foreach (self::RULES as $key => $rule) {
            if (preg_match($rule['regex'], $ref) === 1) {
                return $key;
            }
        }

        return self::UNKNOWN;
    }

    public static function labelFor(?string $ref): string
    {
        $key = self::keyFor($ref);

        return $key === self::UNKNOWN ? 'Other' : self::RULES[$key]['label'];
    }

    /** @return array<string, string> key => label, in rule order */
    public static function options(): array
    {
        return array_map(fn ($r) => $r['label'], self::RULES);
    }

    /** Narrow a wallet_transactions query to one label. Unknown keys match nothing. */
    public static function scopeQuery(Builder $query, string $key, string $column = 'ref'): Builder
    {
        $rule = self::RULES[$key] ?? null;

        if (! $rule) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where(function (Builder $q) use ($rule, $column) {
                foreach ($rule['like'] as $pattern) {
                    $q->orWhere($column, 'like', $pattern);
                }
            })
            ->where(function (Builder $q) use ($rule, $column) {
                foreach ($rule['not_like'] ?? [] as $pattern) {
                    $q->where($column, 'not like', $pattern);
                }
            });
    }

    /** Label for a loyalty_points row — sourced from its reason/ref, the same way. */
    public static function loyaltyLabel(LoyaltyPoint $row): string
    {
        $ref = (string) $row->ref;

        return match (true) {
            str_starts_with($ref, 'loyalty-expire:') => 'Points expired',
            str_starts_with($ref, 'admin-adjust:') => 'Admin adjustment',
            str_ends_with($ref, 'points-clawback') => 'Referral reward reversed',
            $row->reason === 'referral_referee_reward' => 'Referral welcome reward',
            $row->reason === 'redeemed' => 'Redeemed to wallet',
            $row->reason === 'booking_completed' => 'Booking completed',
            $row->reason === 'referral_reward' => 'Referral reward',
            str_starts_with((string) $row->reason, 'Performance campaign reward') => 'Campaign reward',
            default => (int) $row->points >= 0 ? 'Points earned' : 'Points deducted',
        };
    }
}
