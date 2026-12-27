<?php

namespace App\Models;

use App\Models\Concerns\HasManagedSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Service extends Model
{
    use HasManagedSlug;
    use HasFactory;
    use SoftDeletes;

    protected $table = 'services';

    protected $fillable = [
        'category_id',
        'subcategory_id',
        'external_id',
        'name',
        'slug',
        'description',
        'base_price',
        'discount_price',
        'visiting_charge',
        'price_type',
        'duration_estimate_mins',
        'cover_image',
        'is_active',
        'location_required',
        'age_restriction',
        'sort_order',
        'choice_of',
        'choice_group_name',
        'choice_label',
        'page_section',
    ];

    protected $casts = [
        'visiting_charge' => 'decimal:2',
        'is_active' => 'boolean',
        'location_required' => 'boolean',
        'age_restriction' => 'boolean',
    ];

    /** external_id prefix of ready-made jobs added without a price (owner 2026-12-27): enter the price, then switch them on. */
    public const PRICE_NEEDED = 'price-needed:';

    /** A ready-made job still without its price. A service made free on purpose (a trial class) is not one. */
    public function needsPrice(?float $price = null): bool
    {
        return str_starts_with((string) $this->external_id, self::PRICE_NEEDED) && ($price ?? (float) $this->base_price) <= 0;
    }

    /**
     * A price already resolved for this row by
     * FlashSaleService::effectivePricesFor(), batched for a whole page.
     *
     * Not a column and never persisted — a per-request carrier so a whole
     * collection can be priced in a fixed number of queries and each
     * ServiceResource can then read its own answer without going back to
     * the database (the N+1 CatalogPresenter's batching exists to avoid).
     */
    private ?float $preresolvedEffectivePrice = null;
    private ?float $preresolvedCashPrice = null;
    private bool $preresolvedOfferRequiresOnline = false;

    /**
     * `quote_on_inspection` shows as "Starts From" in the admin UI — Glover's
     * wording, and the clearer phrasing for what it means to a customer (the
     * price shown isn't final). The stored value stays as-is.
     */
    public const PRICE_TYPE_LABELS = [
        'fixed' => 'Fixed',
        'hourly' => 'Hourly',
        'quote_on_inspection' => 'Starts From',
    ];

    public function getPriceTypeLabelAttribute(): string
    {
        return self::PRICE_TYPE_LABELS[$this->price_type] ?? $this->price_type;
    }

    /**
     * Same dual-source handling as ServiceCategory::image_url — uploaded
     * files live on the public disk, Glover-imported rows carry full URLs.
     */
    public function getCoverImageUrlAttribute(): ?string
    {
        if (! $this->cover_image) {
            return null;
        }

        if (Str::startsWith($this->cover_image, ['http://', 'https://', '//', 'data:'])) {
            return $this->cover_image;
        }

        return Storage::disk('public')->url($this->cover_image);
    }

    public function category() { return $this->belongsTo(ServiceCategory::class, 'category_id'); }
    public function subcategory() { return $this->belongsTo(ServiceSubcategory::class, 'subcategory_id'); }

    /**
     * Service choices (owner 2026-11-14): sibling services shown as ONE card with choice buttons, e.g. Split AC
     * Service = General / Jet pump / Foam + jet pump / Chemical wash / Full service. Each choice stays a real
     * service with its own price, coupons, partner job name and invoice; only the way they are shown is grouped.
     * The main service has `choice_group_name` (the card title); the others point at it with `choice_of`.
     */
    public function choiceMain() { return $this->belongsTo(Service::class, 'choice_of'); }

    public function choiceMembers() { return $this->hasMany(Service::class, 'choice_of'); }

    /** The card / page title: the group name on a grouped service, otherwise the service's own name. */
    public function displayName(): string
    {
        $main = $this->choice_of ? $this->choiceMain : $this;

        return (string) (($main?->choice_group_name) ?: $this->name);
    }

    /**
     * The active choices of this service's group, main first, then by price; empty when it is not grouped.
     *
     * @return \Illuminate\Support\Collection<int, Service>
     */
    public function choiceFamily(): \Illuminate\Support\Collection
    {
        $mainId = $this->choice_of ?: (filled($this->choice_group_name) ? $this->id : null);
        if ($mainId === null) {
            return collect();
        }

        $family = Service::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereKey($mainId)->orWhere('choice_of', $mainId))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$mainId])->orderBy('base_price')->orderBy('id')
            ->get();

        return $family->count() > 1 ? $family : collect();
    }
    public function optionGroups() { return $this->hasMany(ServiceOptionGroup::class); }
    public function franchisePricing() { return $this->hasMany(FranchiseServicePricing::class); }
    public function bookings() { return $this->hasMany(Booking::class); }

    /**
     * The STORED price cascade for this franchise — franchise
     * `FranchiseServicePricing.price_override` (only when `is_offered`),
     * else `discount_price`, else `base_price`. Extracted from the cascade
     * `Livewire\Bookings\Index` already spelled out by hand, so the admin
     * call-centre form and every other caller can never drift into two
     * different answers. `$franchiseId = null` (no franchise context yet,
     * e.g. catalog browse) skips the override lookup entirely.
     *
     * This is layer ONE of the price a customer actually pays, not the
     * whole of it: an active flash sale wins over the result of this
     * method. The composed answer is FlashSaleService::effectivePriceFor(),
     * which is what both the catalog and CreateBookingAction use. Calling
     * this method alone is correct only where the flash-sale layer is
     * genuinely not wanted (the admin negotiated-price field) or genuinely
     * cannot be expressed (ServiceCatalogQuery's ORDER BY) — both of which
     * say so at the call site.
     */
    public function resolvePrice(?int $franchiseId): float
    {
        $override = $franchiseId
            ? FranchiseServicePricing::where('franchise_id', $franchiseId)
                ->where('service_id', $this->id)
                ->where('is_offered', true)
                ->whereNotNull('price_override')
                ->value('price_override')
            : null;

        return (float) ($override ?? $this->discount_price ?? $this->base_price);
    }

    /** The only services that are free on purpose (external_id), the Deeni trial classes 2026-12-26. */
    public const FREE_ON_PURPOSE = ['deeni-pilot-quran-lady', 'deeni-pilot-quran-man'];

    /**
     * Free on purpose, and still ₹0 here: nothing to pay, so it is booked without a payment step. Any other ₹0 service is
     * a price somebody forgot: it is never called "Free" and never confirmed unpaid.
     */
    public function isFree(?int $franchiseId = null): bool
    {
        return in_array($this->external_id, self::FREE_ON_PURPOSE, true) && $this->price_type === 'fixed' && $this->resolvePrice($franchiseId) <= 0;
    }

    public function setCashPrice(float $price, bool $offerRequiresOnline): void
    {
        $this->preresolvedCashPrice = $price;
        $this->preresolvedOfferRequiresOnline = $offerRequiresOnline;
    }

    /** The full price a cash customer pays (an offer, if any, needs an online payment). */
    public function cashPrice(?int $franchiseId = null): float
    {
        return $this->preresolvedCashPrice ?? $this->resolvePrice($franchiseId);
    }

    public function offerRequiresOnline(): bool
    {
        return $this->preresolvedOfferRequiresOnline;
    }

    public function setEffectivePrice(float $price): void
    {
        $this->preresolvedEffectivePrice = $price;
    }

    /**
     * The full cascade's answer for this service: the batched value if one
     * was preloaded by FlashSaleService::effectivePricesFor(), otherwise
     * resolvePrice() alone. A caller that has not preloaded gets the FIRST
     * layer only — which is why ServiceCatalogController preloads rather
     * than leaning on the fallback.
     */
    public function effectivePrice(?int $franchiseId = null): float
    {
        return $this->preresolvedEffectivePrice ?? $this->resolvePrice($franchiseId);
    }
}
