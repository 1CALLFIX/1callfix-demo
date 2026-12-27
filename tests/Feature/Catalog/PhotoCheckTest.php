<?php

namespace Tests\Feature\Catalog;

use App\Livewire\Customer\Catalog\CategoryShow;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\PhotoSize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Owner 2026-12-27: every service photo HD, used once, and downloaded at the size the page shows. */
class PhotoCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_photos_are_asked_for_at_the_size_shown_and_our_own_uploads_are_untouched(): void
    {
        $this->assertSame('https://images.unsplash.com/photo-1-a?w=200&h=200&q=65&auto=format&fit=crop',
            PhotoSize::url('https://images.unsplash.com/photo-1-a?w=1200&q=80&auto=format&fit=crop', 200, 200));
        $this->assertSame('/storage/services/x.jpg', PhotoSize::url('/storage/services/x.jpg', 200, 200));
        $this->assertNull(PhotoSize::url(null, 200, 200));
    }

    public function test_a_category_page_never_loads_the_full_size_photo(): void
    {
        $photo = 'https://images.unsplash.com/photo-1650569663281-44a28c984e2a?w=1200&q=80&auto=format&fit=crop';
        $c = ServiceCategory::create(['module' => 'service', 'name' => 'Bike Service', 'is_active' => true, 'image' => $photo]);
        Service::create(['category_id' => $c->id, 'name' => 'Bike Full Service', 'base_price' => 499, 'is_active' => true, 'cover_image' => $photo]);

        $html = html_entity_decode(Livewire::test(CategoryShow::class, ['category' => $c])->assertSee('Bike Full Service')->html());

        preg_match_all('/<img[^>]+src="(https:\/\/images\.unsplash[^"]+)"/', $html, $m);
        $this->assertGreaterThanOrEqual(2, count($m[1]), 'category photo and service card');
        foreach ($m[1] as $src) {
            $this->assertMatchesRegularExpression('/\?w=(\d{2,3})&h=\d+&q=65/', $src);
        }
    }

    public function test_only_the_checked_photo_is_replaced_and_no_photo_is_given_twice(): void
    {
        $m = require database_path('migrations/2026_12_27_600000_photo_check_all_services.php');
        $new = array_column($m::PHOTOS, 3);
        $this->assertCount(count($new), array_unique($new));

        $row = collect($m::PHOTOS)->first(fn ($r) => $r[0] === 'services');
        $c = ServiceCategory::create(['module' => 'service', 'name' => 'AC', 'is_active' => true]);
        $s = new Service(['category_id' => $c->id, 'name' => 'A', 'base_price' => 1, 'cover_image' => $m::value($row[2])]);
        $s->id = $row[1];
        $s->save();

        $m->up();
        $this->assertSame($m::value($row[3]), $s->refresh()->cover_image);
        $m->down();
        $this->assertSame($m::value($row[2]), $s->refresh()->cover_image);

        $s->update(['cover_image' => 'services/ours.jpg']);
        $m->up();
        $this->assertSame('services/ours.jpg', $s->refresh()->cover_image);
    }
}
