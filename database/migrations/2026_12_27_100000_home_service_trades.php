<?php

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use App\Services\Catalog\CategorySplitter;
use App\Support\HomeTrades;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner 2026-12-27: "Home Repairs" becomes nine categories of its own trades, because job offers match a partner by
 * CATEGORY (DispatchService::hasSkill): with one category a plumber was also offered carpentry work.
 *
 * The old row is kept as Electrical (same id, old address redirects). Its eight subcategories move into the trade they
 * belong to and are renamed. Partners on Home Repairs get only the trades that came out of it, not the four new ones
 * (Interior Design, Painting, Home Cleaning, Pest Control). Common jobs are added switched OFF without a price: they
 * cannot be switched on until one is entered (Service::needsPrice()).
 *
 * Found by slug, so a database without Home Repairs is left alone. Data only: restore the backup to undo.
 */
return new class extends Migration
{
    private const PHOTO = 'https://images.unsplash.com/photo-%s?w=1200&q=80&auto=format&fit=crop';

    /** Trades that take subcategories out of Home Repairs: name => old subcategory slugs. */
    private const MOVES = [
        'Plumbing' => ['plumber'],
        'Carpentry' => ['carpenter', 'lock-smith'],
        'Packers & Movers' => ['packers-n-movers', 'home-shifting'],
        'Installation & Gardening' => ['all-items-installation', 'artificial-landscaping'],
    ];

    /** Old subcategory slug => new name. home-shifting keeps its name. */
    private const RENAMES = [
        'electrician' => 'Fans & Lights',
        'plumber' => 'Taps & Mixers',
        'carpenter' => 'Furniture Repair',
        'lock-smith' => 'Doors & Locks',
        'packers-n-movers' => 'Packing',
        'all-items-installation' => 'Item Installation',
        'artificial-landscaping' => 'Landscaping',
    ];

    /** Every trade in its order: name => [colour, photo id or null (its own subcategory's photo), [subcategory => jobs]]. */
    private const TRADES = [
        'Electrical' => ['#F59E0B', null, [
            'Fans & Lights' => ['Ceiling Fan Repair', 'Ceiling Fan Installation', 'Light Fitting'],
            'Switches & Sockets' => ['Switch or Socket Repair', 'New Switchboard Fitting'],
            'Wiring' => ['Wiring Repair', 'New Wiring Work'],
            'MCB & Fuse' => ['MCB or Fuse Repair'],
        ]],
        'Plumbing' => ['#0EA5E9', null, [
            'Taps & Mixers' => ['Tap Repair', 'Tap or Mixer Installation'],
            'Pipes & Leaks' => ['Pipe Leak Repair'],
            'Toilet & Flush' => ['Flush Tank Repair', 'Toilet Seat Installation'],
            'Drain Blockage' => ['Drain Blockage Removal'],
            'Water Tank & Motor' => ['Water Tank Cleaning', 'Water Motor Repair'],
        ]],
        'Carpentry' => ['#B45309', null, [
            'Furniture Repair' => ['Furniture Repair Visit'],
            'Doors & Locks' => ['Door Repair', 'Door Lock Repair or Fitting'],
            'Furniture Assembly' => ['Bed or Table Assembly'],
            'Cupboards' => ['Cupboard Repair'],
        ]],
        'Interior Design' => ['#8B5CF6', '1616137422495-1e9e46e2aa77', [
            'Modular Kitchen' => ['Modular Kitchen Work'],
            'Wardrobes' => ['Wardrobe Work'],
            'False Ceiling' => ['False Ceiling Work'],
            'Full Home Interiors' => ['Full Home Interior Work'],
        ]],
        'Painting' => ['#EC4899', '1613844044163-1ad2f2d0b152', [
            'Room Painting' => ['One Room Painting'],
            'Full Home Painting' => ['Full Home Painting Work'],
            'Waterproofing' => ['Roof or Wall Waterproofing'],
        ]],
        'Home Cleaning' => ['#10B981', '1758273238415-01ec03d9ef27', [
            'Full Home Cleaning' => ['Full Home Deep Cleaning'],
            'Bathroom Cleaning' => ['Bathroom Deep Cleaning'],
            'Kitchen Cleaning' => ['Kitchen Deep Cleaning'],
            'Sofa Cleaning' => ['Sofa Shampoo Cleaning'],
        ]],
        'Pest Control' => ['#EF4444', '1670989292166-8b20b9530438', [
            'Cockroach & Ant' => ['Cockroach and Ant Treatment'],
            'Termite' => ['Termite Treatment'],
            'Mosquito' => ['Mosquito Treatment'],
        ]],
        'Packers & Movers' => ['#6366F1', null, [
            'Home Shifting' => ['Home Shifting Within the City'],
            'Packing' => ['Packing Help'],
        ]],
        'Installation & Gardening' => ['#22C55E', null, [
            'Item Installation' => ['TV, Curtain or Shelf Fitting'],
            'Landscaping' => ['Garden Care Visit', 'Artificial Grass Fitting'],
        ]],
    ];

    /** Work whose final price is known only after seeing it: shown as "Starts From". */
    private const STARTS_FROM = ['Interior Design', 'Painting', 'Packers & Movers'];

    public function up(): void
    {
        $home = ServiceCategory::query()->where('module', 'service')->where('slug', 'home-repairs')->first();
        if ($home === null) {
            return;
        }

        $splitter = app(CategorySplitter::class);
        $splitter->renumber('service');
        $place = (int) $home->refresh()->sort_order;
        $oldPhoto = $home->image;

        $ids = $splitter->split($home, 'Electrical', self::MOVES);
        foreach (ServiceSubcategory::query()->whereIn('category_id', $ids)->whereIn('slug', array_keys(self::RENAMES))->get() as $sub) {
            $splitter->renameSubcategory($sub, self::RENAMES[$sub->slug]);
        }

        $order = 0;
        $sorted = [];
        foreach (self::TRADES as $name => [$colour, $photo, $subs]) {
            $category = isset($ids[$name])
                ? ServiceCategory::withTrashed()->findOrFail($ids[$name])
                : ServiceCategory::create(['module' => 'service', 'name' => $name, 'is_active' => (bool) $home->is_active]);

            $n = 0;
            $firstPhoto = null;
            foreach ($subs as $subName => $jobs) {
                $sub = ServiceSubcategory::withTrashed()->where('category_id', $category->id)->where('name', $subName)->first()
                    ?? ServiceSubcategory::create(['category_id' => $category->id, 'name' => $subName, 'is_active' => true]);
                $sub->forceFill(['sort_order' => ++$n * 10])->save();
                $firstPhoto ??= $sub->image;

                foreach ($jobs as $job) {
                    Service::withTrashed()->firstOrCreate(
                        ['external_id' => Service::PRICE_NEEDED.str($name.' '.$job)->slug()],
                        ['category_id' => $category->id, 'subcategory_id' => $sub->id, 'name' => $job, 'base_price' => 0,
                            'price_type' => in_array($name, self::STARTS_FROM, true) ? 'quote_on_inspection' : 'fixed',
                            'duration_estimate_mins' => 60, 'is_active' => false, 'location_required' => true,
                            'age_restriction' => false, 'sort_order' => (int) Service::withTrashed()->max('sort_order') + 1],
                    );
                }
            }

            $category->forceFill([
                'color' => $colour,
                'image' => $photo ? sprintf(self::PHOTO, $photo) : ($firstPhoto ?? $oldPhoto),
                // One step apart inside the old category's gap of ten; renumber() spaces them out again.
                'sort_order' => $place + $order++,
            ])->save();
            $sorted[] = $category->id;
        }

        $splitter->renumber('service');
        HomeTrades::remember($sorted);
    }

    public function down(): void
    {
        // Data only. Restore the pre-deploy backup to undo.
    }
};
