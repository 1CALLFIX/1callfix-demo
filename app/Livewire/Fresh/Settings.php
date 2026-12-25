<?php

namespace App\Livewire\Fresh;

use App\Livewire\MarketplaceOrders\Settings as ShopSettings;
use App\Support\FreshSettings;

/** Admin → Shop → Fresh Settings: the Shop Settings page (same scopes, checks, audit log, Super Admin only) over FreshSettings. */
class Settings extends ShopSettings
{
    protected function registry(): string
    {
        return FreshSettings::class;
    }

    protected function pageTitle(): string
    {
        return 'Fresh Settings';
    }
}
