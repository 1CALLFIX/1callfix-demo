<?php

namespace App\Support;

use App\Models\MarketplaceCategory;
use App\Models\Store;

/**
 * Owner 2026-12-06: "a grocery shop, clothing store and electronics shop should not see the same complicated form".
 * Each kind of shop sees only the few details that matter for it, in this order, first on the Add a product form;
 * everything else is under "More details (optional)". A shop picks its kind once (one tap, Products page or Shop
 * details); an admin can change it in Admin → Stores. A new kind of shop is one more entry here.
 *
 * Form parts: name | size (amount + unit) | sizes + colours (clothing choices) | brand + model + warranty |
 * category | prescription | price | stock.
 *
 * Pharmacy stays closed (owner 2026-12-06: "build it, keep it closed"): sellers cannot pick it and an admin cannot
 * approve a pharmacy shop until Shop Settings → "Pharmacy shops can open" is on, after legal advice.
 */
final class ShopTypes
{
    public const TYPES = [
        'grocery' => [
            'label' => 'Grocery / kirana', 'te' => 'కిరాణా', 'icon' => '🛒', 'colour' => 'emerald',
            'fields' => ['name', 'size', 'price', 'stock'],
            'units' => ['g', 'kg', 'ml', 'L', 'piece', 'pack'],
            'example' => 'Aashirvaad atta, 5 kg, 250 rupees, 10 pieces',
            'categories' => ['Grocery'],
        ],
        // Fresh section (owner 2026-12-25): offered only while Fresh Settings → "Fresh shops can join" is on.
        'meat' => [
            'label' => 'Meat, chicken & fish', 'te' => 'మాంసం, చికెన్, చేపలు', 'icon' => '🥩', 'colour' => 'red',
            'fields' => ['name', 'fresh_tab', 'packs', 'price', 'stock'],
            'example' => 'Mutton curry cut, 900 rupees a kg',
            'categories' => ['Meat'],
            'closed_unless' => 'fresh.shops_can_join',
        ],
        'produce' => [
            'label' => 'Fruits & vegetables', 'te' => 'పండ్లు, కూరగాయలు', 'icon' => '🥕', 'colour' => 'lime',
            'fields' => ['name', 'fresh_tab', 'packs', 'price', 'stock'],
            'example' => 'Tomato, 40 rupees a kg',
            'categories' => ['Vegetables'],
            'closed_unless' => 'fresh.shops_can_join',
        ],
        'clothing' => [
            'label' => 'Clothing & footwear', 'te' => 'బట్టలు', 'icon' => '👕', 'colour' => 'pink',
            'fields' => ['name', 'sizes', 'colours', 'price', 'stock'],
            'sizes' => ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'Free size'],
            'colours' => ['Black', 'White', 'Red', 'Blue', 'Green', 'Yellow', 'Pink', 'Grey', 'Brown'],
            'example' => 'Cotton shirt, 499 rupees, 5 pieces',
            'categories' => ['Clothing'],
        ],
        'electronics' => [
            'label' => 'Electronics & mobiles', 'te' => 'ఎలక్ట్రానిక్స్', 'icon' => '📱', 'colour' => 'blue',
            'fields' => ['brand', 'model', 'warranty', 'price', 'stock'],
            'warranties' => ['No warranty', '6 months', '1 year', '2 years', '3 years'],
            'example' => 'Samsung Galaxy A15, 1 year warranty, 13999 rupees, 3 pieces',
            'categories' => ['Electronics'],
        ],
        'beauty' => [
            'label' => 'Beauty & cosmetics', 'te' => 'బ్యూటీ', 'icon' => '💄', 'colour' => 'fuchsia',
            'fields' => ['name', 'size', 'price', 'stock'],
            'units' => ['ml', 'g', 'piece', 'pack'],
            'example' => 'Lakme face cream, 50 g, 299 rupees, 6 pieces',
            'categories' => ['Beauty'],
        ],
        'furniture' => [
            'label' => 'Furniture & home', 'te' => 'ఫర్నిచర్', 'icon' => '🛋️', 'colour' => 'amber',
            'fields' => ['name', 'category', 'price', 'stock'],
            'example' => 'Teak wood sofa set, 24999 rupees, 2 pieces',
            'categories' => ['Furniture'],
        ],
        'general' => [
            'label' => 'General store', 'te' => 'జనరల్ స్టోర్', 'icon' => '🏪', 'colour' => 'violet',
            'fields' => ['name', 'category', 'price', 'stock'],
            'example' => 'Titan watch, 2500 rupees, 3 pieces',
            'categories' => [],
        ],
        'pharmacy' => [
            'label' => 'Pharmacy', 'te' => 'మెడికల్ షాప్', 'icon' => '💊', 'colour' => 'teal',
            'fields' => ['name', 'prescription', 'price', 'stock'],
            'example' => 'Dolo 650, strip of 15, 30 rupees, 20 pieces',
            'categories' => ['Pharmacy and Health'],
            'closed_unless' => 'marketplace.pharmacy_open',
        ],
    ];

    /** The kind of a shop; a shop that has not chosen yet gets the general form. */
    public static function of(?Store $store): string
    {
        $type = $store?->shop_type;

        return isset(self::TYPES[$type]) ? $type : 'general';
    }

    public static function get(string $type): array
    {
        return self::TYPES[$type] ?? self::TYPES['general'];
    }

    public static function fields(string $type): array
    {
        return self::get($type)['fields'];
    }

    public static function has(string $type, string $field): bool
    {
        return in_array($field, self::fields($type), true);
    }

    public static function isOpen(string $type): bool
    {
        $switch = self::TYPES[$type]['closed_unless'] ?? null;

        if ($switch !== null && str_starts_with($switch, 'fresh.')) {
            return FreshSettings::on($switch);
        }

        return $switch === null || MarketplaceSettings::on($switch);
    }

    /** The kinds a seller can pick themselves (a closed kind is shown as "Opening soon"). */
    public static function pickable(): array
    {
        return array_keys(array_filter(self::TYPES, fn ($t, $key) => self::isOpen($key), ARRAY_FILTER_USE_BOTH));
    }

    /** The shop's own main category (e.g. Clothing for a clothing shop), preselected on the form; null if none is live. */
    public static function defaultCategoryId(Store $store): ?int
    {
        $names = self::get(self::of($store))['categories'];
        if ($names === []) {
            return null;
        }

        if (Fresh::isKind($store->shop_type)) {
            return MarketplaceCategory::query()->where('is_active', true)->where('fresh_tab', Fresh::KINDS[$store->shop_type][0])->orderByRaw('fresh_sub is null')->orderBy('position')->value('id');
        }

        return MarketplaceCategory::query()->where('module', $store->module)->where('is_active', true)->whereNull('parent_id')
            ->whereIn('name', $names)->value('id');
    }

    /** The units this kind of shop sells in, only those Shop Settings allows. */
    public static function units(string $type): array
    {
        $allowed = MarketplaceSettings::lines('marketplace.product_units');
        $own = self::get($type)['units'] ?? $allowed;

        return array_values(array_filter($own, fn ($u) => in_array($u, $allowed, true))) ?: $allowed;
    }
}
