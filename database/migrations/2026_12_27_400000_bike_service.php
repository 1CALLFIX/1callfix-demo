<?php

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use App\Services\Catalog\CategorySplitter;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner 2026-12-27: "Please add bike service". A category of its own, because job offers match partners by category.
 * Four jobs are lines 207-210 of the old sheet; Full Service is the regular one people mean by "bike service".
 * Placed after IT & Networking; a database without that category (tests, a fresh install) is left alone. Data only.
 */
return new class extends Migration
{
    /** subcategory => [job => [price, minutes, description]]; "+" = Starts From */
    private const JOBS = [
        'Service & Repairs' => [
            'Bike Full Service' => ['499', 90, 'Regular service at your place. Engine oil and spare parts are extra.'],
            'Bike General Checkup' => ['199', 45, 'Brakes, chain, lights, battery and tyres checked at your place.'],
            'Bike Minor Repairs' => ['299+', 60, 'Small repairs at your place. Spare parts are extra.'],
        ],
        'Puncture & Breakdown' => [
            'Bike Puncture Repair' => ['149', 30, 'Puncture repaired where your bike is. A new tube or tyre is extra.'],
            'Bike Breakdown Help' => ['299+', 60, 'A mechanic comes to your bike. Spare parts are extra.'],
        ],
    ];

    public function up(): void
    {
        $after = ServiceCategory::query()->where('module', 'service')->where('slug', 'it-networking')->first();
        if ($after === null || ServiceCategory::withTrashed()->where('module', 'service')->where('name', 'Bike Service')->exists()) {
            return;
        }

        $splitter = app(CategorySplitter::class);
        $splitter->renumber('service');
        $category = ServiceCategory::create(['module' => 'service', 'name' => 'Bike Service', 'color' => '#F97316', 'is_active' => true,
            'image' => 'https://images.unsplash.com/photo-1650569663281-44a28c984e2a?w=1200&q=80&auto=format&fit=crop',
            'description' => 'Two-wheeler service, repairs and puncture help at your place.',
            'sort_order' => (int) $after->refresh()->sort_order + 5]);
        $splitter->renumber('service');

        $n = 0;
        $sort = (int) Service::withTrashed()->max('sort_order');
        foreach (self::JOBS as $subName => $jobs) {
            $sub = ServiceSubcategory::create(['category_id' => $category->id, 'name' => $subName, 'is_active' => true, 'sort_order' => ++$n * 10]);
            foreach ($jobs as $name => [$price, $minutes, $words]) {
                Service::create(['external_id' => Service::PRICE_NEEDED.str($category->slug.' '.$name)->slug(), 'category_id' => $category->id,
                    'subcategory_id' => $sub->id, 'name' => $name, 'description' => $words, 'base_price' => (int) $price,
                    'price_type' => str_ends_with($price, '+') ? 'quote_on_inspection' : 'fixed', 'duration_estimate_mins' => $minutes,
                    'is_active' => true, 'location_required' => true, 'age_restriction' => false, 'sort_order' => ++$sort]);
            }
        }
    }

    public function down(): void
    {
        // Data only. Switch the category off in Categories, or restore the pre-deploy backup.
    }
};
