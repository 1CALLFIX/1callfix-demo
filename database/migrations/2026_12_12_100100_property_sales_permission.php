<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Property for sale (owner 2026-12-12): the team permission to check ownership papers, verify, send back or refuse a post
 * and handle reports (`property_sales.check`), given to Super Admin and every role that already approves people's posts
 * (franchise-scoped holders act only within their franchise; one holder's check is enough). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        if (! DB::table('permissions')->where('slug', 'property_sales.check')->exists()) {
            DB::table('permissions')->insert([
                'slug' => 'property_sales.check', 'label' => 'Property for sale: check the papers, verify or refuse a post, handle reports',
                'group' => 'Rental', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $permissionId = DB::table('permissions')->where('slug', 'property_sales.check')->value('id');
        $sourceId = DB::table('permissions')->where('slug', 'rental_items.manage')->value('id');
        $roleIds = DB::table('permission_role')->where('permission_id', $sourceId)->pluck('role_id')
            ->push(DB::table('roles')->where('slug', 'super_admin')->value('id'))->filter()->unique();
        foreach ($roleIds as $roleId) {
            if (! DB::table('permission_role')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('slug', 'property_sales.check')->value('id');
        if ($permissionId) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
