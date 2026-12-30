<?php

namespace App\Livewire\Customer\PropertySales;

use App\Livewire\Customer\PropertySales\Concerns\InteractsWithPropertyCity;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\Zone;
use App\Services\PropertySales\PropertySaleService;
use App\Support\ListSort;
use App\Support\SiteText;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Property for sale (owner 2026-12-12) — /{city}/property-for-sale: land, plots, houses and flats. ✓ Verified = the
 * team checked the papers (they come first); free posts say "Papers not checked yet". Tap filters and one Sort.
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

    #[Url(as: 'verified')]
    public string $verified = '';

    #[Url(as: 'furnishing')]
    public string $furnishing = '';

    #[Url(as: 'sort')]
    public string $sort = '';

    public function mount(string $city): void
    {
        $this->enterPropertyCity($city);
    }

    public function clearFilters(): void
    {
        $this->reset('kind', 'price', 'area', 'owner', 'verified', 'furnishing', 'sort');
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
            // "Owner ✓" only when the papers show it; without a check it is just what the person says.
            'badge' => SiteText::get('propsale.badge.'.($sale->isAgent() ? 'agent' : ($sale->checkValid() ? 'owner' : 'by_owner'))),
            'tone' => $sale->isAgent() ? 'bg-blue-100 text-blue-800' : ($sale->checkValid() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'),
            'verified' => $sale->checkValid(),
        ];
    }

    public function render()
    {
        $city = $this->propertyCity;
        $base = PropertySaleService::publicIn($city);
        [$from, $to] = self::PRICES[$this->price] ?? [null, null];
        $building = PropertySale::kindIsBuilding($this->kind);
        $sales = (clone $base)->with(['zone', 'franchise'])
            ->when(array_key_exists($this->kind, PropertySale::KINDS), fn ($q) => $q->where('kind', $this->kind))
            ->when($from !== null, fn ($q) => $q->where('price', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('price', $this->price === '50-100' ? '<=' : '<', $to))
            ->when(ctype_digit($this->area), fn ($q) => $q->where('zone_id', (int) $this->area))
            ->when($this->owner === '1', fn ($q) => $q->where('posted_by', 'owner'))
            ->when($this->verified === '1', fn ($q) => $q->where('check_expires_at', '>', now()))
            ->when($building && array_key_exists($this->furnishing, PropertySale::FURNISHINGS), fn ($q) => $q->where('furnishing', $this->furnishing));
        ListSort::apply($sales, $this->sort, 'price', 'created_at', fn ($q) => $q
            ->orderByRaw('case when check_expires_at > ? then 0 else 1 end', [now()])->orderByRaw('coalesce(checked_at, free_ok_at) desc')->latest('id'));
        $sales = $sales->limit(60)->get();
        $free = PropertySaleService::freeIn($city);
        $t = fn (string $k, array $r = []) => SiteText::get('propsale.'.$k, $r);

        return view('livewire.customer.property-sales.home', [
            'city' => $city,
            'sales' => $sales,
            'cards' => $sales->mapWithKeys(fn (PropertySale $s) => [$s->id => self::card($s, $city->slug)]),
            'kinds' => collect(PropertySale::KINDS)->map(fn ($label, $key) => PropertySale::KIND_ICONS[$key].' '.$label)->all(),
            'prices' => collect(self::PRICES)->map(fn ($_, $key) => $t('price.'.$key))->all(),
            'areas' => Zone::whereIn('id', (clone $base)->distinct()->pluck('zone_id')->filter())->orderBy('name')->pluck('name', 'id'),
            'furnishings' => $building ? PropertySale::FURNISHINGS : [],
            'promise' => $t($free ? 'home.promise_free' : 'home.promise'),
            'filtered' => ($this->kind.$this->price.$this->area.$this->owner.$this->verified.$this->furnishing) !== '',
        ])->layout('components.layouts.customer', [
            'title' => $t('meta.title', ['city' => $city->name]),
            'metaDescription' => $t($free ? 'meta.description_free' : 'meta.description', ['city' => $city->name, 'brand' => Setting::get('branding.platform_name', '1CallFix')]),
            'indexable' => true,
        ]);
    }
}
