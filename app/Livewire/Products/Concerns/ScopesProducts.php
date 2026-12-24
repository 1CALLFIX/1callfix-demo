<?php

namespace App\Livewire\Products\Concerns;

use App\Models\Product;
use App\Models\Store;
use App\Services\AuthorizationService;

/** Which products and shops an admin may work on: products.manage at the product's own shop (franchise, zone, city…). */
trait ScopesProducts
{
    protected function scopedProductsQuery()
    {
        return app(AuthorizationService::class)
            ->scopeQuery(Product::query(), auth()->user(), 'products.manage', [
                'zone_id' => 'store.zone_id', 'franchise_id' => 'store.franchise_id',
                'city_id' => 'store.franchise.city_id', 'country_id' => 'store.franchise.country_id',
            ])
            ->with(['store', 'category']);
    }

    protected function scopedStoresQuery()
    {
        return app(AuthorizationService::class)->scopeQuery(Store::query(), auth()->user(), 'products.manage', [
            'zone_id' => 'zone_id', 'franchise_id' => 'franchise_id',
            'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id',
        ]);
    }
}
