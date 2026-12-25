<?php

namespace App\Livewire\Seller;

use App\Jobs\ReadProductPhotoJob;
use App\Livewire\Concerns\FillsByVoice;
use App\Livewire\Seller\Concerns\InteractsWithSeller;
use App\Models\CatalogItem;
use App\Models\MarketplaceCategory;
use App\Models\Product;
use App\Models\ProductPhotoScan;
use App\Services\ActivityLogger;
use App\Services\Ai\ProductPhotoReader;
use App\Services\Catalog\ProductApproval;
use App\Support\FoodSettings;
use App\Support\MarketplaceSettings;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Owner 2026-11-03: "every shop has many products; if adding them is hard they will not join". Two quick ways to add
 * many products at once, both ending in one list the seller checks (price, stock) before anything is added:
 *  - From our list: pick from the 1CallFix master product list (catalog_items) by category, search, tick;
 *  - From a photo: photograph a price list, bill, shelf or menu; it is read in the background (ReadProductPhotoJob).
 * Added products follow the usual rules: a new item waits for approval when Shop Settings says so; blocked words are
 * refused; a name the shop already has is skipped.
 */
class AddProducts extends Component
{
    use InteractsWithSeller;
    use WithFileUploads;
    use FillsByVoice;

    private const MAX_ROWS = 100;
    private const MAX_PHOTOS = 3;

    /** 2026-12-05: speaking the list comes first — the easiest way for anyone. */
    public string $tab = 'voice';

    // ── from our list ──
    public string $category = '';
    public string $subCategory = '';
    public string $search = '';

    // ── from a photo ──
    public array $photos = [];
    public ?int $scanId = null;

    /** The list to check: key => [name, category_id, price, stock, unit_value, unit, food_type, from]. */
    public array $rows = [];

    /** When this page opened (server clock): the Ease report times adding many (owner 2026-12-06, 10 products in 15 minutes). */
    #[\Livewire\Attributes\Locked]
    public ?int $openedAt = null;

    public function mount(): void
    {
        $this->openedAt = now()->getTimestamp();
    }

    /** 2026-12-05: a whole list said at once ("Chicken biryani 180, veg biryani 150, …") joins the list to check. */
    protected function voiceForm(): array
    {
        $store = $this->shop();
        $restaurant = $store->isRestaurant();
        $fields = [
            'name' => ['prop' => 'name', 'label' => 'Name', 'type' => 'text', 'main' => true, 'max' => 150,
                'hint' => $restaurant ? 'The dish name' : 'The product name as a customer would search it, with the brand when said'],
            'price' => ['prop' => 'price', 'label' => 'Price', 'type' => 'number', 'main' => true, 'hint' => 'Selling price in rupees for one'],
            'category' => ['prop' => 'category_id', 'label' => 'Category', 'type' => 'choice', 'options' => $this->categoryLabels($store),
                'hint' => 'The best-fitting category for this item, even when they did not say one'],
        ];
        if ($restaurant) {
            $fields['food_type'] = ['prop' => 'food_type', 'label' => 'Veg / non-veg', 'type' => 'choice', 'options' => FoodSettings::FOOD_TYPES,
                'hint' => 'From what they said, or clear from the dish (chicken, mutton, fish, prawn = non_veg; egg dishes = egg; paneer, dal, veg = veg)'];
        } else {
            $units = MarketplaceSettings::lines('marketplace.product_units');
            $fields['stock'] = ['prop' => 'stock', 'label' => 'Stock', 'type' => 'number', 'hint' => 'How many they have of this item, only when said'];
            $fields['unit_value'] = ['prop' => 'unit_value', 'label' => 'Size', 'type' => 'number', 'hint' => 'What one item is, e.g. 500 for 500 g; only when said'];
            $fields['unit'] = ['prop' => 'unit', 'label' => 'Unit', 'type' => 'choice', 'options' => array_combine($units, $units), 'hint' => 'Unit of the size, only when said'];
        }

        return [
            'kind' => $restaurant ? 'dishes for their restaurant menu' : 'products for their shop',
            'example' => $restaurant ? 'Chicken biryani 180, veg biryani 150, egg fried rice 120' : 'Titan watch 2500, Fastrack watch 1800, Casio watch 3200',
            'many' => true,
            'fields' => $fields,
        ];
    }

