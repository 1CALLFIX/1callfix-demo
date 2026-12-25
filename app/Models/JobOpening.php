<?php

namespace App\Models;

use App\Support\InfoPages\CareersPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A job on the public Careers page (owner 2026-11-21). Edited on Admin → Careers; shown on /careers and
 * /careers/{slug}. A closed job keeps its page (with "This job is closed") so a shared link never breaks.
 */
class JobOpening extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'full_time' => 'Full-time',
        'part_time' => 'Part-time',
        'internship' => 'Internship',
        'contract' => 'Contract',
    ];

    /** schema.org JobPosting employmentType for each type. */
    public const SCHEMA_TYPES = [
        'full_time' => 'FULL_TIME', 'part_time' => 'PART_TIME', 'internship' => 'INTERN', 'contract' => 'CONTRACTOR',
    ];

    protected $fillable = [
        'title', 'slug', 'team', 'employment_type', 'location', 'region', 'openings', 'pay_text', 'summary',
        'duties', 'requirements', 'perks', 'photo_path', 'telugu', 'needs_two_wheeler', 'apply_by', 'is_open', 'sort_order',
    ];

    protected $casts = [
        'duties' => 'array',
        'requirements' => 'array',
        'perks' => 'array',
        'telugu' => 'array',
        'needs_two_wheeler' => 'boolean',
        'is_open' => 'boolean',
        'apply_by' => 'date',
        'openings' => 'integer',
        'sort_order' => 'integer',
    ];

    public function applications()
    {
        return $this->hasMany(JobApplication::class);
    }

    /** Open, and the apply-by date (if any) has not passed. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_open', true)
            ->where(fn ($q) => $q->whereNull('apply_by')->orWhereDate('apply_by', '>=', now()->toDateString()))
            ->orderBy('sort_order')->orderBy('id');
    }

    public function isAccepting(): bool
    {
        return ! $this->trashed() && $this->is_open && ($this->apply_by === null || $this->apply_by->endOfDay()->isFuture());
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->employment_type] ?? 'Full-time';
    }

    /** Enough Telugu for a poster of its own: the title and at least one list (owner 2026-12-25). */
    public function hasTelugu(): bool
    {
        $te = $this->telugu ?? [];

        return filled($te['title'] ?? null) && (! empty($te['duties']) || ! empty($te['requirements']));
    }

    /**
     * title | summary (text) or duties | requirements | perks (list) in a language: Telugu when it is written, else
     * English. Null language = the page's.
     */
    public function words(string $field, ?string $lang = null): string|array
    {
        $isList = in_array($field, ['duties', 'requirements', 'perks'], true);
        if (($lang ?? app()->getLocale()) === 'te' && ! empty($this->telugu[$field])) {
            return $this->telugu[$field];
        }

        return $isList ? ($this->{$field} ?? []) : (string) $this->{$field};
    }

    /** The job's own photo, else its team's (owner 2026-12-25: every job carries a picture about that job). */
    public function photoUrl(): string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : CareersPage::photoUrl($this->team);
    }

    /** The same photo as a file on this server, for the share picture; null when it is missing. */
    public function photoFile(): ?string
    {
        $file = $this->photo_path ? Storage::disk('public')->path($this->photo_path) : CareersPage::photoFile($this->team);

        return is_file($file) ? $file : null;
    }

    public function url(): string
    {
        return route('customer.careers.show', $this->slug);
    }

    /** A clean, readable slug; -2, -3 only on a clash (public link rule). Deleted jobs keep their slug reserved. */
    public static function uniqueSlug(string $text, ?int $ignoreId = null): string
    {
        $base = Str::slug(Str::limit($text, 150, '')) ?: 'job';
        $slug = $base;
        for ($i = 2; static::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /** The job an old slug pointed to (slug changed in admin): SlugRedirect scope `job`. */
    public static function fromOldSlug(string $slug): ?self
    {
        $id = SlugRedirect::query()->where('scope', 'job')->where('old_slug', $slug)->value('target_id');

        return $id ? static::withTrashed()->find($id) : null;
    }
}
