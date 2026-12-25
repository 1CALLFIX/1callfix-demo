<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Fresh sub-categories (owner 2026-12-25, "with all the categories, sub-categories, items"): Mutton and Chicken under Meat,
 * Fish and Prawns under Fish & Prawns. Each is on/off in Admin → Marketplace Categories. Only adds.
 */
return new class extends Migration
{
    private const SUBS = ['meat' => ['mutton' => 'Mutton', 'chicken' => 'Chicken'], 'fish' => ['fish' => 'Fish', 'prawns' => 'Prawns']];

    public function up(): void
    {
        Schema::table('marketplace_categories', function (Blueprint $table) {
            $table->string('fresh_sub', 20)->nullable();
        });
        foreach (self::SUBS as $tab => $subs) {
            $parent = DB::table('marketplace_categories')->where('fresh_tab', $tab)->orderBy('id')->value('id');
            if ($parent === null) {
                continue;
            }
            $position = 1;
            foreach ($subs as $key => $name) {
                $base = Str::slug($name);
                $slug = $base;
                for ($n = 2; DB::table('marketplace_categories')->where('slug', $slug)->exists(); $n++) {
                    $slug = $base.'-'.$n;
                }
                DB::table('marketplace_categories')->insert([
                    'module' => 'commerce', 'parent_id' => $parent, 'name' => $name, 'slug' => $slug, 'fresh_tab' => $tab, 'fresh_sub' => $key,
                    'position' => $position++, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Items go back to the tab they were in, so nothing is lost.
        foreach (DB::table('marketplace_categories')->whereNotNull('fresh_sub')->get(['id', 'parent_id']) as $c) {
            DB::table('products')->where('marketplace_category_id', $c->id)->update(['marketplace_category_id' => $c->parent_id]);
            DB::table('marketplace_categories')->where('id', $c->id)->delete();
        }
        Schema::table('marketplace_categories', function (Blueprint $table) {
            $table->dropColumn('fresh_sub');
        });
    }
};
