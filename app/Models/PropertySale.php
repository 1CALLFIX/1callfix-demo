<?php

namespace App\Models;

use App\Support\PageCache;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Property for sale (owner 2026-12-12): land, a plot, a house or a flat, posted from a person's own account either as
 * the owner or as an agent (always badged) the owner said yes to.
 *
 * Status: draft → (check fee) in_review → approved ("Verified", live) | rejected ("Needs changes", editable, resent free)
 * | refused (papers do not match, or the owner said no: closed for good). The paper check lasts check_valid_days and a
 * post shows listing_days at a time. An agent's post is live only while the owner's yes stands.
 *
 * The survey / door number, the owner's name and number, the confirmation link and the team's note are private.
 */
class PropertySale extends Model
{
    public const KINDS = [
        'farm_land' => 'Farm land', 'plot' => 'House plot / site', 'commercial' => 'Commercial land',
        'house' => 'Independent house', 'flat' => 'Flat / apartment',
    ];

    public const KIND_ICONS = ['farm_land' => '🌾', 'plot' => '📐', 'commercial' => '🏪', 'house' => '🏠', 'flat' => '🏢'];

    /** How each kind reads inside a title. */
    private const TITLE_WORDS = [
        'farm_land' => 'farm land', 'plot' => 'house plot', 'commercial' => 'commercial land',
        'house' => 'independent house', 'flat' => 'flat',
    ];

    public const UNITS = ['acres' => 'Acres', 'cents' => 'Cents', 'ankanams' => 'Ankanams', 'sq_yards' => 'Sq yards', 'sq_ft' => 'Sq ft'];

    public const FACINGS = ['east' => 'East', 'west' => 'West', 'north' => 'North', 'south' => 'South'];

    public const FURNISHINGS = ['full' => 'Fully furnished', 'semi' => 'Semi-furnished', 'none' => 'Unfurnished'];

    /** Extras a person can tap (optional): what a house or flat has, and what land has. */
    public const BUILDING_FEATURES = [
        'almirahs' => '🚪 Almirahs / wardrobes', 'furniture' => '🛋️ Furniture included', 'kitchen' => '🍳 Modular kitchen', 'ac' => '❄️ AC',
        'parking' => '🚗 Car parking', 'lift' => '🛗 Lift', 'balcony' => '🌇 Balcony', 'pooja' => '🪔 Pooja room',
        'borewell' => '💧 Borewell', 'municipal_water' => '🚰 Municipal water', 'power_backup' => '🔋 Power backup', 'security' => '🛡️ Security / CCTV',
    ];

    public const LAND_FEATURES = [
        'borewell' => '💧 Borewell', 'power' => '⚡ Power connection', 'fencing' => '🚧 Fencing', 'compound_wall' => '🧱 Compound wall', 'road' => '🛣️ Road up to it',
    ];

    public const LAYOUTS = ['dtcp' => 'DTCP approved', 'rera' => 'AP RERA', 'panchayat' => 'Panchayat', 'not_sure' => 'Not sure'];

    public const DOC_KINDS = [
        'passbook' => 'Pattadar passbook', 'one_b' => '1-B', 'adangal' => 'Adangal', 'sale_deed' => 'Sale deed',
        'tax_receipt' => 'Property tax receipt', 'ec' => 'Encumbrance certificate (EC)', 'other' => 'Other paper',
    ];

    public const STATUS_LABELS = [
        'draft' => 'Draft', 'in_review' => 'Waiting for check', 'approved' => 'Verified', 'rejected' => 'Needs changes', 'refused' => 'Refused',
    ];

    public const MAX_PHOTOS = 10;

    public const MAX_DOCUMENTS = 6;

    protected $attributes = [
        'posted_by' => 'owner', 'status' => 'draft', 'negotiable' => false, 'road_facing' => false, 'is_active' => false, 'is_featured' => false,
        'check_name_ok' => false, 'check_record_ok' => false, 'check_ec_ok' => false, 'open_reports' => 0,
    ];