    /** Each item said becomes one row of the list to check. */
    protected function applyVoice(array $items, array $form): array
    {
        $added = 0;
        foreach ($items as $item) {
            if (count($this->rows) >= self::MAX_ROWS || ($item['name'] ?? null) === null) {
                continue;
            }
            $this->rows['v'.substr(md5(uniqid('', true)), 0, 10)] = [
                'name' => $item['name'], 'category_id' => $item['category'] ?? null,
                'price' => isset($item['price']) ? (string) $item['price'] : '',
                'stock' => isset($item['stock']) ? (string) (int) $item['stock'] : '',
                'unit_value' => isset($item['unit_value'], $item['unit']) ? (string) $item['unit_value'] : '',
                'unit' => isset($item['unit_value'], $item['unit']) ? (string) $item['unit'] : '',
                'food_type' => (string) ($item['food_type'] ?? ''), 'from' => 'voice',
            ];
            $added++;
        }

        return $added ? [$added === 1 ? '1 item' : "{$added} items"] : [];
    }

    protected function voiceFilledMessage(array $filled): string
    {
        return 'Added '.$filled[0].' to the list below. Check the prices, then tap the green Add button.';
    }

    /** id => "Parent › Name" of the categories this shop can use. */
    private function categoryLabels($store): array
    {
        return \App\Support\Fresh::offeredTo(MarketplaceCategory::with('parent')->where('module', $store->module)->where('is_active', true), $store)->orderBy('name')->get()
            ->mapWithKeys(fn ($c) => [$c->id => ($c->parent ? $c->parent->name.' › ' : '').$c->name])->sort()->all();
    }

    /** A tap on the veg / egg / non-veg chip of a row. */
    public function setFoodType(string $key, string $type): void
    {
        if (isset($this->rows[$key]) && array_key_exists($type, FoodSettings::FOOD_TYPES)) {
            $this->rows[$key]['food_type'] = $type;
        }
    }

    public string $flashMessage = '';
    public string $flashType = 'success';

    public function updatedCategory(): void
    {
        $this->subCategory = '';
    }

    /** Tick an item of the master list: it joins the list to check. */
    public function pickItem(int $id): void
    {
        $item = CatalogItem::where('is_active', true)->find($id);
        if (! $item) {
            return;
        }
        $key = 'c'.$item->id;
        if (isset($this->rows[$key])) {
            unset($this->rows[$key]);

            return;
        }
        if (count($this->rows) >= self::MAX_ROWS) {
            $this->flash('Up to '.self::MAX_ROWS.' products at a time. Add these first.', 'error');

            return;
        }
        $this->rows[$key] = ['name' => $item->name, 'category_id' => $item->marketplace_category_id, 'price' => '', 'stock' => '', 'unit_value' => '', 'unit' => '', 'food_type' => '', 'from' => 'list'];
    }

    public function removeRow(string $key): void
    {
        unset($this->rows[$key]);
    }

    public function clearRows(): void
    {
        $this->rows = [];
    }

