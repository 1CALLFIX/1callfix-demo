<?php

namespace App\Livewire\Customer;

use App\Models\Address;
use App\Models\Zone;
use App\Services\Customer\CustomerLocationContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Where do you need service?" — the customer web app's zone/franchise
 * context selector (Phase B).
 *
 * Everything meaningful about this component is in
 * App\Services\Customer\CustomerLocationContext, including the deliberate
 * decision NOT to invent point-in-polygon geo-boundary resolution (see that
 * class's docblock for the full reasoning). This component is the UI over
 * it: list the REAL active zones, let the customer choose one, optionally
 * offer to pick the nearest covering zone from the browser's own
 * geolocation, and be honest when a location is outside every serviced
 * area rather than snapping to the least-far zone.
 *
 * Nothing here decides serviceability, pricing, or dispatch. Those stay
 * server-side in the existing booking pipeline, unchanged.
 */
class LocationPicker extends Component
{
    /**
     * A browser fix coarser than this (metres, from position.coords.accuracy)
     * is treated as "roughly here", not a pinpoint: an IP-level fix can be
     * tens of kilometres out, so it must not drive a confident-sounding
     * "we don't serve your area" rejection. The zone list is still shown.
     */
    private const COARSE_FIX_ACCURACY_M = 5000;

    public bool $open = false;
    public string $search = '';

    /** Pages for business people, not customers: no "Where do you need service?" on its own (owner 2026-11-28). */
    public const NO_AUTO_LOCATE = ['customer.franchise', 'customer.partners'];

    /** Ask the browser for the visitor's location on first load (off on NO_AUTO_LOCATE pages; the header button stays). */
    #[Locked]
    public bool $autoLocate = true;

    public function mount(): void
    {
        $this->autoLocate = ! request()->routeIs(...self::NO_AUTO_LOCATE);
    }

    /** Set when a geolocation lookup found no zone whose own radius reaches the point. */
    #[Locked]
    public bool $outOfCoverage = false;

    public function openPicker(): void
    {
        $this->open = true;
        $this->reset('search', 'outOfCoverage');
    }

    /** Let another component on the page (the homepage hero pill) open this one picker. */
    #[On('open-location-picker')]
    public function openFromElsewhere(): void
    {
        $this->openPicker();
    }

    public function closePicker(): void
    {
        $this->open = false;
        $this->reset('search', 'outOfCoverage');
    }

    public function selectZone(int $zoneId, CustomerLocationContext $context): void
    {
        // setZone() refuses an inactive/unknown id, so a tampered payload
        // cannot put an unusable zone into the session.
        if ($context->setZone($zoneId)) {
            $this->closePicker();
            $this->dispatch('customer-zone-changed');
        }
    }

    /**
     * Called from the browser's Geolocation callback. The coordinates are
     * only ever used to LOOK UP a zone — they are not stored, and the
     * resulting zone/franchise pairing still comes from the database, so a
     * spoofed coordinate can at most select a zone the customer could have
     * picked from the list by hand anyway.
     */
    public function useCurrentLocation(float $lat, float $lng, CustomerLocationContext $context, ?float $accuracyM = null): void
    {
        $this->assertCoordinates($lat, $lng);

        $zone = $context->nearestCoveringZone($lat, $lng);

        if (! $zone) {
            $this->outOfCoverage = $this->fixIsPrecise($accuracyM);

            return;
        }

        $this->selectZone($zone->id, $context);
    }

    /**
     * A location chosen from the Google Places search box (1CF-HOMESCREEN-
     * UX-001) — the customer typed a place/society/apartment and picked one
     * of the suggestions. `$lat`/`$lng` come from a Places Details lookup the
     * browser already did; this method does exactly what
     * useCurrentLocation() does with a GPS fix — resolve to a REAL, active
     * zone server-side via CustomerLocationContext::nearestCoveringZone() —
     * so a tampered/fabricated coordinate still cannot select a zone/
     * franchise pairing that would not also be reachable by picking that
     * area from the plain zone list. The only difference is the descriptive
     * label/address are also stored (display-only, see
     * CustomerLocationContext::setZone()) so the location bar can show the
     * place the customer actually picked, in ANY city — never overwritten by
     * a later GPS fix, since a GPS auto-locate never fires once a zone is
     * already set (see location-picker.blade.php's autoLocate()).
     *
     * A place outside every active zone/franchise leaves the previously
     * selected zone untouched and raises the same $outOfCoverage flag
     * useCurrentLocation() does — the picker stays open on a friendly
     * message rather than the home screen going blank or broken.
     */
    public function selectPlace(float $lat, float $lng, string $formattedAddress, ?string $label, CustomerLocationContext $context): void
    {
        $this->assertCoordinates($lat, $lng);

        $formattedAddress = trim(mb_substr($formattedAddress, 0, 255));
        $label = $label ? trim(mb_substr($label, 0, 120)) : null;

        $zone = $context->nearestCoveringZone($lat, $lng);

        if (! $zone) {
            $this->outOfCoverage = true;

            return;
        }

        if ($context->setZone($zone->id, [
            'label' => $label ?: $formattedAddress,
            'address' => $formattedAddress,
            'lat' => $lat,
            'lng' => $lng,
        ])) {
            $this->closePicker();
            $this->dispatch('customer-zone-changed');
            // Client-side "recent locations" for guests (no server-side
            // address store is created — see the class docblock and the
            // spec's "do not create a new server-side address store" rule).
            $this->dispatch('location-picked', label: $label ?: $formattedAddress, address: $formattedAddress, lat: $lat, lng: $lng);
        }
    }

    /**
     * Reusing an existing saved address (logged-in customers) or a recently
     * picked guest location surfaced by the browser's own localStorage list
     * — both hand back a plain lat/lng + text the same way a fresh Places
     * pick would, through the same resolution path above.
     */
    public function selectRecent(float $lat, float $lng, string $formattedAddress, ?string $label, CustomerLocationContext $context): void
    {
        $this->selectPlace($lat, $lng, $formattedAddress, $label, $context);
    }

    /**
     * Up to 5 of the logged-in customer's own saved addresses that have a
     * resolvable zone, most recent first. Reuses the existing `addresses`
     * table exactly as the booking wizard's address list does — no new
     * server-side store. Empty for guests; their "recent" list is rendered
     * client-side from localStorage (see the @script block in the view).
     *
     * @return Collection<int, Address>
     */
    private function recentAddresses(): Collection
    {
        $userId = Auth::id();

        if (! $userId) {
            return collect();
        }

        return Address::query()
            ->where('user_id', $userId)
            ->whereNotNull('zone_id')
            ->latest('id')
            ->limit(5)
            ->get();
    }

    /**
     * The unprompted, on-page-load geolocation attempt (Phase 2 — see the
     * script at the foot of this component's view). Same resolution as
     * useCurrentLocation(), with one difference for the "no covering zone"
     * case: nothing opened the dialog, so it is opened here on the
     * out-of-coverage notice. The customer is told plainly that their
     * location is not served yet and handed the area list, rather than
     * being left with no zone set — a state that otherwise only surfaces as
     * a failure deeper in the booking flow.
     *
     * A denied / unavailable permission never reaches this method (the
     * browser's error callback simply does nothing), so the page is never
     * blocked and the manual header picker stays the fallback.
     */
    public function useCurrentLocationAuto(float $lat, float $lng, CustomerLocationContext $context, ?float $accuracyM = null): void
    {
        $this->assertCoordinates($lat, $lng);

        $zone = $context->nearestCoveringZone($lat, $lng);

        if (! $zone) {
            $this->open = true;
            $this->outOfCoverage = $this->fixIsPrecise($accuracyM);

            return;
        }

        $this->selectZone($zone->id, $context);
    }

    /**
     * Whether a browser fix is precise enough to say "we don't serve here"
     * with confidence. An unknown accuracy (older client, or a caller that
     * passes none) is treated as precise, preserving the prior behaviour;
     * only a fix we KNOW is coarse suppresses the rejection copy.
     */
    private function fixIsPrecise(?float $accuracyM): bool
    {
        return $accuracyM === null || $accuracyM <= self::COARSE_FIX_ACCURACY_M;
    }

    /**
     * Coordinates arrive as loose method arguments from the browser's
     * Geolocation callback, not component state, so Validator::make rather
     * than $this->validate().
     */
    private function assertCoordinates(float $lat, float $lng): void
    {
        Validator::make(
            ['lat' => $lat, 'lng' => $lng],
            [
                'lat' => ['required', 'numeric', 'between:-90,90'],
                'lng' => ['required', 'numeric', 'between:-180,180'],
            ],
        )->validate();
    }

    public function render()
    {
        $context = app(CustomerLocationContext::class);

        return view('livewire.customer.location-picker', [
            'activeZone' => $context->zone(),
            'shortPlace' => $context->shortPlace(),
            'zones' => $this->matchingZones(),
            'recentAddresses' => $this->recentAddresses(),
            'googleMapsKey' => config('services.google_maps.key'),
        ]);
    }

    /**
     * Active zones only, eager-loading franchise + city so the list can show
     * "Zone — City" without an N+1. Search matches the zone name, its code,
     * or its city name, since a customer thinks in city names while the
     * admin panel thinks in zone codes.
     */
    private function matchingZones(): Collection
    {
        $term = trim($this->search);

        return Zone::query()
            ->where('is_active', true)
            ->with('franchise.city')
            ->when($term !== '', fn ($query) => $query->where(function ($q) use ($term) {
                $q->where('name', 'like', '%'.$term.'%')
                    ->orWhere('code', 'like', '%'.$term.'%')
                    ->orWhereHas('franchise.city', fn ($c) => $c->where('name', 'like', '%'.$term.'%'));
            }))
            ->orderBy('name')
            ->limit(50)
            ->get();
    }
}
