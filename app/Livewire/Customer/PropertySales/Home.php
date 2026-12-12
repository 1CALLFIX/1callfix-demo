<?php

namespace App\Livewire\Customer\PropertySales;

use App\Livewire\Customer\PropertySales\Concerns\InteractsWithPropertyCity;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\Zone;
use App\Services\PropertySales\PropertySaleService;
use App\Support\SiteText;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Property for sale (owner 2026-12-12) — /{city}/property-for-sale: land, plots, houses and flats whose papers the team
 * checked. Tap filters: kind, price range, area, owners only, lowest price first; else the newest checked first.
 */
class Home extends Component
{
    use InteractsWithPropertyCity;

    /** Price choices in lakh: "from-to". Words are SiteText propsale.price.*. */
    public const PRICES = ['0-25' => [0, 2500000], '25-50' => [2500000, 5000000], '50-100' => [5000000, 10000000], '100-' => [10000000, null]];

    #[Url(as: 'kind')]
    public string $kind = '';

    #[Url(as: 'price')]
    public string $price = '';

    #[Url(as: 'area')]
    public string $area = '';

    #[Url(as: 'owner')]
    public string $owner = '';

    #[Url(as: 'sort')]
    public string $sort = '';

    public function mount(string $city): void
    {
        $this->enterPropertyCity($city);
    }

    public function clearFilters(): void
    {
        $this->reset('kind', 'price', 'area', 'owner', 'sort');
    }

    /** One card's words, shared with the property page. Nothing private ever goes in here. */
    public static function card(PropertySale $sale, string $citySlug): array
    {
        return [
            'url' => route('customer.propsale.show', [$citySlug, $sale->slug]),
            'price' => PropertySale::money($sale->price),
            'what' => trim(implode(' · ', array_filter([$sale->kindLabel(), $sale->areaText()]))),
            'where' => trim(implode(' · ', array_filter([$sale->zone?->name, $sale->landmark]))),
            'cover' => $sale->coverUrl(),
            'badge' => $sale->isAgent() ? SiteText::get('propsale.badge.agent') : SiteText::get('propsale.badge.owner'),
            'tone' => $sale->isAgent() ? 'bg-blue-100 text-blue-800' : 'bg-emerald-100 text-emerald-800',
        ];
    }

    public function render()
    {
        $city = $this->propertyCity;
        $base = PropertySaleService::publicIn($city);
        [$from, $to] = self::PRICES[$this->price] ?? [null, null];
        $sales = (clone $base)->with(['zone', 'franchise'])
            ->when(array_key_exists($this->kind, PropertySale::KINDS), fn ($q) => $q->where('kind', $this->kind))
            ->when($from !== null, fn ($q) => $q->where('price', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('price', $this->price === '50-100' ? '<=' : '<', $to))
            ->when(ctype_digit($this->area), fn ($q) => $q->where('zone_id', (int) $this->area))
            ->when($this->owner === '1', fn ($q) => $q->where('posted_by', 'owner'))
            ->when($this->sort === 'cheap', fn ($q) => $q->orderBy('price'))
            ->latest('checked_at')->latest('id')->limit(60)->get();
        $t = fn (string $k, array $r = []) => SiteText::get('propsale.'.$k, $r);

        return view('livewire.customer.property-sales.home', [
            'city' => $city,
            'sales' => $sales,
            'cards' => $sales->mapWithKeys(fn (PropertySale $s) => [$s->id => self::card($s, $city->slug)]),
            'kinds' => collect(PropertySale::KINDS)->map(fn ($label, $key) => PropertySale::KIND_ICONS[$key].' '.$label)->all(),
            'prices' => collect(self::PRICES)->map(fn ($_, $key) => $t('price.'.$key))->all(),
            'areas' => Zone::whereIn('id', (clone $base)->distinct()->pluck('zone_id')->filter())->orderBy('name')->pluck('name', 'id'),
            'filtered' => ($this->kind.$this->price.$this->area.$this->owner) !== '',
        ])->layout('components.layouts.customer', [
            'title' => $t('meta.title', ['city' => $city->name]),
            'metaDescription' => $t('meta.description', ['city' => $city->name, 'brand' => Setting::get('branding.platform_name', '1CallFix')]),
            'indexable' => true,
        ]);
    }
}
