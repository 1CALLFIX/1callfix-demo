<?php

namespace App\Livewire\Seller;

use App\Livewire\Seller\Concerns\InteractsWithSeller;
use App\Models\MarketplaceOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Services\ActivityLogger;
use App\Support\FoodSettings;
use Livewire\Component;

/**
 * Seller home: where the shop stands (approval, documents, Commerce switched on here), the open/closed switch, and
 * today's numbers. Opening needs an approved, active shop; customers can only buy when Commerce is on for its area.
 */
class Dashboard extends Component
{
    use InteractsWithSeller;

    public string $notice = '';

    /**
     * Owner 2026-12-06: the road to the first order, numbered, one colour each; empty once the first order is in.
     * Each step: key, title, hint, icon, colour, done, url, button.
     */
    private function firstSteps(Store $store, int $productCount): array
    {
        if (MarketplaceOrder::where('store_id', $store->id)->booked()->exists()) {
            return [];
        }
        $food = $store->isRestaurant();
        $steps = [];
        if (! $food) {
            $steps[] = ['key' => 'type', 'title' => 'Tell us what you sell', 'hint' => 'One tap. The product form then asks only what your kind of shop needs.',
                'icon' => '🏷️', 'colour' => 'violet', 'done' => $store->shop_type !== null, 'url' => route('seller.products', ['new' => 1]), 'button' => 'Choose'];
        }
        $steps[] = ['key' => 'details', 'title' => $food ? 'Restaurant details' : 'Shop details', 'hint' => 'Add your logo or a line about your '.($food ? 'restaurant' : 'shop').'. Customers trust a shop with a face.',
            'icon' => '🏪', 'colour' => 'blue', 'done' => filled($store->logo) || filled($store->description), 'url' => route('seller.shop'), 'button' => 'Add'];
        $steps[] = ['key' => 'product', 'title' => $food ? 'Add your first dish' : 'Add your first product', 'hint' => 'Name, price and stock. Speak it if you like: tap the mic.',
            'icon' => '📦', 'colour' => 'emerald', 'done' => $productCount > 0, 'url' => route('seller.products', ['new' => 1]), 'button' => 'Add'];
        $steps[] = ['key' => 'approved', 'title' => 'We approve your '.($food ? 'restaurant' : 'shop'), 'hint' => 'Upload your documents if we asked for them. We check and approve; nothing else to do.',
            'icon' => '✅', 'colour' => 'amber', 'done' => $store->approval_status === 'approved', 'url' => null, 'button' => ''];
        $steps[] = ['key' => 'open', 'title' => 'Open your '.($food ? 'restaurant' : 'shop'), 'hint' => 'Turn on the switch at the top so customers can order.',
            'icon' => '🟢', 'colour' => 'teal', 'done' => $store->isSellable() && $store->is_open, 'url' => null, 'button' => ''];
        $steps[] = ['key' => 'order', 'title' => 'Your first order', 'hint' => 'Share your '.($food ? 'restaurant' : 'shop').' link on WhatsApp with your regular customers.',
            'icon' => '🎉', 'colour' => 'pink', 'done' => false, 'url' => '#share-my-business', 'button' => 'Share'];

        return $steps;
    }

    /** Orders the shop has received and not yet finished: new (paid or cash), accepted, cooking / packing, ready. */
    private function ordersInProgress(\App\Models\Store $store): int
    {
        return \App\Models\MarketplaceOrder::where('store_id', $store->id)->booked()
            ->whereIn('status', ['pending', 'accepted', 'preparing', 'ready'])->count();
    }

    public function toggleOpen(): void
    {
        $store = $this->shop();
        if (! $store->isSellable()) {
            $this->notice = 'Your shop can open once it is approved.';

            return;
        }
        if (! $store->is_open && $store->missingFssai()) {
            $this->notice = $store->isFreshShop() ? 'Add your FSSAI number in Shop details before you open.' : 'Add your FSSAI licence number on the Restaurant page before you open.';

            return;
        }
        // Owner 2026-11-09: a restaurant / shop cannot close while an order it has is still in progress (until delivered).
        if ($store->is_open && ($inProgress = $this->ordersInProgress($store)) > 0) {
            $this->notice = "{$inProgress} ".($inProgress === 1 ? 'order' : 'orders').' in progress. Close after delivery.';

            return;
        }
        // Fresh: closing also ends "Fresh today", so tomorrow's customers never see an old badge.
        $store->update(['is_open' => ! $store->is_open] + ($store->is_open ? ['fresh_on' => null] : []));
        $this->notice = $store->is_open ? 'Your shop is open for orders.' : 'Your shop is closed. Customers cannot order until you open it.';
    }

