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
    public static function newProductWaits(Store $store, array $scope, ?string $name = null, ?int $catalogItemId = null): bool
    {
        if (! MarketplaceSettings::on('marketplace.seller_products_need_approval', $scope)) {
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

    /** Admin → Products: an admin approved a waiting product, or took a live one down. */
    public static function recordAdminChange(Product $product, bool $wasApproved, User $admin): void
    {
        if (! $wasApproved && $product->is_approved) {
            $product->forceFill(['approved_by' => $admin->id, 'approved_at' => now(), 'refused_at' => null])->saveQuietly();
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
