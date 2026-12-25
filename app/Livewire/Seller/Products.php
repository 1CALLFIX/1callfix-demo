<?php

namespace App\Livewire\Seller;

use App\Livewire\Seller\Concerns\InteractsWithSeller;
use App\Models\MarketplaceCategory;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\Catalog\ProductApproval;
use App\Services\PendingChangeService;
use App\Support\FoodSettings;
use App\Support\MarketplaceSettings;
use App\Support\ShopTypes;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Seller → Products: the seller's own catalogue — add, edit, stock, photos, on/off. Owner rules applied here:
 *  - Phase 1 sells no food, medicine or regulated items: a name or description containing a Shop Settings blocked
 *    word is refused;
 *  - a new product (and a changed name, description or photo) waits for admin approval while Shop Settings →
 *    "New seller products wait for admin approval" is on (default). Price and stock changes go live at once.
 * Tax and commission are not the seller's to set (tax_percent stays as the admin sets it).
 */
class Products extends Component
{
    use InteractsWithSeller;
    use WithFileUploads;
    use WithPagination;
    use \App\Livewire\Concerns\FillsByVoice {
        voiceFilledMessage as private voiceFilledText;
    }

    use \App\Livewire\Concerns\EditsProductDetails;

    private const MAX_PHOTOS = Product::MAX_PHOTOS;

    /** "Save and add next" (2026-12-05): after adding, a fresh form opens straight away for the next one. */
    public bool $addNext = false;

    protected function voiceForm(): array
    {
        $store = $this->shop();
        $restaurant = $store->isRestaurant();
        $categories = \App\Support\Fresh::offeredTo(MarketplaceCategory::with('parent:id,name')->where('module', $store->module)->where('is_active', true), $store)->get(['id', 'name', 'parent_id'])
            ->mapWithKeys(fn ($c) => [$c->id => ($c->parent ? $c->parent->name.' › ' : '').$c->name])->all();
        $fields = [
            'name' => ['prop' => 'name', 'label' => 'Name', 'type' => 'text', 'main' => true, 'max' => 150,
                'hint' => $restaurant ? 'The dish name' : 'The product name as a customer would search it, with the brand when said'],
            'price' => ['prop' => 'price', 'label' => 'Price', 'type' => 'number', 'main' => true, 'hint' => 'Selling price in rupees for one'],
            'category' => ['prop' => 'categoryId', 'label' => 'Category', 'type' => 'choice', 'int' => true, 'options' => $categories,
                'hint' => 'The best-fitting category for this item, even when they did not say one'],
            'description' => ['prop' => 'description', 'label' => 'Description', 'type' => 'text', 'max' => 3000,
                'hint' => 'Only details they said (size, colour, material, what is inside, serves how many), as one or two short sentences'],
            'discount' => ['prop' => 'discountPercent', 'label' => 'Discount', 'type' => 'number', 'hint' => 'Discount percent, only when they said a discount or "off"'],
        ];
        if ($restaurant) {
            $fields['food_type'] = ['prop' => 'foodType', 'label' => 'Veg / non-veg', 'type' => 'choice', 'options' => FoodSettings::FOOD_TYPES,
                'hint' => 'From what they said, or clear from the dish (chicken, mutton, fish, prawn = non_veg; egg dishes = egg; paneer, dal, veg = veg)'];
        } elseif (! $this->editingHasChoices) {
            $fields['stock'] = ['prop' => 'stock', 'label' => 'In stock', 'type' => 'number', 'hint' => 'How many they have, only when said (pieces, numbers, "stock")'];
        }

        // Shop types (2026-12-06): the boxes this kind of shop sees first can be said too.
        $type = ShopTypes::of($store);
        $info = ShopTypes::get($type);
        if (! $restaurant) {
            if (ShopTypes::has($type, 'brand')) {
                $fields['brand'] = ['prop' => 'brand', 'label' => 'Brand', 'type' => 'text', 'max' => 80, 'hint' => 'The maker (Samsung, Philips, boAt), only when said'];
                $fields['model'] = ['prop' => 'model', 'label' => 'Model', 'type' => 'text', 'max' => 80, 'hint' => 'The model name or number after the brand, only when said'];
                $fields['warranty'] = ['prop' => 'warranty', 'label' => 'Warranty', 'type' => 'choice', 'options' => array_combine($info['warranties'], $info['warranties']),
                    'hint' => 'Only when they said a warranty'];
            }
            if (ShopTypes::has($type, 'size') && ! $this->editingHasChoices) {
                $units = ShopTypes::units($type);
                $fields['unit_value'] = ['prop' => 'unitValue', 'label' => 'Size', 'type' => 'number', 'hint' => 'The amount in one pack (5 for "5 kg")'];
                $fields['unit'] = ['prop' => 'unit', 'label' => 'Unit', 'type' => 'choice', 'options' => array_combine($units, $units), 'hint' => 'The unit of that amount'];
            }
            // Fresh (2026-12-25): the price said is for 1 kg or 1 piece; each pack's price is worked out from it.
            if (ShopTypes::has($type, 'packs')) {
                $fields['price']['hint'] = 'Selling price in rupees for 1 kg (or for 1 piece when it is sold by the piece)';
                unset($fields['stock']);
            }
            if (ShopTypes::has($type, 'sizes') && ! $this->editingId) {
                $fields['sizes'] = ['prop' => 'sizes', 'label' => 'Sizes', 'type' => 'multi', 'options' => array_combine($info['sizes'], $info['sizes']), 'hint' => 'Every size they said they have'];
                $fields['colours'] = ['prop' => 'colours', 'label' => 'Colours', 'type' => 'multi', 'options' => array_combine($info['colours'], $info['colours']), 'hint' => 'Every colour they said they have'];
            }
            if (ShopTypes::has($type, 'prescription')) {
                $fields['needs_prescription'] = ['prop' => 'needsPrescription', 'label' => 'Prescription needed', 'type' => 'bool', 'hint' => 'True only when they said a prescription is needed'];
            }
        }

        return [
            'kind' => $restaurant ? 'a dish for their restaurant menu' : 'a product for their '.mb_strtolower($info['label']).' shop',
            'example' => $restaurant ? 'Chicken biryani, 180 rupees, non-veg' : $info['example'],
            'fields' => $fields,
        ];
    }

