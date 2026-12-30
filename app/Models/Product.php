<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** Phase 24 (Marketplace Foundation) — the catalog listing. `stock` is authoritative only when the product has no active variants (see ProductVariant). */
class Product extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'products';

    /** The most photos one product can have, on every screen and import (owner 2026-12-24, was 5). */
    public const MAX_PHOTOS = 8;

    protected $fillable = [
        'external_id', 'store_id', 'marketplace_category_id', 'name', 'slug', 'description', 'images',
        'highlights', 'details', 'faqs', // the richer product page (2026-12-24)
        'price', 'tax_percent', 'discount_percent', 'stock', 'maximum_cart_quantity',
        'option_names', 'unit_value', 'unit',
        'is_approved', 'is_active',
        'food_type', 'out_of_stock_until', // Food F1
        // Shop types (2026-12-06): the electronics and pharmacy forms, and how long adding took and which way.
        'brand', 'model', 'warranty', 'needs_prescription', 'add_seconds', 'added_via',
    ];

    protected $casts = [
        'images' => 'array',
        'highlights' => 'array',
        'details' => 'array',
        'faqs' => 'array',
        'option_names' => 'array',
        'is_approved' => 'boolean',
        'is_active' => 'boolean',
        'out_of_stock_until' => 'datetime',
        // Trusted shops (2026-12-05): set only by ProductApproval, never filled from a form.
        'approved_at' => 'datetime',
        'refused_at' => 'datetime',
        'auto_approved_at' => 'datetime', // set only by ProductApproval::settle (2026-12-06)
        'needs_prescription' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Product $product) {
            // Link rule: a clean, readable slug; -2, -3 only on collision (never a random suffix).
            if (empty($product->slug)) {
                $base = Str::slug($product->name) ?: 'product';
                $slug = $base;
                for ($n = 2; static::withTrashed()->where('slug', $slug)->exists(); $n++) {
                    $slug = $base.'-'.$n;
                }
                $product->slug = $slug;
            }
        });
    }

    /** Public URLs of the product photos (stored paths on the public disk, or full URLs from a CSV import). */
    public function getImageUrlsAttribute(): array
    {
        return collect($this->images ?? [])->filter()->map(fn ($path) => self::photoUrl($path))->values()->all();
    }

    /** A stored photo path (public disk) or a full URL from a CSV import, as a URL. */
    public static function photoUrl(string $path): string
    {
        return Str::startsWith($path, ['http://', 'https://', '//', 'data:'])
            ? $path
            : \Illuminate\Support\Facades\Storage::disk('public')->url($path);
    }

    /**
     * Field associates (release A, 2026-11-24): the 10th approved product or menu item of a shop an associate signed up
     * earns their "10 products" reward on the spot (the daily sync and the pages catch anything missed).
     */
    protected static function booted(): void
    {
        static::saved(function (Product $product) {
            // Fresh (2026-12-25): one price for 1 kg / 1 piece rules every pack, wherever the price was changed.
            if (! $product->wasRecentlyCreated && $product->wasChanged('price') && ! empty($product->option_names)) {
                \App\Support\Fresh::reprice($product);
            }
            if ($product->is_approved && $product->is_active && ($product->wasRecentlyCreated || $product->wasChanged(['is_approved', 'is_active']))) {
                $store = Store::query()->whereKey($product->store_id)->whereNotNull('field_associate_id')->whereNotNull('approved_at')->first();
                if ($store) {
                    rescue(fn () => app(\App\Services\FieldAssociates\FieldAssociateTracker::class)->syncStore($store));
                }
            }
        });
    }

    /**
     * Field associates' "10 products" reward (money): a product the automatic checks approved counts only once a person
     * looked at it (Admin → Products → "Checked ✓"), so nobody earns a reward on unchecked products (2026-12-06).
     */
    public function scopeCountsForReward($query)
    {
        return $query->where(fn ($q) => $q->whereNull('auto_approved_at')->orWhereNotNull('approved_by'));
    }

    public function store() { return $this->belongsTo(Store::class); }
    public function category() { return $this->belongsTo(MarketplaceCategory::class, 'marketplace_category_id'); }
    public function variants() { return $this->hasMany(ProductVariant::class); }
    public function activeVariants() { return $this->hasMany(ProductVariant::class)->where('is_active', true)->orderBy('id'); }
    public function productReviews() { return $this->hasMany(ProductReview::class); }
    public function addOnGroups() { return $this->belongsToMany(AddOnGroup::class, 'product_add_on_group')->withPivot('position')->orderByPivot('position'); }

    /** Food F1: the seller marked it "sold out" until a time (end of today by default). */
    public function isSoldOutNow(?\Carbon\CarbonInterface $at = null): bool
    {
        return $this->out_of_stock_until !== null && $this->out_of_stock_until->gt($at ?? now());
    }

    /**
     * Product choices 2026-11-02: does the customer pick a choice (size, colour, portion…) before adding it?
     * Only when the product has choice types and at least one combination on sale.
     */
    public function hasChoices(): bool
    {
        if (empty($this->option_names)) {
            return false;
        }

        return $this->relationLoaded('activeVariants') ? $this->activeVariants->isNotEmpty() : $this->activeVariants()->exists();
    }

    /** The visitor's Sort (App\Support\ListSort) by what the card shows: after the discount, the lowest choice on sale. */
    public function scopeSorted($query, string $sort, string $otherwise)
    {
        $price = '(coalesce((select min(coalesce(v.price_override, products.price)) from product_variants v where v.product_id = products.id and v.is_active = 1'
            .' and (v.stock > 0 or not exists (select 1 from product_variants w where w.product_id = products.id and w.is_active = 1 and w.stock > 0))), products.price)'
            .' * (100 - coalesce(products.discount_percent, 0)))';

        return match ($sort) {
            'new' => $query->latest('products.id'),
            'cheap' => $query->orderByRaw($price)->orderBy('products.id'),
            'high' => $query->orderByRaw($price.' desc')->orderBy('products.id'),
            default => $query->orderBy($otherwise),
        };
    }

    /** The lowest price among the choices on sale (for "From ₹…"), or the product's own price. */
    public function fromPrice(): float
    {
        if (! $this->hasChoices()) {
            return $this->effective_price;
        }
        $this->loadMissing('activeVariants');
        $inStock = $this->activeVariants->where('stock', '>', 0);

        return (float) ($inStock->isNotEmpty() ? $inStock : $this->activeVariants)->each->setRelation('product', $this)
            ->map(fn (ProductVariant $v) => $v->effectivePrice())->min();
    }

    /** Do the choices on sale have different prices? ("From ₹…" only then.) */
    public function choicePricesDiffer(): bool
    {
        if (! $this->hasChoices()) {
            return false;
        }
        $this->loadMissing('activeVariants');

        return $this->activeVariants->map(fn (ProductVariant $v) => $v->price_override === null ? null : (string) (float) $v->price_override)
            ->unique()->count() > 1;
    }

    /** The product's stock is the total of its active choices (so lists, badges and search engines stay right). */
    public function syncStockFromChoices(): void
    {
        if (empty($this->option_names)) {
            return;
        }
        $total = (int) $this->variants()->where('is_active', true)->sum('stock');
        if ((int) $this->stock !== $total) {
            $this->forceFill(['stock' => $total])->saveQuietly();
        }
    }

    /** What one item is, e.g. "500 g", "1 kg", "6 piece" — or null. */
    public function unitLabel(): ?string
    {
        if (blank($this->unit)) {
            return null;
        }
        $value = $this->unit_value !== null ? rtrim(rtrim(number_format((float) $this->unit_value, 3, '.', ''), '0'), '.') : '1';

        return $value.' '.$this->unit;
    }

    /**
     * "₹139.60 / 100 g" so sizes can be compared (Amazon, Flipkart). From this product's own amount and unit, or from a
     * choice named as one plain amount ("500 g", "1.2 kg"). Null when the amount is not a weight or volume.
     *
     * @return array{price: float, per: string}|null
     */
    public function unitPrice(float $price, ?string $choice = null): ?array
    {
        $size = $choice ?? $this->unitLabel();
        if ($price <= 0 || $size === null || ! preg_match('/^\s*(\d+(?:\.\d+)?)\s*(kg|kgs|g|gm|gms|gram|grams|ml|l|ltr|litre|litres|liter)\s*$/iu', $size, $m)) {
            return null;
        }
        $unit = mb_strtolower($m[2]);
        $amount = (float) $m[1] * (in_array($unit, ['kg', 'kgs', 'l', 'ltr', 'litre', 'litres', 'liter'], true) ? 1000 : 1);
        if ($amount <= 0 || abs($amount - 100.0) < 0.001) {
            return null; // the price is already for 100
        }

        return ['price' => round($price / $amount * 100, 2), 'per' => in_array($unit[0], ['k', 'g'], true) ? '100 g' : '100 ml'];
    }

    /** A price with this product's discount taken off, never negative. */
    public function discountedPrice(float $price): float
    {
        if ($this->discount_percent) {
            $price -= round($price * (float) $this->discount_percent / 100, 2);
        }

        return max($price, 0);
    }

    /** The price a customer actually sees before any variant/add-on adjustment -- discount_percent applied, never a negative result. */
    public function getEffectivePriceAttribute(): float
    {
        return $this->discountedPrice((float) $this->price);
    }
}
