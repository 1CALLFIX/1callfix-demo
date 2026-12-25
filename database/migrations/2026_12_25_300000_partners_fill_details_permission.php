<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Fill in for them" (owner 2026-12-25): the permission to add a partner and fill in their details for them. Given to
 * Super Admin, the franchise owner and the zone / city / country admins; each only ever reaches their own area. Super
 * Admin can change it in Roles & Permissions. Idempotent, data only.
 */
return new class extends Migration
{
    private const SLUG = 'partners.fill_details';

    public function up(): void
    {
        $now = now();
        if (! DB::table('permissions')->where('slug', self::SLUG)->exists()) {
            DB::table('permissions')->insert(['slug' => self::SLUG, 'label' => 'Add a partner and fill in their details for them', 'group' => 'Partners', 'created_at' => $now, 'updated_at' => $now]);
        }
        $id = DB::table('permissions')->where('slug', self::SLUG)->value('id');
        foreach (DB::table('roles')->whereIn('slug', ['super_admin', 'country_admin', 'city_admin', 'zone_admin', 'franchise_owner'])->pluck('id') as $role) {
            if (! DB::table('permission_role')->where('role_id', $role)->where('permission_id', $id)->exists()) {
                DB::table('permission_role')->insert(['role_id' => $role, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        if ($id = DB::table('permissions')->where('slug', self::SLUG)->value('id')) {
            DB::table('permission_role')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