    public function saveAndNext(): void
    {
        $this->addNext = true;
        try {
            $this->save();
        } finally {
            $this->addNext = false;
        }
    }

    /** Food F1: a new dish gets this many portions; the order flow (F2) stops counting restaurant stock. */
    public const RESTAURANT_STOCK = 9999;

    #[Url]
    public string $search = '';

    #[Url(as: 'new')]
    public bool $creating = false;

    public ?int $editingId = null;

    public string $name = '';
    public string $description = '';
    public ?int $categoryId = null;
    public string $price = '';
    public string $discountPercent = '';
    public string $stock = '0';
    public string $maxCartQuantity = '';
    public bool $isActive = true;

    /** Product choices 2026-11-02: stock of a product with choices is set per choice. */
    public bool $editingHasChoices = false;

    /** Food F1 (restaurant menus): veg | egg | non_veg, and the add-on groups this dish offers. */
    public string $foodType = '';
    public array $groupIds = [];

    /** Paths already saved on the product being edited. */
    public array $photos = [];

    /** New uploads, saved on submit. */
    public array $uploads = [];

    /** 2026-11-03: each "Add photo" pick lands here and is added to $uploads (a second pick never replaces the first). */
    public array $newUploads = [];

    /** What of the product being edited is waiting for approval ("Name, Photos"), shown above the form. */
    public string $editingPending = '';

    /*
     * Shop types (owner 2026-12-06, App\Support\ShopTypes): the few boxes each kind of shop sees first.
     * Grocery / beauty: size (amount + unit). Clothing: sizes and colours, made into choices with "how many of each".
     * Electronics: brand, model, warranty (the name is made from brand + model). Pharmacy: prescription needed.
     */
    public string $brand = '';
    public string $model = '';
    public string $warranty = '';
    public string $unitValue = '';
    public string $unit = '';
    public array $sizes = [];
    public array $colours = [];
    public string $otherColours = '';
    public bool $needsPrescription = false;

    /** Fresh (2026-12-25): sold by 'weight' or by the 'piece', and the packs tapped (Fresh::PACKS). */
    public string $sellBy = 'weight';
    public array $packs = ['250 g', '500 g', '1 kg'];

    /** When the Add form opened (server clock) and which product it copies: the Ease report times every new product. */
    #[\Livewire\Attributes\Locked]
    public ?int $openedAt = null;

    #[\Livewire\Attributes\Locked]
    public ?int $copiedFrom = null;

    /** The mic filled this form (added_via = voice). */
    public bool $voiceUsed = false;

    /** Clothing: the most size × colour combinations one quick add makes (the Units & choices page allows the same). */
    public const MAX_COMBINATIONS = 100;

    public function mount(): void
    {
        if ($this->creating) {
            $this->openForm(); // arrived with ?new=1 (dashboard "Add a product")
        }
    }

    private function openForm(): void
    {
        $this->openedAt = now()->getTimestamp();
        $this->categoryId ??= ShopTypes::defaultCategoryId($this->shop());
        $this->freshStart();
    }

