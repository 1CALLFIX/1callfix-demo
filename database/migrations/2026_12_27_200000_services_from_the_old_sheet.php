<?php

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner 2026-12-27: the old app's list of 227 services, used as a reference: "add whichever is usable practically".
 * Added here: what one partner can do on a home or office visit, in a category we already have, and is not listed yet.
 * Left out: doctors, nursing, physiotherapy, counselling and lab tests (licensed work), construction sites, gym and
 * yoga, bike and car, massage, data recovery and building outside cleaning. Reasons: docs/deploys/2026-12-27-services-from-sheet.md.
 *
 * Like the first ready-made jobs, all are added switched OFF without a price (Service::needsPrice()). Categories are
 * found by slug: one that is missing is skipped. A job already in its category by name is not added again. Data only.
 */
return new class extends Migration
{
    /** category slug => [subcategory => jobs]. "*" after a job = the final price is known only after seeing it (Starts From). */
    private const JOBS = [
        'appliance-repair' => [
            'Refrigerator/Fridge' => ['Refrigerator | Fridge Repair'],
        ],
        'electrical' => [
            'Switches & Sockets' => ['AC Power Point Fitting', 'Fridge or Washing Machine Point Fitting', 'New Electric Point'],
            'Wiring' => ['Inverter or Stabilizer Connection'],
        ],
        'plumbing' => [
            'Taps & Mixers' => ['Shower Repair or Fitting', 'Sink or Wash Basin Repair', 'Jet Spray (Health Faucet) Fitting'],
            'Pipes & Leaks' => ['Bathroom Tile Grouting'],
            'Toilet & Flush' => ['Toilet Repair'],
            'Water Tank & Motor' => ['Water Tank Leak or Valve Repair'],
        ],
        'carpentry' => [
            'Furniture Repair' => ['Bed or Sofa Repair', 'New Furniture Making*'],
            'Doors & Locks' => ['Window Repair', 'Mosquito Net Fitting', 'Door Lock Opening (Lost Key)'],
        ],
        'interior-design' => [
            'Full Home Interiors' => ['Interior Designer Visit', 'New Home Interior Design*', 'Full Home Renovation*', 'Small Renovation Work*', 'Tiles, Marble or Granite Work*'],
        ],
        'painting' => [
            'Room Painting' => ['Wall Art or Design Painting*'],
            'Full Home Painting' => ['House Front Painting*', 'Full Building Painting*'],
            'Waterproofing' => ['Slab or Wall Leakage Repair*'],
        ],
        'home-cleaning' => [
            'Full Home Cleaning' => ['General Home Cleaning', 'Cleaning After Painting or Work', 'Cleaning After a Party', 'Office Cleaning*'],
        ],
        'pest-control' => [
            'General Pest Control' => ['General Pest Control Treatment'],
            'Bed Bugs' => ['Bed Bug Treatment'],
        ],
        'packers-movers' => [
            'Home Shifting' => ['1 BHK Shifting*', '2 BHK Shifting*', '3 BHK Shifting*'],
        ],
        'installation-gardening' => [
            'Item Installation' => ['Drilling and Wall Hanging'],
            'Landscaping' => ['Landscaping Work*'],
        ],
        'laptop-repair' => [
            'Laptop Repair' => ['Laptop Windows Install', 'Laptop Windows Install with Data Backup', 'Laptop Software Install', 'Laptop Antivirus Install',
                'Laptop Not Switching On', 'Laptop On but No Display', 'Laptop Checkup (Other Problem)'],
        ],
        'computer-repair' => [
            'Desktop Repair' => ['Desktop Windows Install', 'Desktop Windows Install with Data Backup', 'Desktop Software Install', 'Desktop Antivirus Install',
                'Desktop Not Switching On', 'Desktop On but No Display', 'Desktop Checkup (Other Problem)'],
            'Printer Service' => ['Printer Repair', 'Printer Installation'],
        ],
        'cctv' => [
            'CCTV Service' => ['CCTV Repair', 'New CCTV Installation*', 'CCTV Removal or Shifting', 'CCTV Mobile Viewing Setup'],
        ],
        'it-networking' => [
            'Networking' => ['Network (LAN) Problem Repair', 'LAN Cable Laying*', 'Router or Switch Setup', 'Intercom Repair or Fitting', 'Biometric Attendance Machine Setup'],
            'Wi-Fi Setup' => ['Wi-Fi Router Setup', 'Wi-Fi Problem Repair'],
            'Breakdown Help' => ['Engineer Visit for Breakdown'],
        ],
        'beauty-care' => [
            "Men's Salon" => ["Men's Haircut", "Men's Shave", "Men's Facial", "Kids' Haircut"],
            'Mens Bridal Makeup' => ['Groom Makeup'],
            "Women's Salon" => ["Women's Haircut", "Women's Facial"],
            'Womens Bridal Makeup' => ['Bride Makeup'],
            'Mehandi Design' => ['Mehandi for Hands'],
            'Bridal Mehandi' => ['Bridal Mehandi for Hands and Feet'],
        ],
    ];

    public function up(): void
    {
        $sort = (int) Service::withTrashed()->max('sort_order');

        foreach (self::JOBS as $slug => $subs) {
            $category = ServiceCategory::query()->where('module', 'service')->where('slug', $slug)->first();
            if ($category === null) {
                continue;
            }
            foreach ($subs as $subName => $jobs) {
                $sub = ServiceSubcategory::withTrashed()->where('category_id', $category->id)->where('name', $subName)->first()
                    ?? ServiceSubcategory::create(['category_id' => $category->id, 'name' => $subName, 'is_active' => true,
                        'sort_order' => (int) ServiceSubcategory::where('category_id', $category->id)->max('sort_order') + 10]);

                foreach ($jobs as $job) {
                    $name = rtrim($job, '*');
                    $key = Service::PRICE_NEEDED.str($category->slug.' '.$name)->slug();
                    if (Service::withTrashed()->where('external_id', $key)
                        ->orWhere(fn ($q) => $q->where('category_id', $category->id)->where('name', $name))->exists()) {
                        continue;
                    }
                    Service::create(['external_id' => $key, 'category_id' => $category->id, 'subcategory_id' => $sub->id, 'name' => $name,
                        'base_price' => 0, 'price_type' => $name === $job ? 'fixed' : 'quote_on_inspection', 'duration_estimate_mins' => 60,
                        'is_active' => false, 'location_required' => true, 'age_restriction' => false, 'sort_order' => ++$sort]);
                }
            }
        }
    }

    public function down(): void
    {
        // Data only. Jobs are off until priced; archive one in Services, or restore the pre-deploy backup.
    }
};
