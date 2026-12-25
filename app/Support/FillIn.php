<?php

namespace App\Support;

use App\Models\Accommodation;
use App\Models\EventOrganiser;
use App\Models\Hall;
use App\Models\HouseListing;
use App\Models\Provider;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\VehicleListing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * "Fill in for them" (owner 2026-12-25: "many are willing to share details on whatsapp and we need to fill the details on
 * the app, later they will login from their mobiles ... franchisee also must do the same for their zone area").
 *
 * Staff open the partner's own screens (shop, restaurant, hotel, organiser, halls / homes / vehicles) and fill them in.
 * They stay signed in as themselves: only the listed pages below act for the partner, one request at a time
 * (App\Http\Middleware\FillInForPartner). Orders, bookings, earnings, bank accounts and payouts are not on the list, so
 * they stay closed. Checked on every request: the switch, the permission, the area of EVERY business of that partner.
 */
final class FillIn
{
    public const PERMISSION = 'partners.fill_details';

    public const SWITCH = 'partners.fill_in';

    public const SESSION = 'fill_in';

    /** One sitting; after this the person picks the partner again. */
    public const HOURS = 4;

    /** kind => [word, icon, model]. 'service' has no screens of its own to fill: its services are ticked when added. */
    public const KINDS = [
        'commerce' => ['Shop', '🛍️', Store::class],
        'food' => ['Restaurant', '🍽️', Store::class],
        'hotel' => ['Hotel / stay', '🏨', Accommodation::class],
        'halls' => ['Function hall', '🎪', Hall::class],
        'homes' => ['House / property to rent', '🏠', HouseListing::class],
        'vehicles' => ['Vehicle to rent', '🚗', VehicleListing::class],
        'events' => ['Event organiser', '🎟️', EventOrganiser::class],
        'service' => ['Service partner', '🔧', null],
    ];

    /** The only partner pages staff can open. A page not here stays closed, also one added later. */
    private const PAGES = [
        'seller.products', 'seller.products.add-many', 'seller.products.choices', 'seller.add-ons', 'seller.shop',
        'hotel.details', 'hotel.rooms', 'hotel.calendar',
        'organiser.details', 'organiser.events', 'organiser.events.create', 'organiser.events.edit',
        'venue.halls.create', 'venue.halls.edit', 'venue.dates', 'venue.homes.create', 'venue.homes.edit',
        'venue.vehicles.create', 'venue.vehicles.edit',
    ];

    public static function on(): bool
    {
        return (string) Setting::get(self::SWITCH, '1') === '1';
    }

    public static function opens(?string $route): bool
    {
        return in_array($route, self::PAGES, true);
    }

    /** @return array{0: string, 1: string}[] the pages to show as buttons for this business: [word, url] */
    public static function pagesFor(string $kind, Model $b): array
    {
        return match ($kind) {
            'commerce' => [['Items', route('seller.products', ['store' => $b->id])], ['Add many', route('seller.products.add-many', ['store' => $b->id])], ['Shop details', route('seller.shop', ['store' => $b->id])]],
            'food' => [['Menu', route('seller.products', ['store' => $b->id])], ['Add-ons', route('seller.add-ons', ['store' => $b->id])], ['Restaurant details', route('seller.shop', ['store' => $b->id])]],
            'hotel' => [['Hotel details', route('hotel.details')], ['Rooms', route('hotel.rooms')], ['Prices by date', route('hotel.calendar')]],
            'events' => [['Organiser details', route('organiser.details')], ['Events', route('organiser.events')]],
            'halls' => [['Hall details', route('venue.halls.edit', $b->id)], ['Dates', route('venue.dates')]],
            'homes' => [['Property details', route('venue.homes.edit', $b->id)]],
            'vehicles' => [['Vehicle details', route('venue.vehicles.edit', $b->id)]],
            default => [],
        };
    }

    /** @return Collection<int, array{kind: string, model: Model}> every business this partner has */
    public static function businesses(Provider $provider): Collection
    {
        $out = collect();
        foreach ([Store::class, Accommodation::class, Hall::class, HouseListing::class, VehicleListing::class, EventOrganiser::class] as $class) {
            foreach ($class::with('franchise')->where('provider_id', $provider->id)->orderBy('id')->get() as $m) {
                $out->push(['kind' => self::kindOf($m), 'model' => $m]);
            }
        }

        return $out;
    }

    public static function kindOf(Model $m): string
    {
        if ($m instanceof Store) {
            return $m->module === Modules::FOOD ? 'food' : 'commerce';
        }

        return (string) collect(self::KINDS)->search(fn ($k) => $k[2] === $m::class);
    }

    public static function nameOf(Model $m): string
    {
        return (string) ($m->name ?? $m->title ?? '#'.$m->getKey());
    }

    /** @return array<string, int|null> */
    public static function scopeOf(Model $m): array
    {
        return array_filter(['zone_id' => $m->zone_id, 'franchise_id' => $m->franchise_id,
            'city_id' => $m->franchise?->city_id, 'country_id' => $m->franchise?->country_id]);
    }

    /** Why this person may not fill in for this partner, or null when they may. */
    public static function refusal(User $staff, ?Provider $provider): ?string
    {
        $user = $provider?->user;
        if (! self::on()) {
            return 'Filling in for partners is switched off.';
        }
        if (! $user || $user->status !== 'active') {
            return 'This partner account is not active.';
        }
        // Never a way into a team member's account.
        if (! in_array($user->role, ['customer', 'provider'], true) || $user->roleAssignments()->exists()) {
            return 'This account belongs to a team member.';
        }
        $places = self::businesses($provider)->pluck('model')->whenEmpty(fn ($c) => $c->push($provider));
        foreach ($places as $m) {
            if (! $staff->hasPermission(self::PERMISSION, self::scopeOf($m))) {
                return 'This partner has a business outside your area.';
            }
        }

        return null;
    }

    public static function start(User $staff, Provider $provider, string $kind, Model $business): void
    {
        abort_if(self::refusal($staff, $provider) !== null, 403);
        session([self::SESSION => ['provider' => $provider->id, 'staff' => $staff->id, 'kind' => $kind, 'business' => $business->getKey(), 'at' => now()->timestamp]]);
        \App\Services\ActivityLogger::logModel($staff, $provider, 'Started filling in details for a partner', ['business' => self::nameOf($business)]);
    }

    public static function stop(): void
    {
        session()->forget(self::SESSION);
    }

    public static function active(): bool
    {
        return session()->has(self::SESSION);
    }

    /** The partner this person is filling in for right now, or null when it ended or is no longer allowed. */
    public static function partner(User $staff): ?Provider
    {
        $s = session(self::SESSION);
        if (! is_array($s) || ($s['staff'] ?? null) !== $staff->id || ($s['at'] ?? 0) < now()->subHours(self::HOURS)->timestamp) {
            return null;
        }
        $provider = Provider::with('user')->find($s['provider'] ?? 0);

        return self::refusal($staff, $provider) === null ? $provider : null;
    }

    /** @return array{name: string, kind: string, pages: array{0: string, 1: string}[]}|null for the bar on the partner's screens */
    public static function bar(): ?array
    {
        if (self::staff() === null) {
            return null;
        }
        $s = session(self::SESSION);
        $class = self::KINDS[$s['kind'] ?? ''][2] ?? null;
        $b = $class ? $class::where('provider_id', $s['provider'])->find($s['business']) : null;

        return $b ? ['name' => self::nameOf($b), 'kind' => $s['kind'], 'pages' => self::pagesFor($s['kind'], $b)] : null;
    }

    // ── This request only ──

    public static function actAs(User $partner, User $staff, Request $request): void
    {
        app()->instance('fill-in.staff', $staff);
        Auth::setUser($partner);
    }

    /** The person really at the keyboard, while a partner's page is being filled in; null otherwise. */
    public static function staff(): ?User
    {
        return app()->bound('fill-in.staff') ? app('fill-in.staff') : null;
    }

    /** Back to the staff account before the session is written. */
    public static function finish(): void
    {
        if ($staff = self::staff()) {
            Auth::setUser($staff);
            app()->forgetInstance('fill-in.staff');
        }
    }
}
