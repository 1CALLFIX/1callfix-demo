<?php

namespace Tests\Feature\Catalog;

use App\Livewire\Services\Manage as ServicesManage;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use App\Models\SlugRedirect;
use App\Support\HomeTrades;
use App\Support\SiteControls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/** Owner 2026-12-27: Home Repairs becomes nine trades. Runs the real migration on a copy of the live layout. */
class HomeServiceTradesTest extends TestCase
{
    use BookingFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private const TRADES = ['Electrical', 'Plumbing', 'Carpentry', 'Interior Design', 'Painting', 'Home Cleaning', 'Pest Control', 'Packers & Movers', 'Installation & Gardening'];

    private ServiceCategory $home;

    private function liveLayout(): void
    {
        $make = fn (string $name, string $slug, int $sort, bool $on = true) => ServiceCategory::create(['module' => 'service', 'name' => $name, 'slug' => $slug, 'image' => 'categories/'.$slug.'.png', 'sort_order' => $sort, 'is_active' => $on]);
        $make('AC Repair', 'ac-repair', 10);
        $make('Appliance Repair', 'appliance-repair', 20);
        $this->home = $make('Home Repairs', 'home-repairs', 30);
        $make('Laptop Repair', 'laptop-repair', 40);
        $make('Events', 'events', 100);
        $make('Deeni Services', 'deeni-services', 900, false);
        foreach (['Plumber' => 'plumber', 'Electrician' => 'electrician', 'Carpenter' => 'carpenter', 'Lock Smith' => 'lock-smith', 'Packers n Movers' => 'packers-n-movers',
            'Home Shifting' => 'home-shifting', 'All items Installation' => 'all-items-installation', 'Artificial & Landscaping' => 'artificial-landscaping'] as $name => $slug) {
            ServiceSubcategory::create(['category_id' => $this->home->id, 'name' => $name, 'slug' => $slug, 'image' => 'subcategories/'.$slug.'.png', 'is_active' => true]);
        }
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_27_100000_home_service_trades.php'))->up();
    }

    private function id(string $name): int
    {
        return (int) ServiceCategory::where('name', $name)->sole()->id;
    }

    public function test_home_repairs_becomes_nine_trades_in_order(): void
    {
        $this->liveLayout();
        $oldSubs = ServiceSubcategory::pluck('id')->all();
        $this->migrate();

        $this->assertSame(['AC Repair', 'Appliance Repair', ...self::TRADES, 'Laptop Repair', 'Events', 'Deeni Services'],
            ServiceCategory::orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(array_map(fn ($n) => $this->id($n), self::TRADES), HomeTrades::ids());

        // The old row is Electrical and its address redirects.
        $this->assertSame('Electrical', $this->home->refresh()->name);
        $this->assertSame('electrical', $this->home->slug);
        $this->assertTrue(SlugRedirect::where('old_slug', 'home-repairs')->where('target_id', $this->home->id)->exists());

        // No old subcategory is lost; each sits in its trade.
        $this->assertSame(count($oldSubs), ServiceSubcategory::whereIn('id', $oldSubs)->count());
        $this->assertSame(['Fans & Lights', 'Switches & Sockets', 'Wiring', 'MCB & Fuse'], $this->home->subcategories()->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame($this->id('Carpentry'), ServiceSubcategory::where('name', 'Doors & Locks')->sole()->category_id);
        $this->assertSame($this->id('Packers & Movers'), ServiceSubcategory::where('name', 'Home Shifting')->sole()->category_id);
        $this->assertSame(0, ServiceSubcategory::whereIn('name', ['Plumber', 'Electrician', 'Carpenter', 'Lock Smith'])->count());
        foreach (self::TRADES as $name) {
            $c = ServiceCategory::where('name', $name)->sole();
            $this->assertNotEmpty($c->image, $name);
            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $c->color);
            $this->assertStringNotContainsString('--', $c->slug);
            $this->assertGreaterThan(0, $c->subcategories()->count(), $name);
        }

        // Ready-made jobs: all switched off, in their own category.
        $this->assertGreaterThan(25, Service::count());
        $this->assertSame(0, Service::where('is_active', true)->count());
        $this->assertSame(0, Service::whereHas('subcategory', fn ($q) => $q->whereColumn('service_subcategories.category_id', '!=', 'services.category_id'))->count());

        // Again: nothing changes.
        $before = [ServiceCategory::count(), ServiceSubcategory::count(), Service::count(), HomeTrades::ids()];
        $this->migrate();
        $this->assertSame($before, [ServiceCategory::count(), ServiceSubcategory::count(), Service::count(), HomeTrades::ids()]);
    }

    public function test_partners_get_the_trades_that_came_out_of_home_repairs_and_not_the_new_ones(): void
    {
        $this->liveLayout();
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $homePro = tap($this->makeProviderIn($franchise, $zone))->update(['skills' => [(string) $this->home->id]]);
        $acPro = tap($this->makeProviderIn($franchise, $zone))->update(['skills' => [$this->id('AC Repair')]]);
        $this->migrate();

        $this->assertEqualsCanonicalizing(array_map(fn ($n) => $this->id($n), ['Electrical', 'Plumbing', 'Carpentry', 'Packers & Movers', 'Installation & Gardening']), $homePro->refresh()->skills);
        $this->assertSame([$this->id('AC Repair')], $acPro->refresh()->skills);
    }

    public function test_a_database_without_home_repairs_is_left_alone(): void
    {
        $c = ServiceCategory::create(['module' => 'service', 'name' => 'Plumbing', 'slug' => 'plumbing', 'sort_order' => 7, 'is_active' => true]);
        $this->migrate();
        $this->assertSame(1, ServiceCategory::count());
        $this->assertSame(7, $c->refresh()->sort_order);
        $this->assertSame([], HomeTrades::ids());
    }

    public function test_a_ready_made_job_cannot_be_switched_on_without_a_price(): void
    {
        $this->liveLayout();
        $this->migrate();
        $job = Service::where('name', 'Tap Repair')->sole();
        $screen = Livewire::actingAs($this->makeSuperAdmin())->test(ServicesManage::class);

        $screen->call('toggleActive', $job->id)->assertHasErrors('permission');
        $screen->call('edit', $job->id)->set('editIsActive', true)->call('update')->assertHasErrors('editBasePrice');
        $this->assertFalse($job->refresh()->is_active);

        $screen->set('editBasePrice', '149')->call('update')->assertHasNoErrors();
        $this->assertTrue($job->refresh()->is_active);

        // A service that is free on purpose is not held back.
        [, $free] = $this->makeCategoryAndService();
        $free->update(['base_price' => 0, 'is_active' => false]);
        $screen->call('toggleActive', $free->id);
        $this->assertTrue($free->refresh()->is_active);
    }

    public function test_the_homepage_has_room_for_every_category(): void
    {
        $this->assertGreaterThanOrEqual(18, SiteControls::categoryLimit());
    }
}
