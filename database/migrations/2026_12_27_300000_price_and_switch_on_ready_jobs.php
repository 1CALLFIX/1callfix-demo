<?php

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\ActivityLogger;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner 2026-12-27: "create and activate all the services, after checking I will on/off if provider not available".
 * Prices every ready-made job and switches it on. A job at 0 would be booked free of charge, so one is never switched on
 * without a price. "+" = Starts From: the least the work costs, final price after seeing it (estimate only = visit charge).
 *
 * Only a job still waiting for its price is touched: one the team already priced, switched on or archived stays as it is.
 */
return new class extends Migration
{
    private const PRICES = [
        'appliance-repair' => ['Refrigerator | Fridge Repair' => '599'],
        'electrical' => ['Ceiling Fan Repair' => '199', 'Ceiling Fan Installation' => '249', 'Light Fitting' => '149', 'Switch or Socket Repair' => '149',
            'New Switchboard Fitting' => '349', 'Wiring Repair' => '299', 'New Wiring Work' => '999+', 'MCB or Fuse Repair' => '249',
            'AC Power Point Fitting' => '499', 'Fridge or Washing Machine Point Fitting' => '349', 'New Electric Point' => '299', 'Inverter or Stabilizer Connection' => '399'],
        'plumbing' => ['Tap Repair' => '149', 'Tap or Mixer Installation' => '249', 'Pipe Leak Repair' => '299', 'Flush Tank Repair' => '249',
            'Toilet Seat Installation' => '299', 'Drain Blockage Removal' => '399', 'Water Tank Cleaning' => '599', 'Water Motor Repair' => '499',
            'Shower Repair or Fitting' => '199', 'Sink or Wash Basin Repair' => '299', 'Jet Spray (Health Faucet) Fitting' => '149',
            'Bathroom Tile Grouting' => '799+', 'Toilet Repair' => '399', 'Water Tank Leak or Valve Repair' => '299'],
        'carpentry' => ['Furniture Repair Visit' => '299+', 'Door Repair' => '299', 'Door Lock Repair or Fitting' => '299', 'Bed or Table Assembly' => '499',
            'Cupboard Repair' => '299', 'Bed or Sofa Repair' => '499+', 'New Furniture Making' => '2999+', 'Window Repair' => '299',
            'Mosquito Net Fitting' => '299+', 'Door Lock Opening (Lost Key)' => '399'],
        'interior-design' => ['Modular Kitchen Work' => '49999+', 'Wardrobe Work' => '19999+', 'False Ceiling Work' => '9999+', 'Full Home Interior Work' => '99999+',
            'Interior Designer Visit' => '499', 'New Home Interior Design' => '4999+', 'Full Home Renovation' => '99999+', 'Small Renovation Work' => '4999+',
            'Tiles, Marble or Granite Work' => '2999+'],
        'painting' => ['One Room Painting' => '2999+', 'Full Home Painting Work' => '9999+', 'Roof or Wall Waterproofing' => '2999+', 'Wall Art or Design Painting' => '1999+',
            'House Front Painting' => '7999+', 'Full Building Painting' => '24999+', 'Slab or Wall Leakage Repair' => '1499+'],
        'home-cleaning' => ['Full Home Deep Cleaning' => '2499+', 'Bathroom Deep Cleaning' => '499', 'Kitchen Deep Cleaning' => '999', 'Sofa Shampoo Cleaning' => '599',
            'General Home Cleaning' => '799', 'Cleaning After Painting or Work' => '2499+', 'Cleaning After a Party' => '1499+', 'Office Cleaning' => '1499+'],
        'pest-control' => ['Cockroach and Ant Treatment' => '799', 'Termite Treatment' => '2499+', 'Mosquito Treatment' => '799', 'General Pest Control Treatment' => '999',
            'Bed Bug Treatment' => '1299'],
        'packers-movers' => ['Home Shifting Within the City' => '2999+', 'Packing Help' => '999+', '1 BHK Shifting' => '3499+', '2 BHK Shifting' => '4999+', '3 BHK Shifting' => '6999+'],
        'installation-gardening' => ['TV, Curtain or Shelf Fitting' => '299', 'Garden Care Visit' => '399', 'Artificial Grass Fitting' => '999+', 'Drilling and Wall Hanging' => '149',
            'Landscaping Work' => '4999+'],
        'laptop-repair' => ['Laptop Windows Install' => '499', 'Laptop Windows Install with Data Backup' => '799', 'Laptop Software Install' => '299', 'Laptop Antivirus Install' => '299',
            'Laptop Not Switching On' => '499', 'Laptop On but No Display' => '499', 'Laptop Checkup (Other Problem)' => '299'],
        'computer-repair' => ['Desktop Windows Install' => '499', 'Desktop Windows Install with Data Backup' => '799', 'Desktop Software Install' => '299', 'Desktop Antivirus Install' => '299',
            'Desktop Not Switching On' => '499', 'Desktop On but No Display' => '499', 'Desktop Checkup (Other Problem)' => '299', 'Printer Repair' => '399', 'Printer Installation' => '299'],
        'cctv' => ['CCTV Repair' => '499', 'New CCTV Installation' => '1499+', 'CCTV Removal or Shifting' => '799', 'CCTV Mobile Viewing Setup' => '299'],
        'it-networking' => ['Network (LAN) Problem Repair' => '499', 'LAN Cable Laying' => '499+', 'Router or Switch Setup' => '399', 'Intercom Repair or Fitting' => '499',
            'Biometric Attendance Machine Setup' => '799', 'Wi-Fi Router Setup' => '299', 'Wi-Fi Problem Repair' => '299', 'Engineer Visit for Breakdown' => '499'],
        'beauty-care' => ["Men's Haircut" => '149', "Men's Shave" => '99', "Men's Facial" => '499', "Kids' Haircut" => '149', 'Groom Makeup' => '2999+', "Women's Haircut" => '299',
            "Women's Facial" => '699', 'Bride Makeup' => '5999+', 'Mehandi for Hands' => '499', 'Bridal Mehandi for Hands and Feet' => '2499+'],
    ];

    public function up(): void
    {
        foreach (self::PRICES as $slug => $prices) {
            $category = ServiceCategory::query()->where('module', 'service')->where('slug', $slug)->first();
            if ($category === null) {
                continue;
            }
            $on = [];
            foreach ($prices as $name => $price) {
                $job = Service::query()->where('category_id', $category->id)->where('name', $name)->where('is_active', false)->first();
                if ($job === null || ! $job->needsPrice()) {
                    continue;
                }
                $job->update(['base_price' => (int) $price, 'price_type' => str_ends_with((string) $price, '+') ? 'quote_on_inspection' : 'fixed', 'is_active' => true]);
                $on[$name] = (int) $price;
            }
            if ($on !== []) {
                ActivityLogger::logModel(null, $category, 'Ready-made jobs priced and switched on', ['prices' => $on]);
            }
        }
    }

    public function down(): void
    {
        // Data only. Switch jobs off in Services, or restore the pre-deploy backup.
    }
};