    protected $fillable = [
        'user_id', 'franchise_id', 'zone_id', 'posted_by', 'kind', 'title', 'slug', 'area_value', 'area_unit', 'price', 'pending_price', 'negotiable',
        'bedrooms', 'built_up_sqft', 'facing', 'road_facing', 'layout_approval', 'about', 'landmark', 'lat', 'lng', 'cover_image', 'photos',
        'survey_number', 'owner_name', 'owner_phone', 'owner_user_id', 'owner_confirm_token', 'owner_confirmed_at', 'owner_confirmed_via', 'owner_withdrew_at',
        'furnishing', 'features', 'free_ok_at', 'check_requested_at',
        'status', 'rejection_reason', 'submitted_at', 'checked_at', 'checked_by', 'check_expires_at', 'check_name_ok', 'check_record_ok', 'check_ec_ok', 'check_note',
        'is_active', 'is_featured', 'featured_until', 'expires_at', 'sold_at', 'open_reports', 'hidden_for_reports_at',
    ];

    protected $hidden = ['survey_number', 'owner_name', 'owner_phone', 'owner_confirm_token', 'owner_user_id', 'check_note', 'lat', 'lng'];

    protected $casts = [
        'photos' => 'array', 'features' => 'array', 'free_ok_at' => 'datetime', 'check_requested_at' => 'datetime',
        'area_value' => 'decimal:2', 'price' => 'decimal:2', 'pending_price' => 'decimal:2',
        'bedrooms' => 'integer', 'built_up_sqft' => 'integer', 'open_reports' => 'integer',
        'negotiable' => 'boolean', 'road_facing' => 'boolean', 'is_active' => 'boolean', 'is_featured' => 'boolean',
        'check_name_ok' => 'boolean', 'check_record_ok' => 'boolean', 'check_ec_ok' => 'boolean',
        'owner_confirmed_at' => 'datetime', 'owner_withdrew_at' => 'datetime', 'submitted_at' => 'datetime', 'checked_at' => 'datetime',
        'check_expires_at' => 'datetime', 'featured_until' => 'datetime', 'expires_at' => 'datetime', 'sold_at' => 'datetime',
        'hidden_for_reports_at' => 'datetime',
    ];

    /** A change to a post buyers could see clears the ready-made public pages, so a stopped or sold post is gone at once. */
    protected static function booted(): void
    {
        static::saved(function (self $sale) {
            if (in_array('approved', [$sale->status, $sale->getOriginal('status')], true)) {
                DB::afterCommit(fn () => PageCache::flush());
            }
        });
    }

