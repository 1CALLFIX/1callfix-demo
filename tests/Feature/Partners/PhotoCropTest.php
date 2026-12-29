<?php

namespace Tests\Feature\Partners;

use Tests\TestCase;

/**
 * Owner 2026-12-29: the crop screen opens after every photo a shop or partner takes or picks. A new partner photo
 * upload without it fails here; a proof photo that must not be cut goes on the UNCUT list.
 */
class PhotoCropTest extends TestCase
{
    private const FOLDERS = ['partner', 'partners', 'provider', 'seller', 'hotel', 'venue', 'organiser', 'rider', 'products'];

    /** Evidence is sent as it was taken; sheets are not photos. */
    private const UNCUT = ['sparesEvidence', 'safetyPhoto', 'sheet'];

    public function test_every_partner_photo_upload_opens_the_crop_screen(): void
    {
        $seen = 0;
        foreach (self::FOLDERS as $folder) {
            foreach (\Illuminate\Support\Facades\File::allFiles(resource_path('views/livewire/'.$folder)) as $file) {
                preg_match_all('/<input\b(?:\{\{.*?\}\}|[^>])*>/s', $file->getContents(), $inputs);
                foreach ($inputs[0] as $input) {
                    if (! str_contains($input, 'type="file"') || preg_match('/wire:model="('.implode('|', self::UNCUT).')"/', $input)) {
                        continue;
                    }
                    $seen++;
                    $this->assertMatchesRegularExpression('/data-crop="(free|document|\d+:\d+|\{\{.+?\}\})"/', $input, $file->getRelativePathname());
                }
            }
        }
        $this->assertGreaterThanOrEqual(16, $seen);
    }

    public function test_the_admin_product_page_loads_the_crop_screen_itself(): void
    {
        $page = file_get_contents(resource_path('views/livewire/products/edit.blade.php'));
        $this->assertStringContainsString('resources/js/photo-shrink.js', $page);
        $this->assertStringContainsString('resources/css/photo-crop.css', $page);
        $this->assertStringContainsString("@import './photo-crop.css'", file_get_contents(resource_path('css/app.css')));
    }
}
