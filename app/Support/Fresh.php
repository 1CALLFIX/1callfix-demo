<?php

namespace App\Support;

use App\Models\City;
use App\Models\Franchise;
use App\Models\MarketplaceCategory;
use App\Models\Product;
use App\Models\Store;
use App\Support\Seo\CityModules;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fresh section (owner 2026-12-25): vegetables, fruits, meat, fish and eggs from local shops, on top of the ordinary shop
 * (same seller app, cart, payments and riders). Off until Super Admin switches it on (FreshSettings).
 */
final class Fresh
{
    /** Kinds of shop (ShopTypes) that exist only for Fresh => the tabs they sell in. */
    public const KINDS = [
        'produce' => ['vegetables', 'fruits'],
        'meat' => ['meat', 'fish', 'eggs'],
    ];

    /** tab => look. The order here is the order customers see. Words: SiteText fresh.tab.*. */
    public const TABS = [
        'vegetables' => ['icon' => '🥕', 'colour' => '#4D7C0F', 'soft' => '#F7FEE7'],
        'fruits' => ['icon' => '🍎', 'colour' => '#C2410C', 'soft' => '#FFF7ED'],
        'meat' => ['icon' => '🥩', 'colour' => '#B91C1C', 'soft' => '#FFF1F2'],
        'fish' => ['icon' => '🐟', 'colour' => '#0369A1', 'soft' => '#F0F9FF'],
        'eggs' => ['icon' => '🥚', 'colour' => '#A16207', 'soft' => '#FEFCE8'],
    ];

    /** Only a meat shop may sell in these, and they stay out of general product lists. */
    public const MEAT_TABS = ['meat', 'fish'];

    /** Packs a seller taps, by how the item is sold: choice name => [value => how much of 1 kg / 1 piece]. */
    public const PACKS = [
        'weight' => ['name' => 'Weight', 'values' => ['250 g' => 0.25, '500 g' => 0.5, '1 kg' => 1, '2 kg' => 2], 'start' => ['250 g', '500 g', '1 kg']],
        'piece' => ['name' => 'Pieces', 'values' => ['1 piece' => 1, '2 pieces' => 2, '4 pieces' => 4, '6 pieces' => 6, '12 pieces' => 12, '30 pieces' => 30], 'start' => ['1 piece']],
    ];

    public static function isKind(?string $shopType): bool
    {
        return $shopType !== null && isset(self::KINDS[$shopType]);
    }

    // ── switches ────────────────────────────────────────────────────────

    /** @return array{zones: list<int>, franchises: list<int>, live: bool} where Fresh (and, when given, one more switch) is on */
    public static function scopesIn(City $city, ?string $also = null): array
    {
        return CityModules::freshScopesIn($city, $also);
    }

    public static function liveIn(City $city): bool
    {
        return CityModules::freshLiveIn($city);
    }

    /** The main switch where this shop is. */
    public static function onFor(Store $store): bool
    {
        return FreshSettings::on('fresh.enabled', $store->settingsScope());
    }

    /** A fresh shop that customers may not see or buy from now: Fresh is off here, or its FSSAI number is missing. */
    public static function blocks(Store $store): bool
    {
        return self::isKind($store->shop_type) && (! self::onFor($store) || $store->missingFssai());
    }

    /**
     * Hides those same shops from a store query. Called by Store::scopeSellable(), so shop pages, search, the cart and the
     * API all follow the switch. With no fresh shop on the platform it changes nothing.
     */
    public static function gate(Builder $query): Builder
    {
        $places = Store::query()->whereIn('shop_type', array_keys(self::KINDS))->select('franchise_id', 'zone_id')->distinct()->get();
        if ($places->isEmpty()) {
            return $query;
        }
        $franchises = Franchise::query()->whereIn('id', $places->pluck('franchise_id'))->get(['id', 'city_id', 'country_id'])->keyBy('id');
        $open = ['free' => [], 'fssai' => []];
        foreach ($places as $p) {
            $f = $franchises->get($p->franchise_id);
            $scope = array_filter(['zone_id' => $p->zone_id, 'franchise_id' => $p->franchise_id, 'city_id' => $f?->city_id, 'country_id' => $f?->country_id]);
            if (FreshSettings::on('fresh.enabled', $scope)) {
                $open[FreshSettings::on('fresh.fssai_required', $scope) ? 'fssai' : 'free'][] = $p;
            }
        }
        $col = fn (string $c) => $query->getModel()->qualifyColumn($c);

        return $query->where(function ($q) use ($open, $col) {
            $q->whereNull($col('shop_type'))->orWhereNotIn($col('shop_type'), array_keys(self::KINDS));
            foreach ($open as $rule => $list) {
                if ($list === []) {
                    continue;
                }
                $zones = array_values(array_filter(array_map(fn ($p) => $p->zone_id, $list)));
                $noZone = array_map(fn ($p) => $p->franchise_id, array_filter($list, fn ($p) => $p->zone_id === null));
                $q->orWhere(fn ($w) => $w
                    ->where(fn ($z) => $z->whereIn($col('zone_id'), $zones)->orWhere(fn ($n) => $n->whereNull($col('zone_id'))->whereIn($col('franchise_id'), $noZone)))
                    ->when($rule === 'fssai', fn ($w) => $w->whereRaw('LENGTH('.$w->getQuery()->getGrammar()->wrap($col('fssai_number')).') = 14')));
            }
        });
    }

