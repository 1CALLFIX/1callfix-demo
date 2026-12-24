<?php

namespace App\Livewire\Customer\Shop;

use App\Livewire\Customer\Shop\Concerns\AddsToShopCart;
use App\Livewire\Customer\Shop\Concerns\InteractsWithShopCity;
use App\Livewire\Customer\Shop\Concerns\PicksProductChoices;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Store;
use Livewire\Component;

/** E-commerce Phase 2 — /{city}/shop/{shop}/{product}: photos, price, stock, the shop it comes from, add to bag. */
class ProductShow extends Component
{
    use AddsToShopCart;
    use PicksProductChoices;
    use InteractsWithShopCity;

    public Store $store;

    public Product $product;

    /** Product choices 2026-11-02: what the customer picked, choice name => value (e.g. Size => M). */
    public array $picked = [];

    /** Shop Phase A: the choice the customer still has to pick (shown in red, Meesho-style). */
    public string $missingChoice = '';

    public function mount(string $city, string $storeSlug, string $productSlug): void
    {
        if (! $this->enterShopCity($city)) {
            return;
        }
        $this->store = $this->cityStores()->where('slug', $storeSlug)->firstOrFail();
        $this->product = Product::where('store_id', $this->store->id)->where('slug', $productSlug)
            ->where('is_active', true)->where('is_approved', true)->firstOrFail();

        $this->pickSingleValues();
    }

    /**
     * Buy now (Amazon / Flipkart / Meesho): makes sure one of this product (or the picked choice) is in the cart, then
     * goes straight to this shop's checkout. A visitor signs in first and comes back to the checkout.
     */
    public function buyNow(): void
    {
        $this->cartMessage = '';
        if ($this->product->hasChoices()) {
            $variant = $this->selectedVariant();
            if (! $variant || $this->choiceQuantity($variant) === 0) {
                $this->changeChoice(+1);
            }
        } elseif ((auth()->check() ? ($this->cartQuantities()[$this->product->id] ?? 0) : app(\App\Services\GuestShopCart::class)->quantityFor($this->product->id)) === 0) {
            $this->addToCart($this->product->id);
        }
        if ($this->cartMessage !== '' || $this->missingChoice !== '') {
            return;
        }

        $checkout = route('customer.shop.checkout', $this->store->id);
        if (! auth()->check()) {
            session()->put('url.intended', $checkout);
            $this->redirectRoute('customer.login', navigate: true);

            return;
        }
        $this->redirect($checkout, navigate: true);
    }

    /**
     * One kind of choice (size, pack…): each is a card with its own price, like Amazon's "500 g ₹299 (₹59.80 / 100 g)".
     * Two kinds (size + colour) stay chips, because a price belongs to the pair.
     *
     * @return array<string, array{price: float, was: float|null, unit: array|null}>
     */
    private function choiceCards(): array
    {
        $names = $this->product->hasChoices() ? $this->product->option_names : [];
        if (count($names) !== 1) {
            return [];
        }

        return $this->variants()->mapWithKeys(fn ($v) => [(string) ($v->options[$names[0]] ?? $v->name) => [
            'price' => $v->effectivePrice(),
            'was' => $this->product->discount_percent ? $v->listPrice() : null,
            'unit' => $this->product->unitPrice($v->effectivePrice(), $v->name),
        ]])->all();
    }

    /** The same kind of item from the shops of this city, this shop included. */
    private function similar()
    {
        if (! $this->product->marketplace_category_id) {
            return collect();
        }

        return Product::where('marketplace_category_id', $this->product->marketplace_category_id)->whereKeyNot($this->product->id)
            ->where('is_active', true)->where('is_approved', true)->where('stock', '>', 0)
            ->whereIn('store_id', $this->cityStores()->select('stores.id'))
            ->with(['store', 'activeVariants'])->latest('id')->limit(10)->get();
    }

    public function render()
    {
        $this->product->setRelation('store', $this->store);
        $similar = $this->similar();
        // Real ratings only: this product's own, from completed orders; the shop's own rating is shown beside its name.
        $counts = ProductReview::visible()->where('product_id', $this->product->id)->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');
        $ratingCount = (int) $counts->sum();
        $rating = $ratingCount > 0 ? round($counts->map(fn ($n, $stars) => $n * $stars)->sum() / $ratingCount, 1) : null;
        $shopRating = Review::whereHas('marketplaceOrder', fn ($q) => $q->where('store_id', $this->store->id))->selectRaw('avg(rating) as avg, count(*) as n')->first();
        $symbol = Setting::get('locale.currency_symbol', '₹');

        return view('livewire.customer.shop.product-show', [
            'qty' => $this->cartQuantities()[$this->product->id] ?? 0,
            ...$this->choiceViewData(),
            'deliveryPromise' => \App\Support\MarketplaceSettings::deliveryPromise($this->store),
            'choiceCards' => $this->choiceCards(),
            'similar' => $similar,
            'ratingCounts' => $counts,
            'ratingCount' => $ratingCount,
            'rating' => $rating,
            'shopRating' => $shopRating,
            'reviews' => $ratingCount > 0 ? ProductReview::visible()->with('customer:id,name')->where('product_id', $this->product->id)
                ->orderByRaw('comment is null')->latest('id')->limit(10)->get() : collect(),
            'returnDays' => (int) \App\Support\MarketplaceSettings::get('marketplace.return_window_days'),
            'more' => Product::where('store_id', $this->store->id)->whereKeyNot($this->product->id)->whereNotIn('id', $similar->pluck('id')->all())
                ->where('is_active', true)->where('is_approved', true)->where('stock', '>', 0)->inRandomOrder()->limit(5)->get()
                ->each->setRelation('store', $this->store),
            'inCart' => $this->cartQuantities(),
            'city' => $this->shopCity,
            'currencySymbol' => $symbol,
        ])->layout('components.layouts.customer', [
            'title' => $this->product->name.' — '.$this->store->name,
            'metaDescription' => \Illuminate\Support\Str::limit($this->product->description ?: $this->product->name.' from '.$this->store->name.', '.$this->shopCity->name.'.', 155),
            'ogImage' => $this->product->image_urls[0] ?? null,
            // City URL architecture: never a product of a test or QA shop.
            'indexable' => ! $this->store->isTestShop() && ! \App\Support\Seo\QaRows::isQaName($this->store->name),
            'schema' => [array_filter([
                '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $this->product->name,
                'image' => $this->product->image_urls, 'description' => (string) $this->product->description,
                'offers' => ['@type' => 'Offer', 'priceCurrency' => 'INR', 'price' => number_format($this->product->effective_price, 2, '.', ''),
                    'availability' => $this->product->stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                    'seller' => ['@type' => 'Organization', 'name' => $this->store->name]],
                'brand' => $this->product->brand ? ['@type' => 'Brand', 'name' => $this->product->brand] : null,
                'aggregateRating' => $rating !== null ? ['@type' => 'AggregateRating', 'ratingValue' => $rating, 'reviewCount' => $ratingCount] : null,
            ], fn ($v) => $v !== null)],
        ]);
    }
}
