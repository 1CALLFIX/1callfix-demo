<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** Phase 24 (Marketplace Foundation) — self-referential taxonomy, module-scoped. See PHASE_24_MARKETPLACE_FOUNDATION_ARCHITECTURE.md §3. */
class MarketplaceCategory extends Model
{
    use SoftDeletes;

    use HasFactory;

    protected $table = 'marketplace_categories';

    protected $fillable = ['parent_id', 'module', 'name', 'slug', 'image', 'position', 'is_active', 'fresh_tab', 'fresh_sub'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (MarketplaceCategory $category) {
            // Owner link rule: a clean, readable slug; -2, -3 only on a repeat (never a random code).
            if (empty($category->slug)) {
                $base = Str::slug($category->name) ?: 'category';
                $slug = $base;
                for ($n = 2; static::withTrashed()->where('slug', $slug)->exists(); $n++) {
                    $slug = $base.'-'.$n;
                }
                $category->slug = $slug;
            }
        });
    }

    public function parent() { return $this->belongsTo(MarketplaceCategory::class, 'parent_id'); }
    public function children() { return $this->hasMany(MarketplaceCategory::class, 'parent_id'); }

    /**
     * For drop-downs (2026-11-05): each main category followed by its own sub-categories, keeping the list's order.
     * A sub-category whose main category is not in the list goes at the end.
     *
     * @param  iterable<MarketplaceCategory>  $categories
     * @return \Illuminate\Support\Collection<int, MarketplaceCategory>
     */
    public static function grouped(iterable $categories): \Illuminate\Support\Collection
    {
        $all = collect($categories)->values();
        $children = $all->whereNotNull('parent_id')->groupBy('parent_id');
        $out = collect();
        foreach ($all->whereNull('parent_id') as $parent) {
            $out->push($parent);
            $out = $out->concat($children->pull($parent->id, collect()));
        }

        return $out->concat($children->flatten(1))->values();
    }
    public function products() { return $this->hasMany(Product::class); }
}
