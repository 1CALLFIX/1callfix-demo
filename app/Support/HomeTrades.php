<?php

namespace App\Support;

use App\Models\Setting;

/** The home-service categories (Electrical, Plumbing ...), kept by id so renaming one in Categories changes nothing. */
final class HomeTrades
{
    public const KEY = 'services.home_trade_category_ids';

    /** @return list<int> in display order; empty until "Home Repairs" has been split */
    public static function ids(): array
    {
        $ids = Setting::get(self::KEY, []);

        return array_values(array_map('intval', is_array($ids) ? $ids : (json_decode((string) $ids, true) ?: [])));
    }

    /** @param list<int> $ids */
    public static function remember(array $ids): void
    {
        Setting::set(self::KEY, json_encode($ids));
    }
}
