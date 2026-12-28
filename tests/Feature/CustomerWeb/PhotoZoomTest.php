<?php

namespace Tests\Feature\CustomerWeb;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Owner 2026-12-01: photos zoom like Flipkart / Amazon, one way in every module, but "only wherever and whenever needed,
 * not for every image". Needed = the photos of the item being viewed, and photos somebody must check. Logos, icons,
 * banners, category tiles and the photos on list cards (a tap opens the item) never zoom.
 */
class PhotoZoomTest extends TestCase
{
    use RefreshDatabase;

    /** Every view with a zoom photo. A new one is a decision: add it here only if a closer look helps. */
    private const ZOOMS = [
        // The item being viewed.
        'components/customer/photo-gallery', // halls, property, vehicles, rent / second-hand, events, hotels
        'livewire/customer/shop/product-show',
        'livewire/customer/shop/choice-sheet',
        'livewire/customer/food/restaurant-show', // dishes
        'livewire/customer/hotels/show', // rooms
        // Photos somebody must check.
        'partner/id-card/verify',
        'livewire/seller/orders',
        'livewire/marketplace-returns/index',
        'livewire/marketplace-orders/change-approvals',
        'livewire/parcel-claims/index',
        'livewire/parcel-orders/manage',
        'components/admin/document-cards', // partner and rider documents (was livewire/providers/show)
        'livewire/events/manage',
        'livewire/halls/manage',
        'livewire/homes/manage',
        'livewire/vehicle-listings/manage',
        'livewire/rental-items/manage',
        'livewire/property-sales/manage', // property photos (the papers open on their own page)
    ];

    public function test_only_the_photos_that_need_it_zoom(): void
    {
        $found = [];
        foreach ($this->views() as $view => $html) {
            if (preg_match('/<(img|a)\b[^\n]*?\sdata-zoom[=\s]/', $html)) {
                $found[] = $view;
            }
        }
        sort($found);
        $expected = self::ZOOMS;
        sort($expected);

        $this->assertSame($expected, $found);
    }

    public function test_every_item_page_with_photos_uses_the_shared_gallery_so_it_zooms(): void
    {
        foreach (['events', 'halls', 'homes', 'hotels', 'rent-items', 'vehicles'] as $module) {
            $this->assertStringContainsString('<x-customer.photo-gallery', File::get(resource_path("views/livewire/customer/$module/show.blade.php")), $module);
        }
    }

    public function test_a_zoom_photo_is_never_inside_a_link_button_or_file_picker(): void
    {
        $bad = [];
        foreach ($this->views() as $view => $html) {
            preg_match_all('/<(\/?)(a|button|label)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>|<img\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $html, $m, PREG_SET_ORDER);
            $inside = [];
            foreach ($m as $t) {
                if (($t[2] ?? '') !== '') {
                    $t[1] === '/' ? array_pop($inside) : $inside[] = $t[2].' '.$t[3];

                    continue;
                }
                if (! preg_match('/\sdata-zoom(=|\s)/', $t[0])) {
                    continue;
                }
                foreach ($inside as $outer) {
                    // A link to the picture itself (target=_blank) is the one link that may zoom.
                    if (! (str_starts_with($outer, 'a ') && str_contains($outer, 'target="_blank"'))) {
                        $bad[] = $view.': '.mb_substr($t[0], 0, 80);
                    }
                }
            }
        }

        $this->assertSame([], $bad);
    }

    public function test_the_layouts_that_show_those_photos_carry_the_zoom_once_and_the_others_do_not(): void
    {
        foreach (['components/layouts/customer' => 1, 'components/layouts/seller' => 1, 'layouts/admin' => 1,
            'components/layouts/hotel' => 0, 'components/layouts/organiser' => 0, 'components/layouts/provider' => 0,
            'components/layouts/rider' => 0, 'components/layouts/venue' => 0] as $layout => $times) {
            $this->assertSame($times, substr_count(File::get(resource_path("views/$layout.blade.php")), '<x-photo-zoom />'), $layout);
        }
    }

    public function test_a_page_loads_only_the_small_file_and_never_the_viewer(): void
    {
        $html = Blade::render('<x-photo-zoom />');

        $this->assertStringContainsString('js/photo-zoom.js?v=', $html);
        $this->assertStringNotContainsString('photo-zoom-viewer', $html);
        // Back closes the photo: listened for inline, before Livewire's own history handlers exist.
        $this->assertLessThan(strpos($html, 'type="module"'), strpos($html, "addEventListener('popstate'"));
        $this->assertLessThan(3000, File::size(public_path('js/photo-zoom.js')));
        $this->assertLessThan(25000, File::size(public_path('js/photo-zoom-viewer.js')));
        $this->assertStringContainsString('import(file)', File::get(public_path('js/photo-zoom.js')));
    }

    public function test_the_words_come_from_website_text_in_english_and_telugu(): void
    {
        preg_match('/name="cf-zoom" content="([^"]*)"/', Blade::render('<x-photo-zoom />'), $m);
        $this->assertSame(
            ['close' => 'Close', 'hint' => 'Pinch or double-tap to zoom', 'hint_mouse' => 'Click to zoom', 'previous' => 'Previous photo', 'next' => 'Next photo'],
            json_decode(html_entity_decode($m[1], ENT_QUOTES), true),
        );

        app()->setLocale('te');
        $this->assertStringContainsString('మూసివేయండి', Blade::render('<x-photo-zoom />'));
    }

    /** @return array<string, string> view name => source without Blade comments */
    private function views(): array
    {
        $root = resource_path('views');
        $views = [];
        foreach (File::allFiles($root) as $file) {
            $name = preg_replace('/\.blade\.php$/', '', str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)));
            $views[$name] = preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
        }

        return $views;
    }
}
