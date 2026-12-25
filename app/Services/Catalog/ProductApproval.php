<?php

namespace App\Services\Catalog;

use App\Models\CatalogItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Support\MarketplaceSettings;

/**
 * Owner 2026-12-05 ("Trusted shops skip"): when does a NEW seller product wait for an admin? Before this every new
 * product waited (Shop Settings switch). Now, with the switch on:
 *  - a product picked from the 1CallFix master list, its name unchanged, shows at once (the name is already checked);
 *  - a trusted shop's products show at once: an admin approved at least `marketplace.trusted_shop_after` of its
 *    products by hand and refused or took down none of them;
 *  - anything else waits, as before. Blocked words are refused before any of this.
 * An admin can still hide any product. Changes to a LIVE product (new name, photos …) still wait (PendingChangeService).
 */
class ProductApproval
{
    /**
     * Does this shop's work wait for an admin at all? Not when Shop Settings' switch is off, and not for a Fresh shop while
     * Fresh Settings → "Items go on sale at once" is on (owner 2026-12-25: "whatever items he will add it will be shown for
     * sale"). Blocked words are still refused, and an item an admin took down stays down.
     */
    public static function required(Store $store, array $scope): bool
    {
        return MarketplaceSettings::on('marketplace.seller_products_need_approval', $scope)
            && ! ($store->isFreshShop() && \App\Support\FreshSettings::on('fresh.items_at_once', $scope));
    }

    public static function newProductWaits(Store $store, array $scope, ?string $name = null, ?int $catalogItemId = null): bool
    {
        if (! self::required($store, $scope)) {
            return false;
        }
        if ($name !== null && self::isFromOurList($name, $catalogItemId)) {
            return false;
        }

        return ! self::isTrusted($store, $scope);
    }

    /** The name is the master-list item's own (checked on the server: the list row the seller sends is not trusted). */
    public static function isFromOurList(string $name, ?int $catalogItemId): bool
    {
        if (! $catalogItemId) {
            return false;
        }
        $item = CatalogItem::query()->whereKey($catalogItemId)->first(['name']);

        return $item !== null && mb_strtolower(trim($item->name)) === mb_strtolower(trim($name));
    }

    public static function isTrusted(Store $store, array $scope): bool
    {
        $needed = (int) MarketplaceSettings::get('marketplace.trusted_shop_after', $scope);
        if ($needed < 1) {
            return false;
        }
        $products = Product::withTrashed()->where('store_id', $store->id);
        if ((clone $products)->whereNotNull('refused_at')->exists()) {
            return false;
        }

        return (clone $products)->whereNotNull('approved_by')->count() >= $needed;
    }

    /**
     * Owner 2026-12-06 ("Instantly if checks pass", Shop Settings switch): a new product that still waits after the
     * rules above is checked by the server at once; if every check passes it shows to customers now (no person), else
     * it waits for an admin with the reasons in plain words. Run again when the seller edits a waiting product (adds a
     * photo …) and when an admin approves the shop. Never for a product an admin refused or took down.
     */
    public static function settle(Product $product, ?Store $store = null, ?array $scope = null): void
    {
        if ($product->is_approved || $product->refused_at !== null) {
            return;
        }
        $store ??= $product->store;
        $scope ??= self::scopeOf($store);
        if (! MarketplaceSettings::on('marketplace.auto_approve_checked', $scope)) {
            $product->forceFill(['wait_reason' => null])->saveQuietly();

            return;
        }
        $reasons = self::checkFails($product, $store, $scope);
        if ($reasons === []) {
            $product->forceFill(['is_approved' => true, 'auto_approved_at' => now(), 'wait_reason' => null])->saveQuietly();
            \App\Services\ActivityLogger::logModel(null, $product, 'Product approved by the automatic checks');

            return;
        }
        $product->forceFill(['wait_reason' => mb_substr(implode('; ', $reasons), 0, 255)])->saveQuietly();
    }

