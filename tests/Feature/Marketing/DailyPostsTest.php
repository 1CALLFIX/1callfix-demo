<?php

namespace Tests\Feature\Marketing;

use App\Livewire\Marketing\SocialPosts;
use App\Models\Banner;
use App\Models\NotificationCampaign;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Models\SocialPost;
use App\Models\UserPushToken;
use App\Notifications\CampaignNotification;
use App\Services\Marketing\AutoPoster;
use App\Services\Marketing\DailyPosts;
use App\Services\ModuleActivationService;
use App\Support\PushApp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\MarketplaceFixtureHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-29: one module in the morning, one service in the afternoon and one shop in the evening, made once and sent to
 * social media and to the Customer, Partner and Rider apps by themselves.
 */
class DailyPostsTest extends TestCase
{
    use BookingFixtureHelpers;
    use MarketplaceFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private $city;

    private $franchise;

    private $zone;

    private $store;

    private $pro;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 07:00', 'Asia/Kolkata'));
        \App\Models\City::query()->update(['is_active' => false]);
        [, $this->city, $this->franchise, $this->zone] = $this->makeFranchiseTree();
        $this->city->update(['slug' => 'testpur']);
        $this->city->refresh();
        $this->activateMarketplaceModuleFor($this->franchise);
        app(ModuleActivationService::class)->setActive('service', 'franchise', $this->franchise->id, true);

