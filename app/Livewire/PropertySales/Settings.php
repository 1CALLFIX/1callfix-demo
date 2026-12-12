<?php

namespace App\Livewire\PropertySales;

use App\Livewire\MarketplaceOrders\Settings as ShopSettings;
use App\Support\PropertySaleSettings;

/** Admin → Property for sale → Settings: the Shop Settings page (same scopes, validation, audit log, Super Admin only) over PropertySaleSettings. */
class Settings extends ShopSettings
{
    protected function registry(): string
    {
        return PropertySaleSettings::class;
    }

    protected function pageTitle(): string
    {
        return 'Property for sale: settings';
    }
}
