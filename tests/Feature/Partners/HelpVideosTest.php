<?php

namespace Tests\Feature\Partners;

use App\Livewire\HelpVideos\Manage;
use App\Livewire\Partner\Join;
use App\Models\HelpVideo;
use App\Support\HelpVideos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * How-to videos (owner 2026-12-02: "the video will be a youtube video linked to our video section, with this the app
 * will be lighter"). Admin pastes a YouTube link under a topic for customers, partners or riders; /videos and the
 * partner apps show YouTube's small picture and load the player only on a tap.
 */
class HelpVideosTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private function video(array $attrs = []): HelpVideo
    {
        return HelpVideo::create($attrs + ['audience' => 'customer', 'topic' => 'book_service', 'title' => 'Book an AC service', 'youtube_id' => 'dQw4w9WgXcQ', 'language' => 'en', 'is_active' => true]);
    }

    public function test_any_youtube_link_gives_the_video_id(): void
    {
        foreach ([
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ',
            'https://youtu.be/dQw4w9WgXcQ?si=abc', 'https://www.youtube.com/shorts/dQw4w9WgXcQ', 'https://m.youtube.com/watch?v=dQw4w9WgXcQ',
            'https://www.youtube.com/embed/dQw4w9WgXcQ', 'https://www.youtube.com/live/dQw4w9WgXcQ', 'dQw4w9WgXcQ',
        ] as $link) {
            $this->assertSame('dQw4w9WgXcQ', HelpVideos::youtubeId($link), $link);
        }
        foreach (['', 'https://vimeo.com/12345', 'https://example.com/watch?v=dQw4w9WgXcQ', 'not a link'] as $bad) {
            $this->assertNull(HelpVideos::youtubeId($bad), $bad);
        }
    }

    public function test_admin_adds_changes_orders_switches_off_and_deletes_a_video(): void
    {
        $admin = $this->makeSuperAdmin();

        $c = Livewire::actingAs($admin)->test(Manage::class)
            ->set('audience', 'partner')->set('topic', 'join')->set('title', 'Join in two minutes')
            ->set('link', 'https://vimeo.com/1')->call('save')->assertHasErrors('link')
            ->set('link', 'https://youtu.be/abcDEF12345')->assertSeeHtml('data-testid="help-video-preview"')
            ->set('language', 'te')->call('save')->assertHasNoErrors()->assertSee('Added');
        $v = HelpVideo::sole();
        $this->assertSame(['partner', 'join', 'abcDEF12345', 'te', true], [$v->audience, $v->topic, $v->youtube_id, $v->language, $v->is_active]);

        // A second one in the same topic goes last; "up" swaps them.
        $c->set('title', 'Join (English)')->set('link', 'https://youtu.be/zyxWVU98765')->set('language', 'en')->call('save');
        $second = HelpVideo::where('youtube_id', 'zyxWVU98765')->sole();
        $c->call('move', $second->id, -1);
        $this->assertLessThan($v->fresh()->sort_order, $second->fresh()->sort_order);

        $c->call('edit', $v->id)->assertSet('link', 'https://www.youtube.com/watch?v=abcDEF12345')
            ->set('title', 'How to join')->call('save')->assertHasNoErrors();
        $this->assertSame('How to join', $v->fresh()->title);

        $c->call('toggle', $v->id);
        $this->assertFalse($v->fresh()->is_active);

        $c->call('delete', $v->id);
        $this->assertNull(HelpVideo::find($v->id));
    }

    public function test_only_admins_who_manage_the_website_can_change_videos(): void
    {
        $this->actingAs($this->makeUserWithNoPermissions())->get(route('admin.help-videos'))->assertForbidden();
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.help-videos'))->assertOk()->assertSee('How-to videos');
    }

    public function test_the_videos_page_is_light_until_someone_taps_play(): void
    {
        $this->video();
        $this->video(['title' => 'Old video', 'youtube_id' => 'oldOLD12345', 'is_active' => false]);
        $this->video(['audience' => 'partner', 'topic' => 'sell', 'title' => 'Add your products', 'youtube_id' => 'sellSE12345']);

        $html = $this->get(route('customer.videos'))->assertOk()
            ->assertSee('Book a home service')->assertSee('Book an AC service')->assertDontSee('Old video')->assertDontSee('Add your products')
            ->assertSee('https://i.ytimg.com/vi/dQw4w9WgXcQ/mqdefault.jpg', false)
            ->assertSeeHtml('data-share-button')
            ->getContent();
        // The only player on the page sits inside a <template> the browser does not load until the tap.
        $this->assertSame(substr_count($html, '<iframe'), substr_count($html, '<template x-if="on">'));
        $this->assertStringContainsString('youtube-nocookie.com/embed/dQw4w9WgXcQ', $html);

        $this->get(route('customer.videos', ['for' => 'partner']))->assertOk()->assertSee('Add your products')->assertDontSee('Book an AC service');
        $this->get(route('customer.videos', ['for' => 'rider']))->assertOk()->assertSeeHtml('data-testid="videos-empty"');
    }

    public function test_the_page_lives_at_how_to_videos_and_search_engines_see_each_video(): void
    {
        // /videos is a real folder on the server (public/videos: Shorts ending clips), so the page cannot live there.
        $this->assertSame('/how-to-videos', route('customer.videos', [], false));
        $this->assertStringContainsString('RewriteRule ^videos/?$ /how-to-videos [L,R=301]', file_get_contents(public_path('.htaccess')));

        // Empty: not indexed, not in the sitemap.
        $this->get(route('customer.videos'))->assertOk()->assertSee('noindex', false);
        $this->get('/sitemap-static.xml')->assertOk()->assertDontSee('/how-to-videos', false);

        $this->video();
        $html = $this->get(route('customer.videos'))->assertOk()->assertDontSee('noindex', false)
            ->assertSee('"@type":"VideoObject"', false)->assertSee('"embedUrl":"https://www.youtube.com/embed/dQw4w9WgXcQ"', false)
            ->assertSeeHtml('data-testid="help-video-youtube"')->assertSee('https://www.youtube.com/watch?v=dQw4w9WgXcQ', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/"uploadDate":"\d{4}-\d{2}-\d{2}T/', $html);
        $this->get('/sitemap-static.xml')->assertOk()->assertSee('/how-to-videos', false);
    }

    public function test_the_menu_and_help_page_link_to_videos_only_once_there_are_some(): void
    {
        $this->get(route('customer.help'))->assertOk()->assertDontSeeHtml('data-testid="help-videos-link"');
        // Adding a video clears the ready-made public pages, so the link shows at once (not after the page cache ends).
        $before = \App\Support\PageCache::key('/help', 'en', 'web');
        \App\Support\PageCache::put($before, ['html' => 'old help page', 'session' => []]);
        $this->video();
        $after = \App\Support\PageCache::key('/help', 'en', 'web');
        $this->assertNotSame($before, $after);
        $this->assertNull(\App\Support\PageCache::get($after));
        $this->get(route('customer.help'))->assertOk()->assertSeeHtml('data-testid="help-videos-link"')->assertSee(route('customer.videos'), false);
    }

    public function test_partners_watch_in_their_own_app_and_on_go_live(): void
    {
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $owner = $this->makeStoreOwner($franchise, $zone);
        $owner->update(['kyc_status' => 'pending']);
        $this->makeStore($franchise, $zone, $owner, ['approval_status' => 'pending', 'is_active' => false]);
        $seller = $owner->user;

        // No partner videos yet: no link, nothing on Go live.
        $this->actingAs($seller)->get(route('seller.more'))->assertOk()->assertDontSeeHtml('data-testid="partner-videos-link"');
        Livewire::actingAs($seller)->test(Join::class)->assertDontSeeHtml('data-testid="join-watch-how"');

        $this->video(['audience' => 'partner', 'topic' => 'documents', 'title' => 'Upload your ID', 'youtube_id' => 'docsDO12345']);
        $this->actingAs($seller)->get(route('seller.more'))->assertOk()->assertSeeHtml('data-testid="partner-videos-link"');
        $this->actingAs($seller)->get(route('partner.videos'))->assertOk()
            ->assertSee('Upload your ID')->assertSee('1CallFix Seller', false);
        Livewire::actingAs($seller)->test(Join::class)->assertSeeHtml('data-testid="join-watch-how"')->assertSee('Upload your ID');

        // A customer opening the partner screen gets the public page.
        $this->actingAs($this->makeCustomer())->get(route('partner.videos'))->assertRedirect(route('customer.videos'));
    }

    public function test_every_topic_has_english_and_telugu_words(): void
    {
        foreach (HelpVideos::TOPICS as $audience => $topics) {
            foreach ($topics as $topic) {
                $row = \App\Support\SiteText::TEXTS["videos.topic.{$audience}.{$topic}"] ?? null;
                $this->assertNotNull($row, "videos.topic.{$audience}.{$topic}");
                $this->assertNotSame('', $row[3]);
            }
        }
    }
}
