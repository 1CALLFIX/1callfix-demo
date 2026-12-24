<?php

namespace App\Livewire\Products;

use App\Livewire\Concerns\EditsProductDetails;
use App\Livewire\Products\Concerns\ScopesProducts;
use App\Models\MarketplaceCategory;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\Catalog\ProductApproval;
use App\Services\PendingChangeService;
use App\Support\FoodSettings;
use App\Support\ImageShrinker;
use App\Support\MarketplaceSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Admin → Products → Edit (owner 2026-12-24: "super admin or franchise can add product images and can edit any options
 * without any obstacles"). One page with everything a customer sees: photos, name, price, sizes, details. Needs
 * products.manage at the product's own shop, so a franchise owner edits only their franchise's shops.
 *
 * Photos act at once (added, made the main one, moved, removed): nothing is lost by leaving the page. The rest is kept
 * by Save. An admin's change is live at once; only sellers' changes wait for approval.
 */
class Edit extends Component
{
    use EditsProductDetails;
    use ScopesProducts;
    use WithFileUploads;

    #[Locked]
    public int $productId;

    public array $newUploads = [];

    public string $name = '';
    public ?int $categoryId = null;
    public string $brand = '';
    public string $model = '';
    public string $warranty = '';
    public string $unitValue = '';
    public string $unit = '';
    public string $foodType = '';
    public string $description = '';

    public string $price = '';
    public string $discountPercent = '';
    public string $taxPercent = '0';
    public string $stock = '0';
    public string $maxCartQuantity = '';

    public bool $isActive = true;
    public bool $isApproved = true;
    public bool $needsPrescription = false;

    /** variant id => ['price' => '', 'stock' => '0', 'active' => true, 'image' => ''] */
    public array $choices = [];

    /** A choice being added: its type when the product has none yet, then type => value, price and stock. */
    public string $newChoiceType = 'Size';
    public array $newChoice = [];
    public string $newChoicePrice = '';
    public string $newChoiceStock = '';

    public string $flashMessage = '';

    public function mount(int $product): void
    {
        abort_unless(auth()->user()->hasPermissionAnywhere('products.manage'), 403, 'You do not have permission to manage products.');
        $this->productId = $product;
        $p = $this->product();

        $number = fn ($v) => $v !== null ? (string) (float) $v : '';
        $this->name = $p->name;
        $this->categoryId = $p->marketplace_category_id;
        $this->brand = (string) $p->brand;
        $this->model = (string) $p->model;
        $this->warranty = (string) $p->warranty;
        $this->unitValue = $number($p->unit_value);
        $this->unit = (string) $p->unit;
        $this->foodType = (string) $p->food_type;
        $this->description = (string) $p->description;
        $this->price = $number($p->price);
        $this->discountPercent = $number($p->discount_percent);
        $this->taxPercent = $number($p->tax_percent);
        $this->stock = (string) $p->stock;
        $this->maxCartQuantity = (string) $p->maximum_cart_quantity;
        $this->isActive = (bool) $p->is_active;
        $this->isApproved = (bool) $p->is_approved;
        $this->needsPrescription = (bool) $p->needs_prescription;
        $this->fillProductDetails($p->highlights, $p->details, $p->faqs);
        $this->loadChoices($p);
    }

    private function product(): Product
    {
        $product = $this->scopedProductsQuery()->find($this->productId);
        abort_unless($product, 404);

        return $product;
    }

    private function loadChoices(Product $p): void
    {
        $this->choices = $p->option_names ? $p->variants()->orderBy('id')->get()->mapWithKeys(fn (ProductVariant $v) => [$v->id => [
            'price' => $v->price_override !== null ? (string) (float) $v->price_override : '',
            'stock' => (string) $v->stock, 'active' => (bool) $v->is_active, 'image' => (string) $v->image,
        ]])->all() : [];
    }

    // ---- Photos: every tap is saved at once ----

    public function updatedNewUploads(): void
    {
        $p = $this->product();
        $use = $p->store->isRestaurant() ? 'dish_photo' : 'product_photo';
        try {
            $this->validate(['newUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], [], ['newUploads.*' => 'photo']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->newUploads = [];
            throw $e;
        }
        $room = max(0, Product::MAX_PHOTOS - count($p->images ?? []));
        $files = array_slice($this->newUploads, 0, $room);
        $tooMany = count($this->newUploads) > $room;
        $this->newUploads = [];
        if ($files !== []) {
            $paths = array_map(fn ($f) => ImageShrinker::store($f, 'products/'.$p->store_id, $use), $files);
            $this->changePhotos('Admin added product photos', fn (array $photos) => array_merge($photos, $paths));
            $this->flashMessage = count($files) === 1 ? 'Photo added. Customers see it now.' : count($files).' photos added. Customers see them now.';
        }
        if ($tooMany) {
            $this->addError('newUploads', 'Up to '.Product::MAX_PHOTOS.' photos. Remove one to add another.');
        }
    }

    public function makeMain(string $path): void
    {
        $this->changePhotos('Admin changed the main product photo', fn (array $photos) => in_array($path, $photos, true)
            ? array_merge([$path], array_values(array_diff($photos, [$path]))) : $photos);
        $this->flashMessage = 'Main photo changed.';
    }

    public function removePhoto(string $path): void
    {
        $p = $this->product();
        if (! in_array($path, $p->images ?? [], true)) {
            return;
        }
        $this->changePhotos('Admin removed a product photo', fn (array $photos) => array_values(array_diff($photos, [$path])));
        $p->variants()->where('image', $path)->update(['image' => null]);
        foreach ($this->choices as $id => $row) {
            if (($row['image'] ?? '') === $path) {
                $this->choices[$id]['image'] = '';
            }
        }
        // A seller's change still waiting for approval may keep using this photo: the file stays then.
        $waiting = app(PendingChangeService::class)->pendingFor($p)?->new_values['images'] ?? [];
        if (! str_contains($path, '://') && ! in_array($path, $waiting, true)) {
            Storage::disk('public')->delete($path);
        }
        $this->flashMessage = 'Photo removed.';
    }

    /** Reads the photos again under a lock, so two people adding photos at once never lose one. */
    private function changePhotos(string $log, callable $change): void
    {
        $this->product(); // scope
        DB::transaction(function () use ($log, $change) {
            $p = Product::whereKey($this->productId)->lockForUpdate()->firstOrFail();
            $before = $p->images ?? [];
            $after = $change($before);
            if ($after !== $before) {
                $p->update(['images' => $after ?: null]);
                ActivityLogger::logModel(auth()->user(), $p, $log, ['before' => $before, 'after' => $after]);
            }
        });
    }

    // ---- Everything else: Save ----

    public function save(): void
    {
        $p = $this->product();
        $restaurant = $p->store->isRestaurant();
        $units = array_filter(array_unique(array_merge(MarketplaceSettings::lines('marketplace.product_units'), [(string) $p->unit])));
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'categoryId' => ['nullable', Rule::exists('marketplace_categories', 'id')->where('module', $p->store->module)],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'warranty' => ['nullable', 'string', 'max:40'],
            'unitValue' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'unit' => ['nullable', 'string', Rule::in($units), 'required_with:unitValue'],
            'foodType' => [$restaurant ? 'required' : 'nullable', Rule::in(array_keys(FoodSettings::FOOD_TYPES))],
            'description' => ['nullable', 'string', 'max:3000'],
            'price' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'discountPercent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'taxPercent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'maxCartQuantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'choices.*.price' => ['nullable', 'numeric', 'min:1', 'max:10000000'],
            'choices.*.stock' => ['required', 'integer', 'min:0', 'max:1000000'],
        ] + $this->productDetailRules(), ['unit.required_with' => 'Pick the unit (g, kg, piece…).'], [
            'categoryId' => 'category', 'unitValue' => 'size', 'foodType' => 'veg / non-veg', 'discountPercent' => 'discount',
            'taxPercent' => 'tax', 'maxCartQuantity' => 'limit per order', 'choices.*.price' => 'price', 'choices.*.stock' => 'stock',
        ] + $this->productDetailNames());

        $wasApproved = (bool) $p->is_approved;
        $fields = [
            'name' => trim($this->name),
            'marketplace_category_id' => $this->categoryId ?: null,
            'brand' => trim($this->brand) ?: null,
            'model' => trim($this->model) ?: null,
            'warranty' => trim($this->warranty) ?: null,
            'unit_value' => $this->unitValue === '' ? null : round((float) $this->unitValue, 3),
            'unit' => $this->unit ?: null,
            'food_type' => $this->foodType ?: null,
            'description' => trim($this->description) ?: null,
            'price' => round((float) $this->price, 2),
            'discount_percent' => (float) $this->discountPercent > 0 ? round((float) $this->discountPercent, 2) : null,
            'tax_percent' => round((float) $this->taxPercent, 2),
            'maximum_cart_quantity' => $this->maxCartQuantity === '' ? null : (int) $this->maxCartQuantity,
            'is_active' => $this->isActive,
            'is_approved' => $this->isApproved,
            'needs_prescription' => $this->needsPrescription,
        ] + $this->productDetailFields();
        if (! $p->option_names) {
            $fields['stock'] = (int) $this->stock; // with choices the stock is their total
        }

        DB::transaction(function () use ($p, $fields, $wasApproved) {
            $p->update($fields);
            $changed = array_keys($p->getChanges());
            foreach ($p->option_names ? $p->variants()->get() : [] as $v) {
                if ($row = $this->choices[$v->id] ?? null) {
                    $v->update([
                        'price_override' => ($row['price'] ?? '') === '' ? null : round((float) $row['price'], 2),
                        'stock' => (int) $row['stock'], 'is_active' => (bool) ($row['active'] ?? false),
                        'image' => in_array($row['image'] ?? '', $p->images ?? [], true) ? $row['image'] : null,
                    ]);
                }
            }
            ProductApproval::recordAdminChange($p, $wasApproved, auth()->user());
            ActivityLogger::logModel(auth()->user(), $p, 'Admin updated product', ['fields' => $changed]);
        });

        $p = $this->product();
        $this->stock = (string) $p->stock;
        $this->fillProductDetails($p->highlights, $p->details, $p->faqs);
        $this->flashMessage = 'Saved. '.($p->is_active && $p->is_approved ? 'Customers see it now.' : 'Customers cannot see it yet: turn on both switches in “Show to customers”.');
    }

    // ---- Sizes and other choices ----

    public function addChoice(): void
    {
        $p = $this->product();
        $type = trim($this->newChoiceType);
        $names = $p->option_names ?: [$type];
        $this->validate([
            'newChoiceType' => $p->option_names ? [] : ['required', 'string', 'max:30'],
            'newChoicePrice' => ['nullable', 'numeric', 'min:1', 'max:10000000'],
            'newChoiceStock' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [], ['newChoiceType' => 'choice', 'newChoicePrice' => 'price', 'newChoiceStock' => 'stock']);

        $options = [];
        foreach ($names as $i => $name) {
            $value = trim((string) ($this->newChoice[$i] ?? ''));
            if ($value === '' || mb_strlen($value) > 40) {
                $this->addError('newChoice', 'Type the '.mb_strtolower($name).', for example '.(mb_strtolower($name) === 'colour' ? 'Red' : '500 g').'.');

                return;
            }
            $options[$name] = $value;
        }
        $same = $p->variants()->get()->first(fn (ProductVariant $v) => $v->options === $options);
        if ($same && $same->is_active && $p->option_names) {
            $this->addError('newChoice', implode(' / ', $options).' is already in the list.');

            return;
        }
        $fields = [
            'name' => implode(' / ', $options), 'options' => $options, 'stock' => (int) $this->newChoiceStock, 'is_active' => true,
            'price_override' => $this->newChoicePrice === '' ? null : round((float) $this->newChoicePrice, 2),
        ];
        DB::transaction(function () use ($p, $names, $same, $fields) {
            if (! $p->option_names) {
                $p->update(['option_names' => $names]);
            }
            $same ? $same->update($fields) : $p->variants()->create($fields);
            $p->refresh()->syncStockFromChoices();
            ActivityLogger::logModel(auth()->user(), $p, 'Admin added a product choice', ['choice' => $fields['name']]);
        });

        $typed = $this->choices; // prices and stock typed but not saved yet stay in the boxes
        $this->loadChoices($p->refresh());
        $this->choices = array_replace($this->choices, array_diff_key($typed, $same ? [$same->id => 1] : []));
        $this->stock = (string) $p->stock;
        $this->reset('newChoice', 'newChoicePrice', 'newChoiceStock');
        $this->flashMessage = $fields['name'].' added.';
    }

    /** Sells as one item again. The choices are switched off, never deleted: past orders point at them. */
    public function removeChoices(): void
    {
        $p = $this->product();
        DB::transaction(function () use ($p) {
            $total = (int) $p->variants()->where('is_active', true)->sum('stock');
            $p->update(['option_names' => null, 'stock' => $total]);
            $p->variants()->where('is_active', true)->get()->each->update(['is_active' => false]);
            ActivityLogger::logModel(auth()->user(), $p, 'Admin removed product choices');
        });
        $this->choices = [];
        $this->stock = (string) $p->refresh()->stock;
        $this->flashMessage = 'Choices removed. It sells as one item again.';
    }

    // ---- Ratings ----

    /** Hide a rude or false review, or show it again. Its words are never changed. */
    public function toggleReview(int $reviewId): void
    {
        $p = $this->product();
        $review = ProductReview::where('product_id', $p->id)->findOrFail($reviewId);
        $hide = $review->hidden_at === null;
        $review->update(['hidden_at' => $hide ? now() : null, 'hidden_by' => $hide ? auth()->id() : null]);
        ActivityLogger::logModel(auth()->user(), $p, $hide ? 'Admin hid a product review' : 'Admin showed a product review', ['review_id' => $review->id]);
        $this->flashMessage = $hide ? 'Review hidden.' : 'Review shown again.';
    }

    public function render()
    {
        $p = $this->product();
        $city = $p->store->franchise?->city;

        return view('livewire.products.edit', [
            'product' => $p,
            'isRestaurant' => $p->store->isRestaurant(),
            'photos' => $p->images ?? [],
            'maxPhotos' => Product::MAX_PHOTOS,
            'variants' => $p->option_names ? $p->variants()->orderBy('id')->get() : collect(),
            'pending' => app(PendingChangeService::class)->pendingFor($p),
            'categories' => MarketplaceCategory::where('module', $p->store->module)->where('is_active', true)->orderBy('position')->orderBy('name')->get(['id', 'name', 'parent_id']),
            'units' => array_values(array_filter(array_unique(array_merge(MarketplaceSettings::lines('marketplace.product_units'), [(string) $p->unit])))),
            'choiceNames' => MarketplaceSettings::lines('marketplace.choice_names'),
            'foodTypes' => FoodSettings::FOOD_TYPES,
            'reviews' => ProductReview::with('customer:id,name')->where('product_id', $p->id)->latest('id')->limit(20)->get(),
            'publicUrl' => ! $p->store->isRestaurant() && $city && $p->is_active && $p->is_approved ? route('customer.shop.product', [$city->slug, $p->store->slug, $p->slug]) : null,
            'currencySymbol' => Setting::get('locale.currency_symbol', '₹'),
        ])->layout('layouts.admin', ['title' => 'Edit '.$p->name]);
    }
}
