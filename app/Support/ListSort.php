<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * One "Sort" choice for the customer lists (owner 2026-12-30: "sorting by date, amount, and more options for all modules").
 * '' is each page's own order; 'cheap' is kept from the older "Lowest price first" button, so shared links still work.
 */
class ListSort
{
    private const WORDS = [
        '' => 'recommended', 'new' => 'newest', 'cheap' => 'price_low', 'high' => 'price_high',
        'rating' => 'rating', 'fast' => 'fastest', 'seats' => 'seats',
    ];

    public const PRICED = ['', 'new', 'cheap', 'high'];

    /** @param list<string> $keys  @return array<string, string> key => words, in the visitor's language */
    public static function options(array $keys = self::PRICED): array
    {
        return array_combine($keys, array_map(fn ($k) => SiteText::get('ui.sort.'.self::WORDS[$k]), $keys));
    }

    /** Date and price orders for a list; anything else is the page's own order ($default). No price goes last. */
    public static function apply(Builder $query, string $sort, string $price, string $date, callable $default): Builder
    {
        match ($sort) {
            'new' => $query->latest($date)->latest('id'),
            'cheap' => $query->orderByRaw("{$price} is null")->orderBy($price)->latest('id'),
            'high' => $query->orderByDesc($price)->latest('id'),
            default => $default($query),
        };

        return $query;
    }
}