    /** Photos are re-saved as JPEG of at most 2000 px, then read in the background. */
    public function readPhotos(): void
    {
        $store = $this->shop();
        $this->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], ['photos.required' => 'Choose a photo first.'], ['photos.*' => 'photo']);
        if (! MarketplaceSettings::on('marketplace.photo_list_enabled') || ! ProductPhotoReader::configured()) {
            $this->flash('Adding from a photo is not switched on yet. Use "From our list" or add them one by one.', 'error');

            return;
        }
        $limit = (int) MarketplaceSettings::get('marketplace.photo_list_daily_limit');
        $today = ProductPhotoScan::where('store_id', $store->id)->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= $limit) {
            $this->flash("Your shop has read {$limit} photos today, the most for one day. Try again tomorrow.", 'error');

            return;
        }

        $paths = [];
        foreach ($this->photos as $photo) {
            $jpeg = $this->downsize((string) file_get_contents($photo->getRealPath()));
            if ($jpeg === null) {
                $this->addError('photos', 'One photo could not be opened. Try another photo.');

                return;
            }
            $path = 'photo-scans/'.$store->id.'/'.Str::uuid().'.jpg';
            Storage::disk('local')->put($path, $jpeg);
            $paths[] = $path;
        }
        $scan = ProductPhotoScan::create(['store_id' => $store->id, 'user_id' => auth()->id(), 'status' => 'waiting', 'photo_paths' => $paths]);
        ReadProductPhotoJob::dispatch($scan->id);
        ActivityLogger::logModel(auth()->user(), $store, 'Seller sent photos to read into products', ['scan_id' => $scan->id, 'photos' => count($paths)]);
        $this->scanId = $scan->id;
        $this->photos = [];
        $this->flashMessage = '';
    }

    /** Polled while a photo is being read; the items found join the list to check. */
    public function checkScan(): void
    {
        if (! $this->scanId) {
            return;
        }
        $scan = ProductPhotoScan::where('store_id', $this->shop()->id)->find($this->scanId);
        if (! $scan || ! $scan->isFinished()) {
            return;
        }
        $this->scanId = null;
        if ($scan->status === 'failed' || ($scan->items ?? []) === []) {
            $this->flash($scan->error ?: 'No products could be read in this photo.', 'error');

            return;
        }
        $added = 0;
        foreach ($scan->items as $i => $item) {
            if (count($this->rows) >= self::MAX_ROWS) {
                break;
            }
            $this->rows['p'.$scan->id.'_'.$i] = [
                'name' => $item['name'], 'category_id' => $item['category_id'] ?? null,
                'price' => $item['price'] !== null ? (string) $item['price'] : '', 'stock' => $item['quantity'] !== null ? (string) $item['quantity'] : '',
                'unit_value' => $item['unit_value'] !== null ? (string) (float) $item['unit_value'] : '', 'unit' => (string) ($item['unit'] ?? ''), 'food_type' => '', 'from' => 'photo',
            ];
            $added++;
        }
        $this->flash("Read {$added} products from the photo. Check the names and prices below, fill in what is missing, then add them.", 'success');
    }

    /** Adds every checked row as a product of this shop. */
    public function addAll(): void
    {
        $store = $this->shop();
        if ($this->rows === []) {
            $this->flash('Nothing to add yet.', 'error');

            return;
        }
        $restaurant = $store->isRestaurant();
        $units = MarketplaceSettings::lines('marketplace.product_units');
        $rules = [];
        foreach (array_keys($this->rows) as $key) {
            $rules["rows.$key.name"] = ['required', 'string', 'min:2', 'max:150'];
            $rules["rows.$key.price"] = ['required', 'numeric', 'min:1', 'max:10000000'];
            if ($restaurant) {
                // A dish is not counted stock ("Sold out today" is the switch); it must say veg, egg or non-veg (Food F1).
                $rules["rows.$key.food_type"] = ['required', 'in:'.implode(',', array_keys(FoodSettings::FOOD_TYPES))];
            } else {
                $rules["rows.$key.stock"] = ['required', 'integer', 'min:0', 'max:1000000'];
            }
            $rules["rows.$key.unit_value"] = ['nullable', 'numeric', 'gt:0', 'max:100000', "required_with:rows.$key.unit"];
            $rules["rows.$key.unit"] = ['nullable', 'in:'.implode(',', $units), "required_with:rows.$key.unit_value"];
        }
        $this->validate($rules, ['rows.*.food_type.required' => 'Tap veg, egg or non-veg.'], collect(array_keys($this->rows))->flatMap(fn ($k) => [
            "rows.$k.name" => 'name', "rows.$k.price" => 'price', "rows.$k.stock" => 'stock', "rows.$k.unit_value" => 'amount', "rows.$k.unit" => 'unit',
        ])->all());

        $validCategories = \App\Support\Fresh::offeredTo(MarketplaceCategory::where('module', $store->module)->where('is_active', true), $store)->pluck('id')->all();
        // Trusted shops (2026-12-05): an item from our list (name unchanged) or from a trusted shop shows at once.
        $scope = $this->shopScope($store);
        $trustedOrOff = ! ProductApproval::newProductWaits($store, $scope);
        $existing = Product::where('store_id', $store->id)->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->flip();
        $added = [];
        $waiting = 0;
        $skipped = [];
        foreach ($this->rows as $key => $row) {
            $name = trim($row['name']);
            // A restaurant sells food: the shop's blocked words (food, medicine …) are for Commerce only, as in Products.
            if (! $restaurant && ($word = MarketplaceSettings::blockedWordIn($name)) !== null) {
                $skipped[] = "{$name} (“{$word}” cannot be sold)";

                continue;
            }
            if ($existing->has(mb_strtolower($name))) {
                $skipped[] = "{$name} (already in your shop)";
                unset($this->rows[$key]);

                continue;
            }
            // A list row's key is "c" + the master-list id; the name is checked against the list on the server.
            $listId = preg_match('/^c(\d+)$/', (string) $key, $m) ? (int) $m[1] : null;
            $waits = ! $trustedOrOff && ! ProductApproval::isFromOurList($name, $listId);
            $product = Product::create([
                'store_id' => $store->id,
                'marketplace_category_id' => in_array((int) $row['category_id'], $validCategories, true) ? (int) $row['category_id'] : null,
                'name' => $name,
                'price' => round((float) $row['price'], 2),
                'stock' => $restaurant ? Products::RESTAURANT_STOCK : (int) $row['stock'],
                'unit_value' => $restaurant || $row['unit_value'] === '' ? null : round((float) $row['unit_value'], 3),
                'unit' => $restaurant || $row['unit'] === '' ? null : $row['unit'],
                'food_type' => $restaurant ? $row['food_type'] : null,
                'tax_percent' => 0,
                'is_active' => true,
                'is_approved' => ! $waits,
                'added_via' => in_array($row['from'] ?? '', ['voice', 'list', 'photo'], true) ? $row['from'] : 'many',
            ]);
            if ($waits) {
                ProductApproval::settle($product, $store, $scope); // the automatic checks (2026-12-06)
            }
            $waiting += $product->is_approved ? 0 : 1;
            $existing->put(mb_strtolower($name), true);
            $added[] = $product->id;
            unset($this->rows[$key]);
        }
        // The Ease report (owner 2026-12-06): the time since this page opened, or since the last batch, shared by the
        // products added now. Over an hour = the page was left open, not counted.
        $elapsed = $this->openedAt !== null ? now()->getTimestamp() - $this->openedAt : null;
        if ($added && $elapsed !== null && $elapsed >= 0 && $elapsed <= 3600) {
            Product::whereIn('id', $added)->update(['add_seconds' => intdiv($elapsed, count($added))]);
        }
        if ($added) {
            $this->openedAt = now()->getTimestamp();
        }
        ActivityLogger::logModel(auth()->user(), $store, 'Seller added products in bulk', ['added' => count($added), 'skipped' => count($skipped), 'seconds' => $elapsed]);

        $message = count($added).' products added'.match (true) {
            $waiting === 0 => '.',
            $waiting === count($added) => '. They show to customers once approved.',
            default => '. '.(count($added) - $waiting).' show to customers now, '.$waiting.' once approved.',
        };
        if ($skipped) {
            $message .= ' Not added: '.implode(', ', array_slice($skipped, 0, 10)).(count($skipped) > 10 ? ' and '.(count($skipped) - 10).' more' : '').'.';
        }
        $this->flash($message, $added ? 'success' : 'error');
        $this->dispatch('seller-scroll-top');
    }

    /** JPEG, longest side at most 2000 px (the photo reader's sweet spot), or null when it is not a photo. */
    private function downsize(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, 2000 / max($w, $h));
        if ($scale < 1) {
            $resized = imagescale($img, (int) round($w * $scale), (int) round($h * $scale));
            imagedestroy($img);
            $img = $resized;
        }
        ob_start();
        imagejpeg($img, null, 85);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    private function flash(string $message, string $type): void
    {
        $this->flashMessage = $message;
        $this->flashType = $type;
    }

    public function render()
    {
        $store = $this->shop();
        $items = CatalogItem::where('module', $store->module)->where('is_active', true);
        $categories = (clone $items)->select('category')->distinct()->orderBy('category')->pluck('category');
        $subCategories = $this->category === '' ? collect() : (clone $items)->where('category', $this->category)->select('sub_category')->distinct()->orderBy('sub_category')->pluck('sub_category');
        $list = ($this->category === '' && trim($this->search) === '') ? collect() : (clone $items)
            ->when($this->category !== '', fn ($q) => $q->where('category', $this->category))
            ->when($this->subCategory !== '', fn ($q) => $q->where('sub_category', $this->subCategory))
            ->when(trim($this->search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))
            ->orderBy('sub_category')->orderBy('name')->limit(150)->get();
        $have = Product::where('store_id', $store->id)->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->flip();

        return view('livewire.seller.add-products', [
            'categories' => $categories,
            'subCategories' => $subCategories,
            'list' => $list,
            'have' => $have,
            'shopCategories' => $this->categoryLabels($store),
            'units' => MarketplaceSettings::lines('marketplace.product_units'),
            'photoOn' => MarketplaceSettings::on('marketplace.photo_list_enabled') && ProductPhotoReader::configured(),
            'scan' => $this->scanId ? ProductPhotoScan::find($this->scanId) : null,
            'maxPhotos' => self::MAX_PHOTOS,
            'isRestaurant' => $store->isRestaurant(),
            'foodTypes' => FoodSettings::FOOD_TYPES,
        ])->layout('components.layouts.seller', ['title' => 'Add many products']);
    }
}
