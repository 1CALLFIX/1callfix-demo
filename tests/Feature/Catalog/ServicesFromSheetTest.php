<?php

namespace Tests\Feature\Catalog;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner 2026-12-27: the practical jobs of the old sheet, added switched off without a price. Runs the real migration. */
class ServicesFromSheetTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORIES = ['Appliance Repair', 'Electrical', 'Plumbing', 'Carpentry', 'Interior Design', 'Painting', 'Home Cleaning', 'Pest Control',
        'Packers & Movers', 'Installation & Gardening', 'Laptop Repair', 'Computer Repair', 'CCTV', 'IT & Networking', 'Beauty Care'];

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_27_200000_services_from_the_old_sheet.php'))->up();
    }

    public function test_every_job_lands_switched_off_in_its_category_once(): void
    {
        foreach (self::CATEGORIES as $name) {
            ServiceCategory::create(['module' => 'service', 'name' => $name, 'is_active' => true]);
        }
        $beauty = ServiceCategory::where('name', 'Beauty Care')->sole();
        $salon = ServiceSubcategory::create(['category_id' => $beauty->id, 'name' => "Men's Salon", 'is_active' => true]);
        // One the team already added by hand, with its price: kept as it is.
        $own = Service::create(['category_id' => $beauty->id, 'subcategory_id' => $salon->id, 'name' => "Men's Shave", 'base_price' => 99, 'is_active' => true]);

        $this->migrate();

        foreach (ServiceCategory::all() as $c) {
            $this->assertGreaterThan(0, $c->services()->count(), $c->name);
        }
        $added = Service::where('id', '!=', $own->id)->get();
        $this->assertTrue($added->every(fn ($s) => ! $s->is_active && $s->needsPrice()));
        $this->assertSame($added->count(), $added->unique(fn ($s) => $s->category_id.$s->name)->count());
        $this->assertSame(0, Service::whereHas('subcategory', fn ($q) => $q->whereColumn('service_subcategories.category_id', '!=', 'services.category_id'))->count());
        $this->assertSame([$own->id], Service::where('name', "Men's Shave")->pluck('id')->all());
        $this->assertSame($salon->id, Service::where('name', "Men's Haircut")->sole()->subcategory_id);
        $this->assertSame('quote_on_inspection', Service::where('name', '2 BHK Shifting')->sole()->price_type);
        $this->assertSame(0, Service::where('name', 'like', '%*%')->count());

        $before = [Service::count(), ServiceSubcategory::count()];
        $this->migrate();
        $this->assertSame($before, [Service::count(), ServiceSubcategory::count()]);
    }

    /** The live order: Home Repairs split, sheet added, then everything priced and switched on. */
    public function test_every_ready_job_is_priced_and_switched_on_and_the_teams_own_choices_stay(): void
    {
        foreach (['Home Repairs', 'Appliance Repair', 'Laptop Repair', 'Computer Repair', 'CCTV', 'IT & Networking', 'Beauty Care'] as $i => $name) {
            ServiceCategory::create(['module' => 'service', 'name' => $name, 'sort_order' => $i, 'is_active' => true]);
        }
        (require database_path('migrations/2026_12_27_100000_home_service_trades.php'))->up();
        $this->migrate();
        Service::where('name', 'Tap Repair')->sole()->update(['base_price' => 175]); // priced by the team, kept off by the team
        Service::where('name', 'Termite Treatment')->sole()->delete();
        $ready = Service::where('external_id', 'like', Service::PRICE_NEEDED.'%')->count();
        $this->assertSame(113, $ready);

        (require database_path('migrations/2026_12_27_300000_price_and_switch_on_ready_jobs.php'))->up();

        $this->assertSame(['Tap Repair'], Service::where('is_active', false)->pluck('name')->all());
        $this->assertSame(175.0, (float) Service::where('name', 'Tap Repair')->sole()->base_price);
        $this->assertSame(0, Service::where('is_active', true)->where('base_price', '<=', 0)->count(), 'nothing can be booked free by mistake');
        $this->assertSame('quote_on_inspection', Service::where('name', 'One Room Painting')->sole()->price_type);
        $this->assertSame('fixed', Service::where('name', 'Ceiling Fan Repair')->sole()->price_type);
    }

    public function test_bike_service_is_its_own_category_with_priced_jobs(): void
    {
        $bike = fn () => (require database_path('migrations/2026_12_27_400000_bike_service.php'))->up();
        $bike();
        $this->assertSame(0, ServiceCategory::count(), 'a database without the live categories is left alone');

        foreach (['CCTV', 'IT & Networking', 'Beauty Care'] as $i => $name) {
            ServiceCategory::create(['module' => 'service', 'name' => $name, 'sort_order' => $i + 1, 'is_active' => true]);
        }
        $bike();
        $bike();

        $this->assertSame(['CCTV', 'IT & Networking', 'Bike Service', 'Beauty Care'], ServiceCategory::orderBy('sort_order')->pluck('name')->all());
        $c = ServiceCategory::where('slug', 'bike-service')->sole();
        $this->assertSame(['Service & Repairs', 'Puncture & Breakdown'], $c->subcategories()->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(5, $c->services()->where('is_active', true)->where('base_price', '>', 0)->count());
        $this->get('/services')->assertSuccessful();
    }

    public function test_every_ready_job_and_its_subcategory_gets_a_photo_and_uploaded_ones_stay(): void
    {
        foreach (['Home Repairs', 'Appliance Repair', 'Laptop Repair', 'Computer Repair', 'CCTV', 'IT & Networking', 'Beauty Care'] as $i => $name) {
            ServiceCategory::create(['module' => 'service', 'name' => $name, 'sort_order' => $i, 'is_active' => true]);
        }
        (require database_path('migrations/2026_12_27_100000_home_service_trades.php'))->up();
        $this->migrate();
        (require database_path('migrations/2026_12_27_400000_bike_service.php'))->up();
        Service::where('name', 'Tap Repair')->sole()->update(['cover_image' => 'services/ours.jpg']);
        ServiceSubcategory::where('name', 'Termite')->sole()->update(['image' => 'subcategories/ours.jpg']);
        $other = Service::create(['category_id' => ServiceCategory::where('name', 'CCTV')->sole()->id, 'name' => 'Printer Repair', 'base_price' => 99, 'is_active' => true]);

        $photos = require database_path('migrations/2026_12_27_500000_photos_for_ready_jobs.php');
        $photos->up();
        $photos->up();

        $ready = Service::where('external_id', 'like', Service::PRICE_NEEDED.'%')->get();
        $this->assertCount(119, $ready);
        $this->assertSame([], $ready->whereNull('cover_image')->pluck('name')->all());
        $this->assertCount(119, $ready->unique('cover_image'), 'no photo is used for two jobs');
        $this->assertEqualsCanonicalizing($ready->pluck('name')->all(), array_keys($photos::PHOTOS));
        $this->assertSame('services/ours.jpg', Service::where('name', 'Tap Repair')->sole()->cover_image);
        $this->assertNull($other->refresh()->cover_image, 'only the ready-made jobs are touched');

        $this->assertSame([], ServiceSubcategory::whereNull('image')->pluck('name')->all());
        $this->assertSame('subcategories/ours.jpg', ServiceSubcategory::where('name', 'Termite')->sole()->image);
        $this->assertSame(Service::where('name', 'Bike Full Service')->sole()->cover_image, ServiceSubcategory::where('name', 'Service & Repairs')->sole()->image);
        $this->get('/services')->assertSuccessful();
    }

    public function test_missing_categories_are_skipped(): void
    {
        $this->migrate();
        $this->assertSame(0, Service::count());
        $this->assertSame(0, ServiceCategory::count());
    }
}