    /** The settings scope of a shop (the same as the seller pages' shopScope). */
    public static function scopeOf(Store $store): array
    {
        return array_filter([
            'zone_id' => $store->zone_id, 'franchise_id' => $store->franchise_id,
            'city_id' => $store->franchise?->city_id, 'country_id' => $store->franchise?->country_id,
        ]);
    }

    /** @return list<string> why a person must look first; empty = every check passed */
    public static function checkFails(Product $product, Store $store, array $scope): array
    {
        $fails = [];
        if ($store->approval_status !== 'approved' || ! $store->is_active) {
            $fails[] = 'the shop is not approved yet';
        }
        if (array_filter((array) $product->images) === []) {
            $fails[] = 'no photo yet';
        }
        $text = implode(' ', array_filter([$product->name, $product->description, $product->brand, $product->model,
            json_encode([$product->highlights, $product->details, $product->faqs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]));
        if (self::hasContactDetails($text)) {
            $fails[] = 'a phone number, link or email in the name or description';
        }
        $max = (float) MarketplaceSettings::get('marketplace.auto_approve_max_price', $scope);
        if ((float) $product->price <= 0) {
            $fails[] = 'no price';
        } elseif ($max > 0 && (float) $product->price > $max) {
            $fails[] = 'price above ₹'.number_format($max);
        }
        if ((float) $product->discount_percent > 90) {
            $fails[] = 'discount above 90%';
        }
        if ($product->needs_prescription || $store->shop_type === 'pharmacy') {
            $fails[] = 'a medicine';
        }
        if (Product::withTrashed()->where('store_id', $store->id)->where('refused_at', '>=', now()->subDays(30))->exists()) {
            $fails[] = 'a product of this shop was refused in the last 30 days';
        }

        return $fails;
    }

    /** A phone number, website or email: sellers must not take customers off the app (spaces and dashes are ignored). */
    public static function hasContactDetails(string $text): bool
    {
        $joined = preg_replace('/(?<=\d)[\s\-.()]+(?=\d)/u', '', $text) ?? $text;

        return preg_match('/(?<!\d)(?:\+?91|0)?[6-9]\d{9}(?!\d)/', $joined) === 1
            || preg_match('~https?://|www\.|\b[a-z0-9-]+\.(?:com|in|net|org|co|shop|store|app|link|me|io|xyz|site|online)\b~i', $text) === 1
            || preg_match('/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $text) === 1;
    }

    /** Admin → Products: a person looked at a product the checks approved ("Checked ✓"); it now counts as hand-approved. */
    public static function confirmChecked(Product $product, User $admin): void
    {
        if ($product->is_approved && $product->auto_approved_at !== null && $product->approved_by === null) {
            $product->forceFill(['approved_by' => $admin->id, 'approved_at' => now()])->saveQuietly();
            // It now counts towards a field associate's "10 products" reward: write it now, not at the daily sync.
            $store = Store::query()->whereKey($product->store_id)->whereNotNull('field_associate_id')->whereNotNull('approved_at')->first();
            if ($store) {
                rescue(fn () => app(\App\Services\FieldAssociates\FieldAssociateTracker::class)->syncStore($store));
            }
        }
    }

    /** Admin → Products: an admin approved a waiting product, or took a live one down. */
    public static function recordAdminChange(Product $product, bool $wasApproved, User $admin): void
    {
        if (! $wasApproved && $product->is_approved) {
            $product->forceFill(['approved_by' => $admin->id, 'approved_at' => now(), 'refused_at' => null, 'wait_reason' => null])->saveQuietly();
        } elseif ($wasApproved && ! $product->is_approved) {
            $product->forceFill(['refused_at' => now()])->saveQuietly();
        }
    }

    /** Admin → Products: an admin archived a product that was still waiting, i.e. refused it. */
    public static function recordRefusal(Product $product): void
    {
        if (! $product->is_approved) {
            $product->forceFill(['refused_at' => now()])->saveQuietly();
        }
    }
}