    /** Fresh section (2026-12-25): one tap each morning puts the "Fresh today" badge on; tapping again takes it off. */
    public function toggleFreshToday(): void
    {
        $store = $this->shop();
        abort_unless($store->isFreshShop() && \App\Support\FreshSettings::on('fresh.badge_today', $store->settingsScope()), 404);
        if (! $store->isFreshToday() && ! $store->is_open) {
            $this->notice = 'Open your shop first, then tap Fresh today.';

            return;
        }
        $store->update(['fresh_on' => $store->isFreshToday() ? null : $store->localNow()->format('Y-m-d')]);
        $this->notice = $store->isFreshToday() ? 'Customers now see “Fresh today” on your shop, until you close or the day ends.' : 'The “Fresh today” badge is off.';
    }

    /** Food F1: "Busy" adds minutes to the cooking time customers see, for at most Food Settings' hours. */
    public function setBusy(int $minutes): void
    {
        $store = $this->shop();
        abort_unless($store->isRestaurant(), 404);
        if (! in_array($minutes, $this->busyChoices($store), true)) {
            $this->notice = 'Choose one of the listed times.';

            return;
        }
        $hours = (int) FoodSettings::get('food.busy_max_hours', $store->settingsScope());
        $store->update(['busy_extra_minutes' => $minutes, 'busy_until' => now()->addHours($hours)]);
        ActivityLogger::logModel(auth()->user(), $store, 'Restaurant set busy', ['extra_minutes' => $minutes, 'hours' => $hours]);
        $this->notice = "Busy: customers see {$minutes} more minutes. This switches off by itself after {$hours} h.";
    }

    public function clearBusy(): void
    {
        $store = $this->shop();
        $store->update(['busy_extra_minutes' => null, 'busy_until' => null]);
        $this->notice = 'Back to your normal cooking time.';
    }

    /** 10, 20, … up to Food Settings' "most extra time". Empty = no busy button. */
    private function busyChoices(Store $store): array
    {
        $max = (int) FoodSettings::get('food.busy_max_extra_minutes', $store->settingsScope());

        return $max >= 10 ? range(10, $max - ($max % 10), 10) : [];
    }

    public function render()
    {
        $store = $this->shop()->load(['franchise', 'hours']);
        // booked(): unpaid online orders are not orders (NO PAYMENT, NO BOOKING, owner 2026-11-07).
        $today = MarketplaceOrder::where('store_id', $store->id)->booked()->whereDate('created_at', today());
        $productCount = Product::where('store_id', $store->id)->count();

        return view('livewire.seller.dashboard', [
            'firstSteps' => $this->firstSteps($store, $productCount),
            'store' => $store,
            'moduleLive' => $this->shopModuleLive($store),
            'ordersToday' => (clone $today)->count(),
            'salesToday' => (float) (clone $today)->where('status', 'completed')->sum('subtotal'),
            'activeOrders' => MarketplaceOrder::where('store_id', $store->id)->booked()->whereIn('status', ['pending', 'accepted', 'preparing', 'ready'])->count(),
            'productCount' => $productCount,
            'awaitingApproval' => Product::where('store_id', $store->id)->where('is_approved', false)->count(),
            'lowStock' => Product::where('store_id', $store->id)->where('is_active', true)->where('stock', '<=', 3)->orderBy('stock')->limit(5)->get(['id', 'name', 'stock']),
            'currencySymbol' => Setting::get('locale.currency_symbol', '₹'),
            'busyChoices' => $store->isRestaurant() ? $this->busyChoices($store) : [],
            // Restaurant portal 2026-11-04: what needs the restaurant now, at a glance.
            'openProblems' => \App\Models\MarketplaceReturn::where('store_id', $store->id)->where('status', \App\Models\MarketplaceReturn::REQUESTED)->count(),
            'soldOutToday' => $store->isRestaurant() ? Product::where('store_id', $store->id)->where('is_active', true)->where('out_of_stock_until', '>', now())->count() : 0,
        ])->layout('components.layouts.seller', ['title' => 'Home']);
    }
}
