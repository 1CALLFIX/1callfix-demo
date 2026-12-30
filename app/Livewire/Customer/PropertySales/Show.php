<?php

namespace App\Livewire\Customer\PropertySales;

use App\Livewire\Customer\PropertySales\Concerns\InteractsWithPropertyCity;
use App\Models\PropertySale;
use App\Services\PropertySales\PropertySaleService;
use App\Support\SiteText;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Property for sale (owner 2026-12-12) — /{city}/property-for-sale/{property}: every photo (♡ Like + Share), who posted
 * it (Owner, or Agent the owner said yes to), when the papers were checked, the facts and the safety words. The contact
 * panel loads on its own request, so this page stays public and cacheable. The survey number, the papers and the
 * owner's own number never appear here. Once sold, the page stays up saying "Sold" (links never break, not indexed).
 */
class Show extends Component
{
    use InteractsWithPropertyCity;

    public string $saleSlug = '';

    public function mount(string $city, string $saleSlug): void
    {
        if (! $this->enterPropertyCity($city)) {
            return;
        }
        $this->saleSlug = $saleSlug;
        abort_unless($this->query()->exists(), 404);
    }

    private function query()
    {
        return PropertySaleService::publicIn($this->propertyCity, true)->where('slug', $this->saleSlug);
    }

    public function render()
    {
        $sale = $this->query()->with(['zone', 'franchise'])->firstOrFail();
        $t = fn ($k, $r = []) => SiteText::get('propsale.'.$k, $r);
        $card = Home::card($sale, $this->propertyCity->slug);
        $sold = $sale->isSold();

        return view('livewire.customer.property-sales.show', [
            'sale' => $sale,
            'city' => $this->propertyCity,
            'card' => $card,
            'sold' => $sold,
            'photos' => array_values(array_filter(array_merge([$sale->coverUrl()], $sale->photoUrls()))),
            'badges' => array_values(array_filter([
                [$card['badge'], $card['tone']],
                $sale->checkValid() ? ['✓ '.$t('badge.verified'), 'bg-emerald-600 text-white'] : [$t('badge.unverified'), 'bg-amber-100 text-amber-900'],
                $sale->checkValid() && $sale->checked_at ? [$t('badge.papers', ['date' => $sale->checked_at->format('j M Y')]), 'bg-emerald-100 text-emerald-800'] : null,
                $sale->checkValid() && $sale->check_ec_ok ? [$t('badge.ec'), 'bg-emerald-100 text-emerald-800'] : null,
                $sale->negotiable && ! $sold ? [$t('show.negotiable'), 'bg-violet-100 text-violet-800'] : null,
            ])),
            'facts' => array_values(array_filter([
                [$t('show.price'), $card['price'], 'bg-lime-50 text-lime-900'],
                $sale->areaText() ? [$t('show.size'), $sale->areaText(), 'bg-sky-50 text-sky-900'] : null,
                [$t('show.kind'), $sale->kindLabel(), 'bg-pink-50 text-pink-900'],
                $sale->bedrooms ? [$t('show.bedrooms'), $sale->bedrooms.' BHK', 'bg-amber-50 text-amber-900'] : null,
                $sale->built_up_sqft ? [$t('show.built_up'), number_format($sale->built_up_sqft).' sq ft', 'bg-violet-50 text-violet-900'] : null,
                $sale->furnishing ? [$t('show.furnishing'), PropertySale::FURNISHINGS[$sale->furnishing] ?? '', 'bg-rose-50 text-rose-900'] : null,
                $sale->facing ? [$t('show.facing'), PropertySale::FACINGS[$sale->facing] ?? $sale->facing, 'bg-orange-50 text-orange-900'] : null,
                $sale->road_facing ? [$t('show.road'), $t('show.yes'), 'bg-emerald-50 text-emerald-900'] : null,
                $sale->layout_approval && $sale->layout_approval !== 'not_sure' ? [$t('show.layout'), PropertySale::LAYOUTS[$sale->layout_approval] ?? '', 'bg-teal-50 text-teal-900'] : null,
            ])),
            'schema' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'RealEstateListing',
                'name' => $sale->title,
                'description' => $sale->about,
                'url' => $card['url'],
                'image' => $sale->coverUrl() ? [$sale->coverUrl()] : null,
                'datePosted' => ($sale->checked_at ?? $sale->free_ok_at)?->toDateString(),
                'offers' => $sale->price ? [
                    '@type' => 'Offer', 'price' => (string) (float) $sale->price, 'priceCurrency' => 'INR',
                    'availability' => $sold ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
                ] : null,
            ]),
        ])->layout('components.layouts.customer', [
            'title' => ($sold ? $t('show.sold').': ' : '').$sale->title.' · '.$this->propertyCity->name,
            'metaDescription' => Str::limit(trim($sale->title.'. '.$card['price'].'. '.$sale->about), 155),
            'indexable' => ! $sold,
        ]);
    }
}
