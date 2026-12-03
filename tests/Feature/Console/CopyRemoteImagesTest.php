<?php

namespace Tests\Feature\Console;

use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-11-07: ImgBB pictures are copied onto our own server, shrunk, with a dry run and an undo.
 * Owner 2026-12-03: also products and restaurant dishes from bulk sheets, and postimg links; optional, never automatic.
 */
class CopyRemoteImagesTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RefreshDatabase;

    private function jpeg(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, (int) ($w / 2), (int) ($h / 2), imagecolorallocate($im, 200, 40, 40));
        ob_start();
        imagejpeg($im, null, 95);

        return (string) ob_get_clean();
    }

    /** @return array{0: ServiceCategory, 1: ServiceSubcategory, 2: Service} */
    private function catalog(): array
    {
        $cat = ServiceCategory::create([
            'module' => 'service', 'name' => 'Cat', 'slug' => 'cat',
            'image' => 'https://i.ibb.co/abc/cat.jpg', 'sort_order' => 1, 'is_active' => true,
        ]);
        $sub = ServiceSubcategory::create([
            'category_id' => $cat->id, 'name' => 'Sub', 'slug' => 'sub',
            'image' => 'https://i.ibb.co/abc/broken.jpg', 'sort_order' => 1, 'is_active' => true,
        ]);
        $svc = Service::create([
            'category_id' => $cat->id, 'name' => 'Svc', 'slug' => 'svc', 'cover_image' => 'https://i.ibb.co/abc/big.jpg',
            'base_price' => 200, 'price_type' => 'fixed', 'duration_estimate_mins' => 30,
            'is_active' => true, 'location_required' => true, 'age_restriction' => false, 'sort_order' => 1,
        ]);

        return [$cat, $sub, $svc];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Sleep::fake();
        Http::fake([
            'i.ibb.co/abc/cat.jpg' => Http::response($this->jpeg(300, 300), 200, ['Content-Type' => 'image/jpeg']),
            'i.ibb.co/abc/big.jpg' => Http::response($this->jpeg(3000, 2000), 200, ['Content-Type' => 'image/jpeg']),
            'i.ibb.co/abc/broken.jpg' => Http::response('<html>gone</html>', 200),
            'i.postimg.cc/p1/kettle.jpg' => Http::response($this->jpeg(3000, 3000), 200, ['Content-Type' => 'image/jpeg']),
            'i.postimg.cc/p2/biryani.jpg' => Http::response($this->jpeg(3000, 3000), 200, ['Content-Type' => 'image/jpeg']),
            'i.postimg.cc/p3/gone.jpg' => Http::response('', 404),
        ]);
    }

    /** @return array{0: Product, 1: Product} a shop product (one own photo + one postimg link) and a restaurant dish */
    private function products(): array
    {
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $shop = $this->makeStore($franchise, $zone);
        $hotel = $this->makeStore($franchise, $zone, null, ['module' => \App\Support\Modules::FOOD]);

        $kettle = $this->makeProduct($shop, ['images' => ['products/'.$shop->id.'/own.jpg', 'https://i.postimg.cc/p1/kettle.jpg']]);
        $biryani = $this->makeProduct($hotel, ['images' => ['https://i.postimg.cc/p2/biryani.jpg']]);

        return [$kettle, $biryani];
    }

    public function test_dry_run_changes_nothing(): void
    {
        [$cat, , $svc] = $this->catalog();

        $this->artisan('images:copy-remote')->expectsOutputToContain('Dry run')->assertFailed(); // one broken picture

        $this->assertSame('https://i.ibb.co/abc/cat.jpg', $cat->fresh()->image);
        $this->assertSame('https://i.ibb.co/abc/big.jpg', $svc->fresh()->cover_image);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_apply_copies_shrinks_and_points_items_at_our_copy(): void
    {
        [$cat, $sub, $svc] = $this->catalog();
        $local = ServiceCategory::create([
            'module' => 'service', 'name' => 'Own', 'slug' => 'own',
            'image' => 'categories/own.png', 'sort_order' => 2, 'is_active' => true,
        ]);

        $this->artisan('images:copy-remote --apply')->assertFailed();

        $catPath = $cat->fresh()->image;
        $this->assertStringStartsWith('categories/', $catPath);
        Storage::disk('public')->assertExists($catPath);

        $svcPath = $svc->fresh()->cover_image;
        $this->assertStringStartsWith('services/', $svcPath);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($svcPath));
        $this->assertLessThan(3000, $w, 'big picture was shrunk');
        $this->assertSame(round(3000 / 2000, 2), round($w / $h, 2), 'shape kept');

        $this->assertSame('https://i.ibb.co/abc/broken.jpg', $sub->fresh()->image, 'not a picture: left as it was');
        $this->assertSame('categories/own.png', $local->fresh()->image, 'our own pictures untouched');

        // Undo puts the old addresses back.
        $log = Storage::disk('local')->allFiles('image-moves')[0];
        $this->artisan('images:copy-remote', ['--undo' => 'storage/app/'.$log])->assertSuccessful();
        $this->assertSame('https://i.ibb.co/abc/cat.jpg', $cat->fresh()->image);
        $this->assertSame('https://i.ibb.co/abc/big.jpg', $svc->fresh()->cover_image);
    }

    public function test_running_it_again_does_nothing_more(): void
    {
        $this->catalog();
        $this->artisan('images:copy-remote --apply');
        $files = count(Storage::disk('public')->allFiles());

        $this->artisan('images:copy-remote --apply')->expectsOutputToContain('Moved: 0 of 1 pictures');
        $this->assertCount($files, Storage::disk('public')->allFiles());
    }

    public function test_products_and_dishes_are_copied_at_their_own_size_with_an_undo(): void
    {
        [$kettle, $biryani] = $this->products();

        $this->artisan('images:copy-remote --apply')->expectsOutputToContain('Moved: 2 of 2 pictures')->assertSuccessful();

        $shopId = $kettle->store_id;
        $copy = 'products/'.$shopId.'/'.\App\Support\ProductPhotoLink::copyName('https://i.postimg.cc/p1/kettle.jpg').'.jpg';
        $this->assertSame(['products/'.$shopId.'/own.jpg', $copy], $kettle->fresh()->images, 'own photo kept, order kept');
        $this->assertSame([1000, 1000], array_slice(getimagesizefromstring(Storage::disk('public')->get($copy)), 0, 2), 'product size');

        $dish = $biryani->fresh()->images[0];
        $this->assertStringStartsWith('products/'.$biryani->store_id.'/', $dish);
        $this->assertSame([800, 800], array_slice(getimagesizefromstring(Storage::disk('public')->get($dish)), 0, 2), 'restaurant dish size');

        $log = Storage::disk('local')->allFiles('image-moves')[0];
        $this->artisan('images:copy-remote', ['--undo' => 'storage/app/'.$log])->assertSuccessful();
        $this->assertSame(['products/'.$shopId.'/own.jpg', 'https://i.postimg.cc/p1/kettle.jpg'], $kettle->fresh()->images);
        $this->assertSame(['https://i.postimg.cc/p2/biryani.jpg'], $biryani->fresh()->images);
    }

    public function test_it_is_optional_a_dry_run_changes_nothing_and_links_keep_working(): void
    {
        [$kettle] = $this->products();

        $this->artisan('images:copy-remote')->expectsOutputToContain('Would move: 2 of 2 pictures (dry run)')->assertSuccessful();

        $this->assertSame('https://i.postimg.cc/p1/kettle.jpg', $kettle->fresh()->image_urls[1], 'the link is still used as it is');
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_picks_what_to_copy(): void
    {
        [$kettle] = $this->products();
        [$cat] = $this->catalog();

        $this->artisan('images:copy-remote --apply --only=categories')->expectsOutputToContain('Moved: 1 of 1 pictures')->assertSuccessful();
        $this->assertStringStartsWith('categories/', $cat->fresh()->image);
        $this->assertSame('https://i.postimg.cc/p1/kettle.jpg', $kettle->fresh()->images[1], 'products not asked for: untouched');

        $this->artisan('images:copy-remote --only=dishes')->expectsOutputToContain('Unknown --only: dishes')->assertFailed();
    }

    public function test_a_product_picture_that_cannot_be_downloaded_leaves_the_product_as_it_was(): void
    {
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $p = $this->makeProduct($this->makeStore($franchise, $zone), ['images' => ['https://i.postimg.cc/p3/gone.jpg']]);

        $this->artisan('images:copy-remote --apply --only=products')->expectsOutputToContain('Not copied: 1')->assertFailed();
        $this->assertSame(['https://i.postimg.cc/p3/gone.jpg'], $p->fresh()->images);
    }

    public function test_a_sheet_uploaded_again_with_the_old_link_keeps_our_copy(): void
    {
        [$kettle] = $this->products();
        $kettle->update(['external_id' => 'K-1']);
        $this->artisan('images:copy-remote --apply --only=products');
        $copied = $kettle->fresh()->images;

        // Admin Products → Import with the same old file.
        $result = (new \App\Services\Catalog\ProductImporter)->validateRows(collect([collect([
            'external_id' => 'K-1', 'name' => $kettle->name, 'store_id' => $kettle->store_id, 'price' => 100, 'stock' => 50,
            'images' => Product::photoUrl($copied[0]).' | https://i.postimg.cc/p1/kettle.jpg',
        ])]));
        $this->assertSame([], $result['errors']);
        $this->assertNotSame('https://i.postimg.cc/p1/kettle.jpg', $result['previewRows'][0]['attributes']['images'][1]);
        $this->assertSame($copied[1], $result['previewRows'][0]['attributes']['images'][1]);

        $this->assertSame($copied[1], \App\Support\ProductPhotoLink::ownCopy($copied, 'https://i.postimg.cc/p1/kettle.jpg'));
        $this->assertNull(\App\Support\ProductPhotoLink::ownCopy($copied, 'https://i.postimg.cc/other/x.jpg'));
    }

    public function test_only_free_photo_host_addresses_count(): void
    {
        $c = \App\Console\Commands\CopyRemoteImages::class;
        $this->assertTrue($c::isRemote('https://i.postimg.cc/dt4vCT9n/001-AC-Service.jpg'));
        $this->assertFalse($c::isRemote('https://notpostimg.cc/x.jpg'));
        $this->assertTrue($c::isRemote('https://i.ibb.co/x/y.jpg'));
        $this->assertTrue($c::isRemote('https://ibb.co/x'));
        $this->assertFalse($c::isRemote('https://www.1callfix.com/storage/x.jpg'));
        $this->assertFalse($c::isRemote('https://notibb.co/x.jpg'));
        $this->assertFalse($c::isRemote('categories/x.png'));
    }
}
