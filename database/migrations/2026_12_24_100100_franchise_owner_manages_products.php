<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner 2026-12-24: "super admin or franchise can add product images and can edit any options without any obstacles".
// The franchise owner role gets products.manage. Every product screen checks it at the product's own shop, so an owner
// only ever reaches the shops of their own franchise. Super Admin can untick it in Roles & Permissions. Data only.
return new class extends Migration
{
    public function up(): void
    {
        $ids = $this->ids();
        if ($ids && ! DB::table('permission_role')->where($ids)->exists()) {
            DB::table('permission_role')->insert($ids + ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if ($ids = $this->ids()) {
            DB::table('permission_role')->where($ids)->delete();
        }
    }

    private function ids(): ?array
    {
        $role = DB::table('roles')->where('slug', 'franchise_owner')->value('id');
        $permission = DB::table('permissions')->where('slug', 'products.manage')->value('id');

        return $role && $permission ? ['role_id' => $role, 'permission_id' => $permission] : null;
    }
};