        $this->store = $this->makeStore($this->franchise, $this->zone, null, ['name' => 'Flower Bokey', 'approval_status' => 'approved', 'cover_image' => 'stores/f.jpg']);
        $this->makeProduct($this->store, ['name' => 'Rose bunch', 'images' => ['products/rose.jpg']]);
        $this->pro = $this->makeProviderIn($this->franchise, $this->zone);
        foreach (['shop' => '/testpur/shop', 'service' => '/services', 'food' => '/testpur/food'] as $t => $link) {
            Banner::create(['title' => $t, 'image' => "banners/{$t}.jpg", 'placement' => 'home_top', 'is_active' => true, 'link' => $link, 'sort_order' => 1]);
        }
        $this->service('AC repair', true);
        $this->service('Fan repair', true);
        $this->service('No partner here', false);
        Setting::set(DailyPosts::ON, '1');
    }

    private function service(string $name, bool $partner)
    {
        $c = ServiceCategory::create(['name' => $name.' cat', 'slug' => \Illuminate\Support\Str::slug($name.' cat'), 'module' => 'service', 'is_active' => true]);
        if ($partner) {
            $this->pro->update(['skills' => array_merge((array) $this->pro->skills, [(string) $c->id])]);
        }

        return \App\Models\Service::create(['category_id' => $c->id, 'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'base_price' => 299, 'price_type' => 'fixed',
            'cover_image' => 'https://images.unsplash.com/photo-1?w=1200&auto=format', 'is_active' => true]);
    }

    public function test_three_posts_are_made_for_today_and_tomorrow_only_of_things_people_can_book(): void
    {
        $this->assertSame(6, app(DailyPosts::class)->make());
        $this->assertSame(0, app(DailyPosts::class)->make(), 'made once');

        $today = SocialPost::orderBy('scheduled_for')->limit(3)->get();
        $this->assertSame(['daily_morning', 'daily_afternoon', 'daily_evening'], $today->pluck('source')->all());
        $this->assertSame(['09:00', '13:00', '18:30'], $today->map(fn ($p) => $p->scheduled_for->setTimezone('Asia/Kolkata')->format('H:i'))->all());
        // Owner 2026-12-30: too few shops yet, so the evening is a second service, never the afternoon's.
        $this->assertEqualsCanonicalizing(['AC repair', 'Fan repair'], [$today[1]->title, $today[2]->title], 'the service without a partner is never posted');
        $this->assertStringStartsWith('/testpur/services/', $today[1]->link_url);
        foreach (SocialPost::all() as $p) {
            $this->assertSame('scheduled', $p->status);
            $this->assertNotNull($p->image_path);
            $this->assertSame('service', $p->module, 'food has no restaurant here, and one shop is too few');
            $this->assertContains('app', $p->platforms);
        }
        // One shop only: the shop banner (cakes, furniture ...) would promise too much.
        $this->assertSame(['service', 'service'], SocialPost::where('source', 'daily_morning')->pluck('module')->all());
    }

    public function test_posts_promise_only_what_is_really_there(): void
    {
        Banner::query()->delete();
        foreach (['Cleaning, plumbing and more' => 'clean', 'Everything you need, one app' => 'all', 'Trusted pros' => 'pros'] as $title => $file) {
            Banner::create(['title' => $title, 'image' => "banners/{$file}.jpg", 'placement' => 'home_top', 'is_active' => true, 'link' => '/services', 'sort_order' => 1]);
        }
        \App\Models\Service::where('name', 'AC repair')->first()->replicate(['uuid'])->fill(['name' => 'AC Un-Install', 'slug' => 'ac-un-install'])->save();
        $daily = app(DailyPosts::class);
        $list = fn (string $what) => (fn () => $this->{$what}(\App\Models\City::where('slug', 'testpur')->first()))->call($daily);

        $this->assertSame(['banners/pros.jpg'], $list('modules')->pluck('image')->all());
        $this->assertSame(['AC repair', 'Fan repair'], $list('services')->pluck('title')->all());
        $this->assertStringNotContainsString('cleaning', $list('modules')->first()['en']);

        $this->service('Home cleaning', true);
        $this->assertContains('banners/clean.jpg', $list('modules')->pluck('image')->all(), 'a cleaner joined');
    }

    public function test_the_shop_banner_goes_out_once_there_are_enough_shops(): void
    {
        for ($i = 2; $i <= DailyPosts::ENOUGH_SHOPS; $i++) {
            $this->makeProduct($this->makeStore($this->franchise, $this->zone, null, ['name' => "Shop {$i}", 'approval_status' => 'approved', 'cover_image' => "stores/{$i}.jpg"]));
        }
        app(DailyPosts::class)->make();
        $this->assertEqualsCanonicalizing(['service', 'shop'], SocialPost::where('source', 'daily_morning')->pluck('module')->all());
        $this->assertSame(['shop', 'shop'], SocialPost::where('source', 'daily_evening')->pluck('module')->all());
    }

    public function test_a_drawn_placeholder_picture_or_a_test_row_is_never_posted(): void
    {
        \App\Models\Service::query()->update(['cover_image' => 'data:image/svg+xml;base64,AAAA']);
        $this->store->update(['name' => '[QA] Shop', 'cover_image' => 'stores/q.jpg']);
        app(DailyPosts::class)->make();
        $this->assertSame(0, SocialPost::where('source', 'daily_afternoon')->count());
        $this->assertSame(0, SocialPost::where('title', 'like', '%[QA]%')->count());
    }

    public function test_off_makes_nothing_and_a_deleted_or_skipped_post_does_not_come_back(): void
    {
        Setting::set(DailyPosts::ON, '0');
        $this->assertSame(0, app(DailyPosts::class)->make());
        Setting::set(DailyPosts::ON, '1');
        app(DailyPosts::class)->make();
        SocialPost::oldest('scheduled_for')->first()->delete();
        SocialPost::latest('scheduled_for')->first()->update(['status' => 'skipped', 'skip_reason' => 'Skipped by Ravi']);
        $this->assertSame(0, app(DailyPosts::class)->make());
    }

    public function test_the_teams_own_post_takes_the_slot(): void
    {
        SocialPost::create(['title' => 'New Year', 'platforms' => ['facebook'], 'status' => 'scheduled', 'source' => 'manual',
            'scheduled_for' => CarbonImmutable::parse('2027-01-04 19:00', 'Asia/Kolkata')->utc()]);
        $this->assertSame(5, app(DailyPosts::class)->make());
    }

    public function test_the_app_alert_goes_once_per_person_to_every_app_and_opens_the_page(): void
    {
        $customer = $this->makeCustomer();
        $rider = $this->makeFieldWorkerIn($this->franchise, $this->zone)->user;
        $noApp = $this->makeCustomer();
        $suspended = $this->makeCustomer();
        $suspended->update(['status' => 'suspended']);
        foreach ([[$customer, 'customer'], [$customer, 'partner'], [$this->pro->user, 'partner'], [$rider, 'rider'], [$suspended, 'customer']] as [$u, $app]) {
            UserPushToken::create(['user_id' => $u->id, 'app' => $app, 'token' => "{$app}-{$u->id}"]);
        }
        app(DailyPosts::class)->make();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 13:02', 'Asia/Kolkata'));
        SocialPost::where('source', 'daily_morning')->delete();
        $post = SocialPost::where('source', 'daily_afternoon')->oldest('scheduled_for')->firstOrFail(); // either service
        app(AutoPoster::class)->publishDue();
        app(AutoPoster::class)->publishDue();

        foreach ([[$customer, 'customer'], [$this->pro->user, 'partner'], [$rider, 'rider']] as [$u, $app]) {
            Notification::assertSentToTimes($u, CampaignNotification::class, 1);
            Notification::assertSentTo($u, CampaignNotification::class, fn ($n) => PushApp::tokenFor($u, $n) === "{$app}-{$u->id}"
                && $n->toPush($u)['title'] === $post->title && str_contains($n->pushLink($u), $post->link_url.'?utm_source=app'));
        }
        Notification::assertNotSentTo([$noApp, $suspended], CampaignNotification::class);
        $this->assertSame(1, NotificationCampaign::where('status', 'sent')->count());
        $this->assertSame('posted', $post->fresh()->status);
    }

    public function test_with_two_live_cities_each_city_hears_only_its_own(): void
    {
        [, , $franchise2, $zone2] = $this->makeFranchiseTree();
        $far = $this->makeProviderIn($franchise2, $zone2)->user;
        foreach ([$far, $this->pro->user] as $u) {
            UserPushToken::create(['user_id' => $u->id, 'app' => 'partner', 'token' => 't'.$u->id]);
        }
        app(DailyPosts::class)->make();
        app(\App\Services\Marketing\AppAlert::class)->send(SocialPost::where('city_id', $this->city->id)->first());
        Notification::assertSentTo($this->pro->user, CampaignNotification::class);
        Notification::assertNotSentTo($far, CampaignNotification::class);
    }

    public function test_only_the_super_admin_switches_it_and_off_stops_what_is_waiting(): void
    {
        Setting::set(DailyPosts::ON, '0');
        $staff = $this->makeUserWithPermission('marketing.posts.manage', 'global');
        Livewire::actingAs($staff)->test(SocialPosts::class)->assertDontSeeHtml('data-daily-posts')->call('setDaily', true)->assertForbidden();

        $admin = $this->makeSuperAdmin();
        Livewire::actingAs($admin)->test(SocialPosts::class)->assertSeeHtml('data-daily-posts')
            ->call('setDailyTime', 'evening', '20:00')->call('setDaily', true)->assertSee('6 made for today and tomorrow')
            ->call('setDaily', false);
        $this->assertSame(6, SocialPost::where('status', 'skipped')->count());
        // On again: made afresh.
        Livewire::actingAs($admin)->test(SocialPosts::class)->call('setDaily', true)->assertSee('6 made');
        $this->assertSame('20:00', SocialPost::where('source', 'daily_evening')->where('status', 'scheduled')->first()->scheduled_for->setTimezone('Asia/Kolkata')->format('H:i'));
    }
}