    /** Fresh: ready to sell, so the seller types only a name and a price. */
    private function freshStart(): void
    {
        if ($this->shop()->isFreshShop() && $this->stock === '0') {
            $this->stock = '50';
        }
    }

    public function updatedSellBy(): void
    {
        $this->sellBy = isset(\App\Support\Fresh::PACKS[$this->sellBy]) ? $this->sellBy : 'weight';
        $this->packs = \App\Support\Fresh::PACKS[$this->sellBy]['start'];
    }

    /** The one-tap "What do you sell?" (owner 2026-12-06). A closed kind (pharmacy) cannot be picked here. */
    public function chooseShopType(string $type): void
    {
        $store = $this->shop();
        if ($store->isRestaurant() || ! in_array($type, ShopTypes::pickable(), true)) {
            return;
        }
        $store->update(['shop_type' => $type]);
        ActivityLogger::logModel(auth()->user(), $store, 'Seller chose the kind of shop', ['shop_type' => $type]);
        $this->categoryId = ShopTypes::defaultCategoryId($store);
        $this->freshStart();
        $this->flash('Done. Your form now asks only what a '.mb_strtolower(ShopTypes::get($type)['label']).' needs.', 'success');
    }

    /** "Copy": a new product with this one's details, for the next size, colour or model (owner 2026-12-06). */
    public function copy(int $productId): void
    {
        $product = $this->ownProduct($productId);
        $this->resetForm();
        $this->name = $product->name;
        $this->description = (string) $product->description;
        $this->categoryId = $product->marketplace_category_id;
        $this->price = (string) (float) $product->price;
        $this->discountPercent = $product->discount_percent !== null ? (string) (float) $product->discount_percent : '';
        $this->maxCartQuantity = $product->maximum_cart_quantity !== null ? (string) $product->maximum_cart_quantity : '';
        $this->brand = (string) $product->brand;
        $this->model = (string) $product->model;
        $this->warranty = (string) $product->warranty;
        $this->unitValue = $product->unit_value !== null ? (string) (float) $product->unit_value : '';
        $this->unit = (string) $product->unit;
        $this->needsPrescription = (bool) $product->needs_prescription;
        $this->foodType = (string) $product->food_type;
        $this->fillProductDetails($product->highlights, $product->details, $product->faqs);
        $this->photos = $product->images ?? [];
        $variants = $product->option_names ? $product->variants()->where('is_active', true)->get() : collect();
        $this->sizes = $variants->pluck('options.Size')->filter()->unique()->values()->all();
        $this->colours = $variants->pluck('options.Colour')->filter()->unique()->values()->all();
        if ($by = \App\Support\Fresh::soldBy($product)) {
            $this->sellBy = $by;
            $this->packs = $variants->pluck('options.'.\App\Support\Fresh::PACKS[$by]['name'])->filter()->values()->all();
        }
        $this->stock = (string) ($variants->isNotEmpty() ? (int) $variants->first()->stock : $product->stock);
        $this->creating = true;
        $this->openedAt = now()->getTimestamp();
        $this->copiedFrom = $product->id;
        $this->flash('Copied “'.$product->name.'”. Change what is different (name, size, colour, price), then Save.', 'success');
        $this->dispatch('seller-scroll-top');
    }

    /** The one-tap question after the first product (owner 2026-12-06, the 90% target). Asked once. */
    public function answerHelp(string $answer): void
    {
        $store = $this->shop();
        if (! in_array($answer, ['self', 'helped'], true) || $store->first_add_help !== null) {
            return;
        }
        $store->forceFill(['first_add_help' => $answer, 'first_add_help_at' => now()])->save();
        $this->flash($answer === 'self' ? 'Thank you! Well done.' : 'Thank you. We will keep making it easier.', 'success');
    }

    protected function voiceFilledMessage(array $filled): string
    {
        $this->voiceUsed = true;

        return $this->voiceFilledText($filled);
    }