    // ── what customers see ──────────────────────────────────────────────

    /** Items on sale in one tab, in this city, from shops where Fresh and that tab are on. */
    public static function products(City $city, string $tab): Builder
    {
        $stores = CityModules::whereFreshOn(\App\Livewire\Customer\Shop\Home::publicStoresIn($city), $city, 'fresh.tab.'.$tab);

        return Product::query()->where('is_active', true)->where('is_approved', true)
            ->whereIn('marketplace_category_id', MarketplaceCategory::query()->where('fresh_tab', $tab)->where('is_active', true)->select('id'))
            ->whereIn('store_id', $stores->select('stores.id'));
    }

    /** The tabs that are on and have something to buy. @return list<string> */
    public static function tabsIn(City $city): array
    {
        if (! self::liveIn($city)) {
            return [];
        }

        return array_values(array_filter(array_keys(self::TABS), fn ($tab) => self::products($city, $tab)->exists()));
    }

    /** The tabs Home may show: none until Fresh is ready for Home (see fresh.home_needs_veg). @return list<string> */
    public static function homeTabs(City $city): array
    {
        $tabs = self::tabsIn($city);

        return self::waitsForVeg($city) && array_intersect($tabs, self::KINDS['produce']) === [] ? [] : $tabs;
    }

    /** Waiting is on in every live area of the city (one area that does not wait is enough to show). */
    private static function waitsForVeg(City $city): bool
    {
        return ! CityModules::freshScopesIn($city, 'fresh.home_needs_veg', '0')['live'];
    }

    /** Fresh shops with something to buy, open now. */
    public static function openCountIn(City $city): int
    {
        return Store::query()->where('is_open', true)->whereIn('id', collect(self::tabsIn($city))
            ->flatMap(fn ($tab) => self::products($city, $tab)->distinct()->pluck('store_id'))->unique())->count();
    }

    /** A tab's picture: the category photo Super Admin uploaded, else a photo of something on sale in it, else null (its icon). */
    public static function tabImage(City $city, string $tab): ?string
    {
        $own = MarketplaceCategory::query()->where('fresh_tab', $tab)->whereNotNull('image')->value('image');
        if ($own) {
            return Product::photoUrl($own);
        }

        return self::products($city, $tab)->whereNotNull('images')->where('stock', '>', 0)->latest('id')->limit(5)->get()
            ->map(fn (Product $p) => $p->image_urls[0] ?? null)->filter()->first();
    }

    /** Keeps meat and fish out of a general product list (they are in Fresh, in search and on the shop's own page). */
    public static function withoutMeat(Builder $products): Builder
    {
        $ids = MarketplaceCategory::query()->whereIn('fresh_tab', self::MEAT_TABS)->pluck('id');

        return $ids->isEmpty() ? $products : $products->where(fn ($q) => $q->whereNull('marketplace_category_id')->orWhereNotIn('marketplace_category_id', $ids));
    }

    // ── sellers ─────────────────────────────────────────────────────────

    /** The categories this shop may pick: its own tabs for a fresh shop; no meat for others, and no Fresh at all until shops can join. */
    public static function offeredTo(Builder $categories, Store $store): Builder
    {
        if (self::isKind($store->shop_type)) {
            return $categories->whereIn('fresh_tab', self::KINDS[$store->shop_type]);
        }
        if (! FreshSettings::on('fresh.shops_can_join')) {
            return $categories->whereNull('fresh_tab');
        }

        return $categories->where(fn ($q) => $q->whereNull('fresh_tab')->orWhereNotIn('fresh_tab', self::MEAT_TABS));
    }

    /** 'weight' | 'piece' for an item sold in Fresh packs, else null. */
    public static function soldBy(Product $product): ?string
    {
        foreach (self::PACKS as $by => $pack) {
            if ($product->option_names === [$pack['name']]) {
                return $by;
            }
        }

        return null;
    }

    public static function packPrice(string $by, string $pack, float $price): ?float
    {
        $of = self::PACKS[$by]['values'][$pack] ?? null;

        return $of === null ? null : max(1.0, (float) round($price * $of));
    }

    /** One price rules all packs: called whenever a fresh shop's product price changes, wherever it was changed. */
    public static function reprice(Product $product): void
    {
        $by = self::soldBy($product);
        if ($by === null || ! self::isKind($product->store?->shop_type)) {
            return;
        }
        foreach ($product->variants()->get() as $variant) {
            $price = self::packPrice($by, (string) ($variant->options[self::PACKS[$by]['name']] ?? ''), (float) $product->price);
            if ($price !== null) {
                $variant->update(['price_override' => $price]);
            }
        }
    }
}
