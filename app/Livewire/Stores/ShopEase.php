<?php

namespace App\Livewire\Stores;

use App\Models\Product;
use App\Models\Store;
use App\Services\AuthorizationService;
use App\Support\ShopTypes;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Admin → Shop ease report (owner 2026-12-06): is adding products easy enough? Against the owner's three targets:
 *   1. one simple product in 5 minutes (the Add a product form, timed from opening it to saving);
 *   2. ten simple products in 15 minutes (a shop's first ten timed products, any way: form, copy, Add many);
 *   3. 90% of new shops add products without help (the one-tap question after the first product).
 * Times exclude photo processing and approval (the timer stops at Save). Per kind of shop, within the admin's scope.
 */
class ShopEase extends Component
{
    public const ONE_TARGET = 300;

    public const TEN_TARGET = 900;

    public const SELF_TARGET = 90;

    #[Url]
    public string $days = '90';

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionAnywhere('stores.manage'), 403, 'You do not have permission to manage stores.');
    }

    private static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $n = count($values);

        return $n % 2 ? (float) $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
    }

    private static function percent(int $part, int $of): ?int
    {
        return $of > 0 ? (int) round($part / $of * 100) : null;
    }

    /** One row per kind of shop, plus "All shops" first. */
    public function rows(): array
    {
        $stores = app(AuthorizationService::class)
            ->scopeQuery(Store::query(), auth()->user(), 'stores.manage', ['zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id'])
            ->where('module', '!=', 'food')
            ->notTestShop() // owner 2026-12-06: walk-throughs with the test logins must not count as a real seller's time
            ->get(['id', 'shop_type', 'first_add_help']);
        $since = $this->days === 'all' ? null : now()->subDays(max(1, (int) $this->days));
        $timed = Product::withTrashed()
            ->whereIn('store_id', $stores->pluck('id'))
            ->whereNotNull('added_via')->whereNotNull('add_seconds')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->orderBy('id')
            ->get(['id', 'store_id', 'add_seconds', 'added_via'])
            ->groupBy('store_id');

        $groups = ['all' => $stores] + $stores->groupBy(fn ($s) => $s->shop_type ?? 'unset')->all();
        $rows = [];
        foreach ($groups as $type => $group) {
            $products = $group->flatMap(fn ($s) => $timed->get($s->id, collect()));
            $single = $products->whereIn('added_via', ['form', 'voice', 'copy'])->pluck('add_seconds')->map(fn ($v) => (int) $v)->all();
            $tens = $group->map(fn ($s) => $timed->get($s->id, collect()))->filter(fn ($p) => $p->count() >= 10)
                ->map(fn ($p) => (int) $p->take(10)->sum('add_seconds'))->values()->all();
            $answered = $group->whereNotNull('first_add_help');
            $self = $answered->where('first_add_help', 'self')->count();
            $rows[] = [
                'type' => $type,
                'label' => $type === 'all' ? 'All shops' : ($type === 'unset' ? 'Kind not chosen' : (ShopTypes::get($type)['icon'].' '.ShopTypes::get($type)['label'])),
                'shops' => $group->count(),
                'timed' => count($single),
                'one_median' => self::median($single),
                'one_within' => self::percent(count(array_filter($single, fn ($v) => $v <= self::ONE_TARGET)), count($single)),
                'ten_shops' => count($tens),
                'ten_median' => self::median($tens),
                'ten_within' => self::percent(count(array_filter($tens, fn ($v) => $v <= self::TEN_TARGET)), count($tens)),
                'answered' => $answered->count(),
                'self' => self::percent($self, $answered->count()),
                'via' => $products->countBy('added_via')->sortDesc()->all(),
            ];
        }

        return $rows;
    }

    public function render()
    {
        return view('livewire.stores.shop-ease', ['rows' => $this->rows()])
            ->layout('layouts.admin', ['title' => 'Shop ease report']);
    }
}
