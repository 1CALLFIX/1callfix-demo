<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Booking;
use App\Models\BookingBundle;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Owner 2026-12-30: a small job is billed at a minimum amount per booking, and a far place pays a distance charge.
 *
 *  - One booking (a single service, or a whole cart) pays each of them once, never per service.
 *  - Both go INTO price_quoted, so commission, refunds, invoices and the stop-work cap need no second rule; the
 *    booking keeps the breakdown.
 *  - They are added after coupons and member benefits: an offer never pays for them, and the minimum looks at the price
 *    BEFORE offers, so it never takes an offer back.
 *  - Nothing is added to a free booking, one fully covered by a membership, or a price our team agreed by phone.
 *  - This is not the visit / inspection charge (that one is only for "no work done").
 *  - Distance = straight line from the address to the NEAREST approved partner of that trade (last known location, the
 *    same measure dispatch uses). No partner location known = no charge.
 *  - Unset or 0 = off.
 */
class VisitCharges
{
    public const MINIMUM = 'service.minimum_bill';

    public const MID = 'service.distance_fee_mid';

    public const FAR = 'service.distance_fee_far';

    public const MID_FROM_KM = 5;

    public const FAR_FROM_KM = 10;

    /** The most a minimum bill may be set to: a slip of the finger must not price everyone out. */
    public const MINIMUM_LIMIT = 1000;

    /** Setting key => [label, amounts to tap]. The minimum is typed (one amount, no fixed number in code). */
    public const CHOICES = [
        self::MID => ['5 to 10 km away', [0, 30, 50, 70, 100]],
        self::FAR => ['More than 10 km away', [0, 50, 100, 150, 200]],
    ];

    public const NONE = ['minimum' => 0.0, 'distance' => 0.0, 'km' => null, 'total' => 0.0, 'category_id' => null];

    public function __construct(private DispatchService $dispatch)
    {
    }

    public static function amount(string $key): float
    {
        return max(0.0, (float) Setting::get($key));
    }

    /**
     * @param  iterable<array{service: Service, quantity?: int}>  $lines
     * @param  Address|null  $address  null = not chosen yet, so no distance charge
     * @return array{minimum: float, distance: float, km: ?float, total: float, category_id: ?int}
     */
    public function quote(iterable $lines, ?Address $address, ?int $franchiseId = null, ?float $distanceShown = null): array
    {
        $franchiseId ??= $address?->franchise_id;
        $sum = 0.0;
        $categories = [];
        foreach ($lines as $line) {
            $price = $line['service']->resolvePrice($franchiseId);
            if ($price > 0) {
                $sum += $price * max(1, (int) ($line['quantity'] ?? 1));
                $categories[] = (int) $line['service']->category_id;
            }
        }
        if ($sum <= 0) {
            return self::NONE;
        }

        [$km, $categoryId] = $this->farthest(array_unique($categories), $address);
        $distance = match (true) {
            $km === null || $km <= self::MID_FROM_KM => 0.0,
            $km <= self::FAR_FROM_KM => self::amount(self::MID),
            default => self::amount(self::FAR),
        };
        // Partners move: the customer never pays more than the distance charge they saw.
        $distance = $distanceShown === null ? $distance : min($distance, $distanceShown);
        $minimum = round(max(0.0, self::amount(self::MINIMUM) - $sum), 2);

        return ['minimum' => $minimum, 'distance' => $distance, 'km' => $km, 'total' => round($minimum + $distance, 2), 'category_id' => $categoryId];
    }

    /** Inside the booking's transaction, after its offers. */
    public function addToBooking(Booking $booking, ?float $distanceShown = null): void
    {
        if ((float) $booking->price_quoted <= 0) {
            return;
        }
        $this->put($booking, $this->quote([['service' => $booking->service]], $booking->address, (int) $booking->franchise_id, $distanceShown));
    }

    /**
     * Inside the bundle's transaction, after its offers. The whole amount sits on one child (the farthest trade).
     *
     * @param  Collection<int, Booking>  $children
     */
    public function addToBundle(BookingBundle $bundle, Collection $children, ?float $distanceShown = null): void
    {
        $paid = $children->filter(fn (Booking $b) => (float) $b->price_quoted > 0);
        if ($paid->isEmpty()) {
            return;
        }
        $quote = $this->quote($children->map(fn (Booking $b) => ['service' => $b->service]), $bundle->address, (int) $bundle->franchise_id, $distanceShown);
        $this->put($paid->first(fn (Booking $b) => (int) $b->service->category_id === $quote['category_id']) ?? $paid->first(), $quote);

        $bundle->total_price_quoted = round((float) $bundle->total_price_quoted + $quote['total'], 2);
        $bundle->save();
    }

    private function put(Booking $booking, array $quote): void
    {
        if ($quote['total'] <= 0) {
            return;
        }
        $booking->forceFill([
            'price_quoted' => round((float) $booking->price_quoted + $quote['total'], 2),
            'minimum_topup' => $quote['minimum'],
            'distance_charge' => $quote['distance'],
            'distance_km' => $quote['distance'] > 0 ? $quote['km'] : null,
        ])->save();
    }

    /** @return array{0: ?float, 1: ?int} the farthest of the trades' nearest partners, and that trade */
    private function farthest(array $categoryIds, ?Address $address): array
    {
        if (! $address?->zone_id || $address->lat === null || $address->lng === null
            || (self::amount(self::MID) <= 0 && self::amount(self::FAR) <= 0)) {
            return [null, null];
        }

        $partners = Provider::where('zone_id', $address->zone_id)->where('kyc_status', 'approved')->where('is_active', true)
            ->whereNotNull('current_lat')->whereNotNull('current_lng')
            ->whereHas('user', fn ($q) => $q->where('status', '!=', 'suspended')
                ->where(fn ($e) => $e->whereNull('email')->orWhere('email', 'not like', '%@1callfix.test')))
            ->get(['id', 'skills', 'current_lat', 'current_lng']);

        $best = [null, null];
        foreach ($categoryIds as $id) {
            $km = $partners->filter(fn ($p) => in_array($id, $p->skills ?? [], false))
                ->map(fn ($p) => $this->dispatch->haversineKm((float) $address->lat, (float) $address->lng, (float) $p->current_lat, (float) $p->current_lng))
                ->min();
            if ($km !== null && ($best[0] === null || $km > $best[0])) {
                $best = [round($km, 1), $id];
            }
        }

        return $best;
    }
}
