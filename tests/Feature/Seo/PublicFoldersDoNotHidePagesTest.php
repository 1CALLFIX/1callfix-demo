<?php

namespace Tests\Feature\Seo;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 2026-12-02: /videos went live as a page but showed "not found", because public/videos/ is a real folder (the
 * Shorts ending clips) and the web server serves a folder before Laravel sees the address. No page's first word may
 * be the name of a folder in public/, except the asset folders that are meant to be served as files.
 */
class PublicFoldersDoNotHidePagesTest extends TestCase
{
    private const ASSET_FOLDERS = ['build', 'storage', 'images', 'icons', 'js'];

    public function test_no_page_address_starts_with_a_folder_in_public(): void
    {
        $clashes = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $first = explode('/', trim($route->uri(), '/'))[0] ?? '';
            if ($first === '' || str_contains($first, '{') || in_array($first, self::ASSET_FOLDERS, true)) {
                continue;
            }
            if (is_dir(public_path($first))) {
                $clashes[] = '/'.$route->uri();
            }
        }

        $this->assertSame([], $clashes, 'These pages are hidden by a folder of the same name in public/');
    }
}
