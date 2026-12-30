<?php

namespace App\Livewire\Customer\Fresh;

use App\Livewire\Customer\Shop\Concerns\AddsToShopCart;
use App\Livewire\Customer\Shop\Concerns\InteractsWithShopCity;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Store;
use App\Services\CartService;
use App\Services\GuestShopCart;
use App\Support\Fresh;
use App\Support\FreshSettings;
use App\Support\SiteText;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Fresh section (owner 2026-12-25): /{city}/fresh. One tab per kind (vegetables, fruits, meat, fish, eggs); the weight is
 * picked and added on the card itself. Everything shown follows Admin → Fresh Settings (App\Support\Fresh).
 */
class Home extends Component
{
    use AddsToShopCart;
    use InteractsWithShopCity;
    use WithPagination;

    #[Url(as: 'tab', except: '')]
    public string $tab = '';

    /** A sub-category (mutton, prawns…) of the open tab; empty = all. */
    #[Url(as: 'kind', except: '')]
    public string $kind = '';

    /** Sort (owner 2026-12-30): App\Support\ListSort. */
    #[Url(as: 'sort', except: '')]
    public string $sort = '';

    public function mount(string $city): void
    {
        if (! $this->enterShopCity($city)) {
            return;
        }
        abort_unless(Fresh::liveIn($this->shopCity), 404);
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function pickTab(string $tab): void
    {
        $this->tab = isset(Fresh::TABS[$tab]) ? $tab : '';
        $this->kind = '';
        $this->cartMessage = '';
        $this->resetPage();
    }

    public function pickKind(string $kind): void
    {
        $this->kind = isset(Fresh::READY[$kind]) || $kind === 'chicken' ? $kind : '';
        $this->resetPage();
    }

    public function addPack(int $variantId): void
    {
        $this->changePack($variantId, +1);
    }

    public function removePack(int $variantId): void
    {
        $this->changePack($variantId, -1);
    }

    /** One pack (500 g, 2 pieces…) more or less. Never past the stock or the item's limit per order; checkout checks again. */
    private function changePack(int $variantId, int $step): void
    {
        $variant = ProductVariant::query()->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('is_active', true)->where('is_approved', true)->whereHas('store', fn ($s) => $s->publiclyVisible()))
            ->with('product')->find($variantId);
        if (! $variant) {
            $this->cartMessage = SiteText::get('shop.item_gone');

            return;
        }
        $product = $variant->product;
        $line = auth()->check()
            ? CartItem::where('user_id', auth()->id())->where('product_id', $product->id)->where('product_variant_id', $variant->id)->first() : null;
        $guest = app(GuestShopCart::class);
        $wanted = (auth()->check() ? (int) $line?->quantity : $guest->quantityFor($product->id, $variant->id)) + $step;
        $limit = min((int) $variant->stock, (int) ($product->maximum_cart_quantity ?: PHP_INT_MAX));
        if ($step > 0 && $wanted > $limit) {
            $this->cartMessage = $limit <= 0 ? "{$product->name} is out of stock." : "Only {$limit} of {$product->name} can be ordered.";

            return;
        }
        if (! auth()->check()) {
            $guest->set($product->id, $variant->id, max(0, $wanted));
        } elseif ($line === null) {
            if ($wanted > 0) {
                app(CartService::class)->add(auth()->user(), $product, 1, $variant);
            }
        } else {
            app(CartService::class)->updateQuantity($line, max(0, $wanted));
        }
        $this->cartMessage = '';
        $this->dispatch('shop-cart-changed');
    }

    /** variant_id => quantity in this visitor's cart. */
    private function packQuantities(): array
    {
        return auth()->check()
            ? CartItem::where('user_id', auth()->id())->whereNotNull('product_variant_id')->pluck('quantity', 'product_variant_id')->map(fn ($q) => (int) $q)->all()
            : collect(app(GuestShopCart::class)->raw())->whereNotNull('variant_id')->mapWithKeys(fn ($l) => [(int) $l['variant_id'] => (int) $l['quantity']])->all();
    }

    public function render()
    {
        $city = $this->shopCity;
        $tabs = Fresh::tabsIn($city);
        $active = in_array($this->tab, $tabs, true) ? $this->tab : ($tabs[0] ?? null);
        $subs = $active === null ? collect() : Fresh::subsIn($city, $active);
        $sub = $subs->firstWhere('fresh_sub', $this->kind);
        $products = $active === null ? null : Fresh::products($city, $active)->when($sub, fn ($q) => $q->where('marketplace_category_id', $sub->id))
            ->with(['store', 'activeVariants'])->orderByRaw('stock > 0 desc')->sorted($this->sort, 'id')->paginate(24);
        $shops = $active === null ? collect() : Store::query()->with('provider.user')->whereIn('id', Fresh::products($city, $active)->select('store_id'))
            ->orderByDesc('is_open')->orderBy('name')->limit(12)->get();

        $kinds = Fresh::kindsLine($city);

        return view('livewire.customer.fresh.home', [
            'city' => $city,
            'kinds' => $kinds,
            'subs' => $subs,
            'sub' => $sub,
            'coming' => $active === null ? Fresh::tabsOn($city) : [],
            'canJoin' => FreshSettings::on('fresh.shops_can_join') && Fresh::scopesIn($city, 'fresh.join_button')['live'],
            'tabs' => $tabs,
            'active' => $active,
            'products' => $products,
            'shops' => $shops,
            'inCart' => $this->cartQuantities(),
            'packsInCart' => $this->packQuantities(),
            'currencySymbol' => Setting::get('locale.currency_symbol', '₹'),
        ])->layout('components.layouts.customer', [
            'title' => SiteText::get('fresh.meta.title', ['city' => $city->name, 'kinds' => $kinds]),
            'metaDescription' => SiteText::get('fresh.meta.description', ['city' => $city->name, 'kinds' => $kinds, 'brand' => Setting::get('branding.platform_name', '1CallFix')]),
            'indexable' => $this->tab === '' && $this->kind === '' && app(\App\Services\Seo\CityPages::class)->freshIndexable($city),
        ]);
    }
}