    public function user() { return $this->belongsTo(User::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function checker() { return $this->belongsTo(User::class, 'checked_by'); }
    public function franchise() { return $this->belongsTo(Franchise::class); }
    public function zone() { return $this->belongsTo(Zone::class); }
    public function documents() { return $this->hasMany(PropertySaleDocument::class); }
    public function reports() { return $this->hasMany(PropertySaleReport::class); }

    public function isAgent(): bool
    {
        return $this->posted_by === 'agent';
    }

    public function isBuilding(): bool
    {
        return self::kindIsBuilding($this->kind);
    }

    public static function kindIsBuilding(?string $kind): bool
    {
        return in_array($kind, ['house', 'flat'], true);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    /** An owner's own post needs no yes; an agent's needs the owner's, and it must still stand. */
    public function ownerConfirmed(): bool
    {
        return ! $this->isAgent() || ($this->owner_confirmed_at !== null && $this->owner_withdrew_at === null);
    }

    public function isLive(): bool
    {
        return $this->status === 'approved' && $this->is_active && $this->ownerConfirmed() && $this->sold_at === null
            && $this->hidden_for_reports_at === null && ! $this->isExpired() && $this->mayShow();
    }

    /** The paper check has been done and its year is not over. */
    public function checkValid(): bool
    {
        return $this->check_expires_at !== null && $this->check_expires_at->isFuture();
    }

    /** Papers over a year old, and never let up as a free post: hidden until a new check. */
    public function checkExpired(): bool
    {
        return $this->free_ok_at === null && $this->check_expires_at !== null && $this->check_expires_at->isPast();
    }

    /** Up with the Verified badge (papers checked within the year), or as a free post without it. */
    public function mayShow(): bool
    {
        return $this->checkValid() || $this->free_ok_at !== null;
    }

    /** A free post that is up and waits for its papers check. */
    public function waitsForBadge(): bool
    {
        return $this->status === 'approved' && $this->check_requested_at !== null && ! $this->checkValid();
    }

    /** What this kind of property can have. @return array<string, string> */
    public static function featuresFor(?string $kind): array
    {
        return self::kindIsBuilding($kind) ? self::BUILDING_FEATURES : self::LAND_FEATURES;
    }

    /** @return list<string> the extras in words */
    public function featureLabels(): array
    {
        return array_values(array_intersect_key(self::featuresFor($this->kind), array_flip((array) $this->features)));
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isSold(): bool
    {
        return $this->sold_at !== null;
    }

    public function isFeaturedNow(): bool
    {
        return $this->is_featured && ($this->featured_until === null || $this->featured_until->isFuture());
    }

    /** Counts toward the person's limit: waiting for the check, or up (not sold, not run out). */
    public function countsTowardLimit(): bool
    {
        return ! $this->isSold() && ($this->status === 'in_review' || ($this->status === 'approved' && ! $this->isExpired()));
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isSold() => 'Sold',
            $this->status === 'approved' && ! $this->checkValid() && $this->free_ok_at !== null => 'Up, not verified',
            default => self::STATUS_LABELS[$this->status] ?? Str::headline((string) $this->status),
        };
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? Str::headline((string) $this->kind);
    }

    /** "2.5 acres", "200 sq yards", "1 acre". */
    public function areaText(): ?string
    {
        return $this->area_value ? self::area((float) $this->area_value, (string) $this->area_unit) : null;
    }

    private static function area(float $value, string $unit): string
    {
        $number = number_format($value, 2, '.', ',');
        $number = rtrim(rtrim($number, '0'), '.');
        $word = mb_strtolower(self::UNITS[$unit] ?? $unit);

        return $number.' '.($value == 1.0 && in_array($unit, ['acres', 'cents', 'ankanams'], true) ? rtrim($word, 's') : $word);
    }

    /** Indian money the way people say it: ₹45 lakh, ₹1.25 crore; in full when that would round anything away. */
    public static function money(float|string|null $amount): ?string
    {
        $n = (int) round((float) $amount);
        if ($n <= 0) {
            return null;
        }
        $short = fn (float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        return match (true) {
            $n >= 10000000 && $n % 100000 === 0 => '₹'.$short($n / 10000000).' crore',
            $n >= 100000 && $n < 10000000 && $n % 1000 === 0 => '₹'.$short($n / 100000).' lakh',
            default => '₹'.self::indianNumber($n),
        };
    }

    /** 4567890 → 45,67,890. */
    public static function indianNumber(int $n): string
    {
        $s = (string) $n;
        if (strlen($s) <= 3) {
            return $s;
        }

        return preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($s, 0, -3)).','.substr($s, -3);
    }

    public function coverUrl(): ?string
    {
        return RentalItem::imageUrl($this->cover_image);
    }

    /** @return list<string> */
    public function photoUrls(): array
    {
        return array_values(array_filter(array_map([RentalItem::class, 'imageUrl'], (array) ($this->photos ?? []))));
    }

    /** Settings scope (zone → franchise → city → country). */
    public function scope(): array
    {
        return array_filter([
            'zone_id' => $this->zone_id, 'franchise_id' => $this->franchise_id,
            'city_id' => $this->franchise?->city_id, 'country_id' => $this->franchise?->country_id,
        ]);
    }

    /** "2 acres farm land for sale in Kovur" / "3 BHK flat for sale in Magunta Layout": made for the person, never typed. */
    public static function makeTitle(string $kind, float $area, string $unit, ?int $bedrooms, ?string $areaName): string
    {
        $size = self::kindIsBuilding($kind) && $bedrooms ? $bedrooms.' BHK' : ($area > 0 ? self::area($area, $unit) : '');

        return Str::limit(Str::ucfirst(trim($size.' '.(self::TITLE_WORDS[$kind] ?? 'property')).' for sale'.($areaName ? ' in '.$areaName : '')), 150, '');
    }

    /** A clean, readable slug; -2, -3 only on a clash (public link rule). */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug(Str::limit($title, 150, '')) ?: 'property';
        $slug = $base;
        for ($i = 2; static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /** One way to compare two mobile numbers, however they were typed. */
    public static function phoneKey(?string $phone): string
    {
        return PhoneNumber::national((string) $phone);
    }
}
