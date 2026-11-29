<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner 2026-11-29: Prime Silver's Appliance General Service and Home Service Credit are each worth ₹500, shown on
 * the membership page and counted in its "Worth up to" total; ₹500 is also the most each one takes off a booking
 * (owner chose "₹500 is also the limit": a ₹700 service costs the member ₹200). Data only. It sets the value only
 * where none is saved, so a value an admin already typed in Plans & Memberships is kept; down() clears only an
 * unchanged ₹500.
 */
return new class extends Migration
{
    private const SLUG = '1callfix-prime-silver';

    private const LABELS = ['Appliance General Service', 'Home Service Credit'];

    public function up(): void
    {
        $this->rows()->whereNull('monetary_value')->update(['monetary_value' => 500.00, 'updated_at' => now()]);
    }

    public function down(): void
    {
        $this->rows()->where('monetary_value', 500.00)->update(['monetary_value' => null, 'updated_at' => now()]);
    }

    private function rows()
    {
        $planId = DB::table('plans')->where('slug', self::SLUG)->value('id');

        return DB::table('plan_entitlements')->where('plan_id', $planId ?? 0)->whereIn('label', self::LABELS);
    }
};