    public function updatedNewUploads(): void
    {
        $this->validate(['newUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], [], ['newUploads.*' => 'photo']);
        $room = self::MAX_PHOTOS - count($this->photos) - count($this->uploads);
        $this->uploads = array_merge($this->uploads, array_slice($this->newUploads, 0, max(0, $room)));
        if (count($this->newUploads) > $room) {
            $this->addError('uploads', 'Up to '.self::MAX_PHOTOS.' photos.');
        }
        $this->newUploads = [];
    }

    public function removeUpload(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public string $flashMessage = '';
    public string $flashType = 'success';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** Fresh ready-made items: item key => the price typed for 1 kg or 1 piece (owner 2026-12-25). */
    public array $readyPrices = [];

    public function addReady(): void
    {
        $prices = array_filter(array_map(fn ($p) => str_replace([',', ' ', '₹'], '', (string) $p), $this->readyPrices), fn ($p) => $p !== '');
        if ($prices === []) {
            $this->addError('readyPrices', 'Type a price for at least one item.');

            return;
        }
        foreach ($prices as $price) {
            if (! is_numeric($price) || $price < 1 || $price > 100000) {
                $this->addError('readyPrices', 'Type each price in numbers, for example 900.');

                return;
            }
        }
        $added = \App\Support\Fresh::addReady($this->shop(), $prices, auth()->user());
        $this->readyPrices = [];
        $this->resetErrorBag('readyPrices');
        $this->flash($added === 1 ? '1 item added. Tap Edit to add your own photo.' : $added.' items added. Tap Edit on each to add your own photo.', 'success');
        $this->dispatch('seller-scroll-top');
    }

    public function startCreate(): void
    {
        $this->resetForm();
        $this->creating = true;
        $this->openForm();
        $this->dispatch('seller-scroll-top');
    }

    public function edit(int $productId): void
    {
        $product = $this->ownProduct($productId);
        $this->resetForm();
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->description = (string) $product->description;
        $this->categoryId = $product->marketplace_category_id;
        $this->price = (string) $product->price;
        $this->discountPercent = $product->discount_percent !== null ? (string) (float) $product->discount_percent : '';
        $this->stock = (string) $product->stock;
        $this->maxCartQuantity = $product->maximum_cart_quantity !== null ? (string) $product->maximum_cart_quantity : '';
        $this->isActive = (bool) $product->is_active;
        $this->brand = (string) $product->brand;
        $this->model = (string) $product->model;
        $this->warranty = (string) $product->warranty;
        $this->unitValue = $product->unit_value !== null ? (string) (float) $product->unit_value : '';
        $this->unit = (string) $product->unit;
        $this->needsPrescription = (bool) $product->needs_prescription;
        $this->editingHasChoices = ! empty($product->option_names);
        $this->sellBy = \App\Support\Fresh::soldBy($product) ?? 'weight';
        $this->photos = $product->images ?? [];
        $details = $product->only(['highlights', 'details', 'faqs']);
        // A change already waiting for approval: the form shows it, so the seller edits what they asked for.
        if ($pending = app(PendingChangeService::class)->pendingFor($product)) {
            foreach (['name' => 'name', 'description' => 'description', 'marketplace_category_id' => 'categoryId', 'images' => 'photos'] as $field => $prop) {
                if (array_key_exists($field, $pending->new_values)) {
                    $value = $pending->new_values[$field];
                    $this->{$prop} = match ($prop) { 'photos' => $value ?? [], 'categoryId' => $value, default => (string) $value };
                }
            }
            $details = array_merge($details, array_intersect_key($pending->new_values, $details));
            $this->editingPending = $pending->summary();
        }
        $this->fillProductDetails($details['highlights'], $details['details'], $details['faqs']);
        $this->foodType = (string) $product->food_type;
        $this->groupIds = $product->addOnGroups()->pluck('add_on_groups.id')->map(fn ($id) => (string) $id)->all();
        $this->creating = true;
        $this->dispatch('seller-scroll-top'); // the form opens at the top of the page
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    public function save(): void
    {
        $store = $this->shop();
        if ($store->isRestaurant()) {
            // A dish is not counted stock: "Sold out today" is the restaurant's switch (Food F1).
            $this->stock = $this->editingId ? (string) $this->ownProduct($this->editingId)->stock : (string) self::RESTAURANT_STOCK;
        }
        $type = ShopTypes::of($store);
        // Electronics: the name is the brand and model unless the seller typed one ("Samsung Galaxy A15").
        if (! $store->isRestaurant() && trim($this->name) === '' && trim($this->brand.' '.$this->model) !== '') {
            $this->name = trim($this->brand.' '.$this->model);
        }
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'categoryId' => ['nullable', 'integer'],
            'price' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'discountPercent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'maxCartQuantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'uploads' => ['array', 'max:'.self::MAX_PHOTOS],
            'uploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [], ['categoryId' => 'category', 'discountPercent' => 'discount', 'maxCartQuantity' => 'limit per order']);

        if ($store->isRestaurant()) {
            $this->validate([
                'foodType' => ['required', Rule::in(array_keys(FoodSettings::FOOD_TYPES))],
                'groupIds' => ['array'],
                'groupIds.*' => [Rule::exists('add_on_groups', 'id')->where('store_id', $store->id)->whereNull('deleted_at')],
            ], ['foodType.required' => 'Choose veg, egg or non-veg.'], ['foodType' => 'food type', 'groupIds.*' => 'add-on group']);
        }

        $choices = [];
        if (! $store->isRestaurant()) {
            $this->validate([
                'brand' => ['nullable', 'string', 'max:80'],
                'model' => ['nullable', 'string', 'max:80'],
                'warranty' => ['nullable', 'string', 'max:40'],
                'unitValue' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
                'unit' => ['nullable', 'string', 'in:'.implode(',', MarketplaceSettings::lines('marketplace.product_units'))],
                'sizes' => ['array', 'max:20'],
                'sizes.*' => ['string', 'max:20'],
                'colours' => ['array', 'max:20'],
                'colours.*' => ['string', 'max:30'],
                'otherColours' => ['nullable', 'string', 'max:200'],
            ] + $this->productDetailRules(), [], ['unitValue' => 'size', 'otherColours' => 'colours'] + $this->productDetailNames());
            if ($this->unitValue !== '' && $this->unit === '') {
                $this->addError('unit', 'Tap the unit (g, kg, ml, piece…).');

                return;
            }
            // Fresh: the packs tapped become the choices a customer picks, each with its own worked-out price.
            if (! $this->editingId && ShopTypes::has($type, 'packs')) {
                $pack = \App\Support\Fresh::PACKS[$this->sellBy] ?? \App\Support\Fresh::PACKS['weight'];
                $tapped = array_values(array_intersect(array_keys($pack['values']), $this->packs)); // smallest first
                if ($tapped === []) {
                    $this->addError('packs', $this->sellBy === 'piece' ? 'Tap how many pieces you sell together.' : 'Tap the weights you sell.');

                    return;
                }
                if ($this->categoryId === null) {
                    $this->addError('categoryId', 'Tap what it is.');

                    return;
                }
                $choices = [$pack['name'] => $tapped];
            }
            // Clothing: the sizes and colours tapped become the choices a customer picks, "how many of each" each.
            if (! $this->editingId && ! ShopTypes::has($type, 'packs')) {
                $colours = array_merge($this->colours, preg_split('/\s*[,\n]\s*/u', trim($this->otherColours), -1, PREG_SPLIT_NO_EMPTY));
                $colours = array_values(array_unique(array_map(fn ($c) => mb_convert_case(trim($c), MB_CASE_TITLE), $colours)));
                $sizes = array_values(array_unique(array_map('trim', $this->sizes)));
                $choices = array_filter(['Size' => $sizes, 'Colour' => $colours]);
                $count = array_product(array_map('count', $choices ?: [[1]]));
                if ($count > self::MAX_COMBINATIONS) {
                    $this->addError('sizes', 'That makes '.$count.' size and colour pairs. Keep it to '.self::MAX_COMBINATIONS.' or fewer.');

                    return;
                }
            }
        }

        // A restaurant sells food: the shop's blocked words (food, medicine …) are for Commerce only.
        $said = $this->name.' '.$this->description.' '.$this->brand.' '.$this->model.' '.collect([$choices, $store->isRestaurant() ? [] : $this->productDetailFields()])->flatten()->filter()->implode(' ');
        if (! $store->isRestaurant() && ($word = MarketplaceSettings::blockedWordIn($said)) !== null) {
            $this->addError('name', "Products with “{$word}” cannot be sold on the shop.");

            return;
        }
        $keeps = $this->editingId && $this->ownProduct($this->editingId)->marketplace_category_id === $this->categoryId;
        if ($this->categoryId !== null && ! $keeps && ! \App\Support\Fresh::offeredTo(MarketplaceCategory::whereKey($this->categoryId)->where('module', $store->module)->where('is_active', true), $store)->exists()) {
            $this->addError('categoryId', 'Choose one of the listed categories.');

            return;
        }
        if (count($this->photos) + count($this->uploads) > self::MAX_PHOTOS) {
            $this->addError('uploads', 'Up to '.self::MAX_PHOTOS.' photos.');

            return;
        }

        $paths = $this->photos;
        foreach ($this->uploads as $file) {
            $paths[] = \App\Support\ImageShrinker::store($file, 'products/'.$store->id, $store->isRestaurant() ? 'dish_photo' : 'product_photo');
        }

        $fields = [
            'name' => trim($this->name),
            'description' => trim($this->description) ?: null,
            'marketplace_category_id' => $this->categoryId,
            'price' => round((float) $this->price, 2),
            'discount_percent' => $this->discountPercent === '' ? null : round((float) $this->discountPercent, 2),
            'stock' => (int) $this->stock,
            'maximum_cart_quantity' => $this->maxCartQuantity === '' ? null : (int) $this->maxCartQuantity,
            'is_active' => $this->isActive,
            'images' => $paths ?: null,
        ];
        if ($store->isRestaurant()) {
            $fields['food_type'] = $this->foodType;
        } else {
            $fields += [
                'brand' => trim($this->brand) ?: null,
                'model' => trim($this->model) ?: null,
                'warranty' => trim($this->warranty) ?: null,
                'unit_value' => $this->unitValue === '' ? null : round((float) $this->unitValue, 3),
                'unit' => $this->unitValue === '' ? null : $this->unit,
                'needs_prescription' => ShopTypes::has($type, 'prescription') && $this->needsPrescription,
            ] + $this->productDetailFields();
        }
        $groupSync = collect($this->groupIds)->values()->mapWithKeys(fn ($id, $i) => [(int) $id => ['position' => $i]])->all();
        $needsApproval = ProductApproval::required($store, $this->shopScope($store));

        if ($this->editingId) {
            $product = $this->ownProduct($this->editingId);
            if ($product->option_names) {
                unset($fields['stock']); // product choices: stock is the total of the choices
            }
            // Owner rule 2026-11-03 (PendingChangeService): price, discount, stock, on/off and the limit change at once.
            // On a LIVE item the name, photos, description and category wait for approval while customers keep seeing
            // the old ones; the item never goes off sale. An item still waiting for its first approval is edited freely.
            $changes = app(PendingChangeService::class);
            $review = $needsApproval && $product->is_approved;
            [$now, $wait] = $review ? $changes->split($product, $fields) : [$fields, []];
            if (! $review) {
                foreach (array_diff($product->images ?? [], $paths) as $removed) {
                    if (! str_contains($removed, '://')) {
                        Storage::disk('public')->delete($removed);
                    }
                }
            }
            $product->update($now);
            if ($store->isRestaurant()) {
                $product->addOnGroups()->sync($groupSync); // add-on groups change at once, like the price
            }
            ActivityLogger::logModel(auth()->user(), $product, 'Seller updated product', ['fields' => array_keys($product->getChanges())]);
            if ($wait !== []) {
                $pending = $changes->request($product, $wait, auth()->user(), $store->id);
                $this->flash('Saved. Price and stock are live now. The new '.mb_strtolower($pending->summary()).' show to customers once approved; until then they see the old ones.', 'success');
            } else {
                if ($review) {
                    $changes->withdraw($product, auth()->user()); // back to the live details: nothing left to approve
                }
                $wasWaiting = ! $product->is_approved;
                if ($wasWaiting) {
                    ProductApproval::settle($product, $store, $this->shopScope($store)); // e.g. the photo it lacked is added now
                }
                $this->flash(match (true) {
                    $product->is_approved && $wasWaiting => 'Saved. It passed the checks: customers can see it now.',
                    $product->is_approved => 'Saved.',
                    default => 'Saved. It shows to customers once approved.',
                }, 'success');
            }
        } else {
            // Trusted shops (2026-12-05): a trusted shop's new product shows at once.
            $waits = ProductApproval::newProductWaits($store, $this->shopScope($store));
            if ($this->copiedFrom) {
                $fields['images'] = $this->copyPhotos($paths, $store) ?: null; // its own files: deleting one never breaks the other
            }
            // The Ease report (owner 2026-12-06): seconds from opening the form to saving; over an hour = left open, not counted.
            $seconds = $this->openedAt !== null ? now()->getTimestamp() - $this->openedAt : null;
            $fields['add_seconds'] = $seconds !== null && $seconds >= 0 && $seconds <= 3600 ? $seconds : null;
            $fields['added_via'] = $this->copiedFrom ? 'copy' : ($this->voiceUsed ? 'voice' : 'form');
            $product = DB::transaction(function () use ($fields, $store, $waits, $choices) {
                $product = Product::create($fields + ['store_id' => $store->id, 'is_approved' => ! $waits, 'tax_percent' => 0]);
                if ($choices !== []) {
                    $this->makeChoices($product, $choices, (int) $this->stock);
                    \App\Support\Fresh::reprice($product->fresh());
                }

                return $product;
            });
            if ($store->isRestaurant()) {
                $product->addOnGroups()->sync($groupSync);
            }
            ActivityLogger::logModel(auth()->user(), $product, 'Seller added product', ['added_via' => $fields['added_via'], 'seconds' => $fields['add_seconds']]);
            if ($waits) {
                ProductApproval::settle($product, $store, $this->shopScope($store)); // the automatic checks (2026-12-06)
                $waits = ! $product->is_approved;
            }
            $made =$choices !== [] ? ' Customers pick '.implode(' and ', array_map('mb_strtolower', array_keys($choices))).'.' : '';
            $this->flash(($waits ? 'Product added. It shows to customers once approved.' : 'Product added. Customers can see it now.').$made, 'success');
        }

        $this->dispatch('seller-scroll-top'); // so the seller sees "Saved."
        $next = $this->addNext && $product->wasRecentlyCreated;
        $keepCategory = $this->categoryId;
        $this->resetForm();
        if ($next) {
            $this->creating = true; // "Save and add next": a fresh form, the mic ready for the next one
            $this->openForm();
            $this->categoryId = $keepCategory ?? $this->categoryId; // the next one is usually the same kind
            $this->flashMessage .= ' Now add the next one.';
        }
    }

    /** Clothing quick add: every size × colour becomes a choice with the same "how many of each" (Units & choices edits it). */
    private function makeChoices(Product $product, array $choices, int $each): void
    {
        $combos = [[]];
        foreach ($choices as $name => $values) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($values as $value) {
                    $next[] = $combo + [$name => $value];
                }
            }
            $combos = $next;
        }
        $product->update(['option_names' => array_keys($choices)]);
        foreach ($combos as $options) {
            $product->variants()->create([
                'name' => implode(' / ', $options), 'options' => $options, 'price_override' => null,
                'stock' => $each, 'is_active' => true, 'image' => null,
            ]);
        }
        $product->refresh()->syncStockFromChoices();
    }

    /** A copied product gets its own copies of the photos it took over (links to other sites are kept as they are). */
    private function copyPhotos(array $paths, \App\Models\Store $store): array
    {
        $disk = Storage::disk('public');

        return array_map(function (string $path) use ($disk, $store) {
            if (! in_array($path, $this->photos, true) || str_contains($path, '://') || ! $disk->exists($path)) {
                return $path;
            }
            $copy = 'products/'.$store->id.'/'.\Illuminate\Support\Str::random(24).'.'.pathinfo($path, PATHINFO_EXTENSION);
            $disk->copy($path, $copy);

            return $copy;
        }, $paths);
    }

    /** 2026-11-03: the seller's products as a CSV that opens in Excel. */
    public function downloadSheet()
    {
        $store = $this->shop();
        $csv = app(\App\Services\Catalog\SellerProductSheet::class)->export($store);

        return response()->streamDownload(fn () => print($csv), \Illuminate\Support\Str::slug($store->name).'-products.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The sheet uploaded back: same rules as editing here (price/stock at once, a new name waits). */
    public $sheet = null;

    public function uploadSheet(): void
    {
        $this->validate(['sheet' => ['required', 'file', 'mimes:csv,txt', 'max:2048']], ['sheet.required' => 'Choose the file first.', 'sheet.mimes' => 'Upload the .csv file (in Excel: Save As, CSV).'], ['sheet' => 'file']);
        $store = $this->shop();
        $r = app(\App\Services\Catalog\SellerProductSheet::class)->import($store, auth()->user(), $this->sheet->getRealPath(), $this->shopScope($store));
        $this->sheet = null;
        $parts = array_filter([
            $r['updated'] ? $r['updated'].' changed' : null,
            $r['added'] ? $r['added'].' added' : null,
            $r['waiting'] ? $r['waiting'].' changes waiting for approval (new name or photos)' : null,
            $r['unchanged'] ? $r['unchanged'].' unchanged' : null,
        ]);
        $this->sheetErrors = $r['errors'];
        $this->flash(($parts ? 'File read: '.implode(', ', $parts).'.' : 'Nothing changed.').($r['errors'] ? ' '.count($r['errors']).' rows were skipped (see below).' : ''), $r['errors'] && ! $parts ? 'error' : 'success');
        $this->dispatch('seller-scroll-top');
    }

    /** Row problems of the last uploaded sheet. */
    public array $sheetErrors = [];

    /** Quick stock change from the list. */
    public function setStock(int $productId, string $value): void
    {
        $product = $this->ownProduct($productId);
        if ($product->option_names) {
            $this->flash('This product has choices: set stock per choice in Units & choices.', 'error');

            return;
        }
        if (! preg_match('/^\d{1,7}$/', trim($value))) {
            $this->flash('Stock must be a whole number.', 'error');

            return;
        }
        $product->update(['stock' => (int) trim($value)]);
        $this->flash("Stock for {$product->name} is now {$product->stock}.", 'success');
    }

    /**
     * Food F1: "Sold out today" — hidden from ordering until the restaurant's next midnight (local time), then back
     * by itself. Tapping again brings it back now.
     */
    public function toggleSoldOut(int $productId): void
    {
        $product = $this->ownProduct($productId);
        $store = $this->shop();
        abort_unless($store->isRestaurant(), 404);
        $until = $product->isSoldOutNow() ? null : $store->localNow()->endOfDay()->utc();
        $product->update(['out_of_stock_until' => $until]);
        ActivityLogger::logModel(auth()->user(), $product, $until ? 'Restaurant marked dish sold out for today' : 'Restaurant marked dish available');
        $this->flash($until ? "{$product->name} is sold out for today. It comes back tomorrow by itself." : "{$product->name} is available again.", 'success');
    }

    public function toggleActive(int $productId): void
    {
        $product = $this->ownProduct($productId);
        $product->update(['is_active' => ! $product->is_active]);
    }

    public function delete(int $productId): void
    {
        $product = $this->ownProduct($productId);
        $product->delete();
        ActivityLogger::logModel(auth()->user(), $product, 'Seller removed product');
        $this->flash("{$product->name} removed.", 'success');
    }

    private function ownProduct(int $productId): Product
    {
        $product = Product::where('store_id', $this->shop()->id)->find($productId);
        abort_unless($product, 404);

        return $product;
    }

    private function resetForm(): void
    {
        $this->reset(['editingHasChoices', 'editingId', 'name', 'description', 'categoryId', 'price', 'discountPercent', 'maxCartQuantity', 'photos', 'uploads', 'newUploads', 'editingPending', 'foodType', 'groupIds',
            'brand', 'model', 'warranty', 'unitValue', 'unit', 'sizes', 'colours', 'otherColours', 'needsPrescription', 'sellBy', 'packs', 'openedAt', 'copiedFrom', 'voiceUsed',
            'highlightsText', 'detailRows', 'faqRows']);
        $this->stock = '0';
        $this->isActive = true;
        $this->creating = false;
        $this->resetErrorBag();
        $this->voiceClear();
    }

    private function flash(string $message, string $type): void
    {
        $this->flashMessage = $message;
        $this->flashType = $type;
    }

    public function render()
    {
        $store = $this->shop();

        $products = Product::where('store_id', $store->id)
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->with('category:id,name')->withCount('activeVariants')->orderBy('name')->paginate(25);
        // The newest decided-or-waiting change of each product on this page (a replaced one is never shown).
        $latestChanges = \App\Models\PendingChange::where('changeable_type', (new Product)->getMorphClass())
            ->whereIn('changeable_id', $products->pluck('id'))->where('status', '!=', \App\Models\PendingChange::REPLACED)
            ->orderBy('id')->get()->keyBy('changeable_id');

        return view('livewire.seller.products', [
            'products' => $products,
            'latestChanges' => $latestChanges,
            'categories' => \App\Support\Fresh::offeredTo(MarketplaceCategory::where('module', $store->module)->where('is_active', true), $store)->orderBy('position')->orderBy('name')->get(['id', 'name', 'parent_id', 'fresh_tab', 'fresh_sub']),
            'changesWait' => ProductApproval::required($store, $this->shopScope($store)),
            'readyItems' => $this->creating ? [] : \App\Support\Fresh::readyFor($store),
            'currencySymbol' => Setting::get('locale.currency_symbol', '₹'),
            'maxPhotos' => self::MAX_PHOTOS,
            'isRestaurant' => $store->isRestaurant(),
            'foodTypes' => FoodSettings::FOOD_TYPES,
            'addOnGroups' => $store->isRestaurant() ? $store->addOnGroups()->where('is_active', true)->get(['id', 'name', 'min_select', 'max_select']) : collect(),
            // Shop types (owner 2026-12-06).
            'shopType' => ShopTypes::of($store),
            'typeInfo' => ShopTypes::get(ShopTypes::of($store)),
            'needsShopType' => ! $store->isRestaurant() && $store->shop_type === null,
            // A Fresh kind is not shown at all until Super Admin lets fresh shops join.
            'shopTypes' => collect(ShopTypes::TYPES)->reject(fn ($t, $key) => \App\Support\Fresh::isKind($key) && ! ShopTypes::isOpen($key))->map(fn ($t, $key) => $t + ['open' => ShopTypes::isOpen($key)]),
            'units' => ShopTypes::units(ShopTypes::of($store)),
            // Asked once, after a first product added with the timed form (shops from before 2026-12-06 are not asked).
            'askHelp' => ! $store->isRestaurant() && $store->first_add_help === null && ! $this->creating
                && Product::where('store_id', $store->id)->oldest('id')->value('added_via') !== null,
        ])->layout('components.layouts.seller', ['title' => $store->isRestaurant() ? 'Menu' : 'Products']);
    }
}
