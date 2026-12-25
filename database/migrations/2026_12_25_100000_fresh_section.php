<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fresh section (owner 2026-12-25): which shop categories are Fresh tabs, and each fresh shop's "Fresh today" day and
 * halal word. Only adds: nothing existing changes, and Fresh itself stays off until Super Admin switches it on.
 */
return new class extends Migration
{
    private const TABS = ['vegetables' => 'Vegetables', 'fruits' => 'Fruits', 'meat' => 'Meat', 'fish' => 'Fish & Prawns', 'eggs' => 'Eggs'];

    public function up(): void
    {
        Schema::table('marketplace_categories', function (Blueprint $table) {
            $table->string('fresh_tab', 20)->nullable()->index();
        });
        Schema::table('stores', function (Blueprint $table) {
            $table->date('fresh_on')->nullable();              // the day the shop tapped "Fresh today" (its own date)
            $table->boolean('is_halal')->default(false);
        });

        $parent = $this->add('Fresh', 'all', null, 900);
        $position = 1;
        foreach (self::TABS as $tab => $name) {
            $this->add($name, $tab, $parent, $position++);
        }
    }

    private function add(string $name, string $tab, ?int $parent, int $position): int
    {
        $base = \Illuminate\Support\Str::slug($name);
        $slug = $base;
        for ($n = 2; DB::table('marketplace_categories')->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return DB::table('marketplace_categories')->insertGetId([
            'module' => 'commerce', 'parent_id' => $parent, 'name' => $name, 'slug' => $slug, 'fresh_tab' => $tab,
            'position' => $position, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $ids = DB::table('marketplace_categories')->whereNotNull('fresh_tab')->pluck('id');
        DB::table('products')->whereIn('marketplace_category_id', $ids)->update(['marketplace_category_id' => null]);
        DB::table('marketplace_categories')->whereIn('id', $ids)->whereNotNull('parent_id')->delete();
        DB::table('marketplace_categories')->whereIn('id', $ids)->delete();
        Schema::table('marketplace_categories', function (Blueprint $table) {
            $table->dropIndex(['fresh_tab']);
            $table->dropColumn('fresh_tab');
        });
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['fresh_on', 'is_halal']);
        });
    }
};
