<?php

namespace Tests\Feature\Careers;

use App\Livewire\Careers\Openings;
use App\Models\JobOpening;
use App\Models\Setting;
use App\Services\Careers\JobPoster;
use App\Services\Marketing\PostIdeas;
use App\Support\SiteText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-25: a detailed poster of each job in English and in Telugu to share on social media, and a real photo on
 * every job. The posters are drawn in the admin's browser (public/js/job-poster.js); the server checks and keeps them.
 */
class JobPosterTest extends TestCase
{
    use RbacTestHelpers;
    use RefreshDatabase;

    private array $drawings = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function job(): JobOpening
    {
        return JobOpening::where('slug', 'partner-onboarding-executive')->sole();
    }

    private function manager()
    {
        return $this->makeUserWithPermission('careers.manage', 'global');
    }

    private function drawing(int $w = 1080, int $h = 1350): string
    {
        // Kept on the test: a fake upload's file is gone as soon as nothing holds it.
        return ($this->drawings[] = UploadedFile::fake()->image('poster.jpg', $w, $h))->getRealPath();
    }

    private function saveBoth(JobOpening $job): void
    {
        foreach (app(JobPoster::class)->missing($job) as $m) {
            $this->assertTrue(app(JobPoster::class)->save($job, $m['lang'], $m['hash'], $this->drawing()));
        }
    }

    public function test_the_launch_jobs_have_telugu_words_and_a_poster_to_draw_in_each_language(): void
    {
        foreach (JobOpening::all() as $job) {
            $this->assertTrue($job->hasTelugu(), $job->slug);
            $this->assertSame(['en', 'te'], array_column(app(JobPoster::class)->missing($job), 'lang'));
        }
        $te = app(JobPoster::class)->card($this->job(), 'te');
        $this->assertSame('నెల్లూరు', $te['meta'][0]);
        $this->assertSame($this->job()->telugu['title'], $te['title']);
        $this->assertSame('en', app()->getLocale(), 'the page keeps its language');
    }

    public function test_the_admin_screen_keeps_a_drawn_poster_and_the_job_page_shares_it(): void
    {
        $job = $this->job();
        $m = app(JobPoster::class)->missing($job)[1];

        Livewire::actingAs($this->manager())->test(Openings::class)
            ->assertSee('data-job-posters', false)
            ->set('posterFile', UploadedFile::fake()->image('poster.jpg', 1080, 1350))
            ->call('savePoster', $job->id, 'te', $m['hash'])
            ->assertSet('posterFile', null)
            ->assertSee('data-poster="'.$job->id.'-te"', false)
            ->assertDontSee('data-poster="'.$job->id.'-en"', false);

        $path = app(JobPoster::class)->path($job, 'te');
        Storage::disk('public')->assertExists($path);
        $this->get('/careers/'.$job->slug)->assertOk()
            ->assertSee('data-public-poster="te"', false)
            ->assertSee(basename($path), false)
            ->assertDontSee('data-public-poster="en"', false);
    }

    public function test_a_wrong_picture_or_an_old_drawing_is_refused(): void
    {
        $job = $this->job();
        $poster = app(JobPoster::class);
        $hash = $poster->missing($job)[0]['hash'];
        $text = tempnam(sys_get_temp_dir(), 'p');
        file_put_contents($text, '<?php echo 1;');

        $this->assertFalse($poster->save($job, 'en', $hash, $this->drawing(800, 800)), 'wrong size');
        $this->assertFalse($poster->save($job, 'en', $hash, $text), 'not a picture');
        $this->assertFalse($poster->save($job, 'hi', $hash, $this->drawing()), 'unknown language');
        $job->update(['openings' => 9]);
        $this->assertFalse($poster->save($job, 'en', $hash, $this->drawing()), 'the job changed meanwhile');
        $this->assertSame([], Storage::disk('public')->allFiles('careers/posters'));
        unlink($text);
    }

    public function test_an_edited_or_closed_job_never_shows_its_old_poster(): void
    {
        $job = $this->job();
        $this->saveBoth($job);
        $this->get('/careers/'.$job->slug)->assertSee('data-public-poster="en"', false);

        $job->update(['pay_text' => '₹15,000 a month']);
        $this->get('/careers/'.$job->slug)->assertDontSee('data-public-poster', false);

        $this->saveBoth($job);
        $job->update(['is_open' => false]);
        $this->get('/careers/'.$job->slug)->assertOk()->assertDontSee('data-public-poster', false);
    }

    public function test_saving_a_poster_needs_the_permission(): void
    {
        $screen = Livewire::actingAs($this->manager())->test(Openings::class);
        $this->actingAs($this->makeUserWithPermission('bookings.view', 'global'));

        $screen->call('savePoster', $this->job()->id, 'en', 'x')->assertForbidden();
    }

    public function test_admin_gives_a_job_its_own_photo_and_telugu_words(): void
    {
        $job = $this->job();
        Livewire::actingAs($this->manager())->test(Openings::class)
            ->call('edit', $job->id)
            ->assertSet('titleTe', $job->telugu['title'])
            ->set('photo', UploadedFile::fake()->image('team.jpg', 1600, 1067))
            ->set('titleTe', 'కొత్త పేరు')
            ->set('perksTe', "ఒకటి\n\nరెండు")
            ->call('save')->assertHasNoErrors();

        $job->refresh();
        Storage::disk('public')->assertExists($job->photo_path);
        $this->assertSame('కొత్త పేరు', $job->telugu['title']);
        $this->assertSame(['ఒకటి', 'రెండు'], $job->telugu['perks']);
        $this->get('/careers')->assertSee($job->photo_path, false)->assertDontSee('photos/sales.jpg', false);

        Livewire::actingAs($this->manager())->test(Openings::class)
            ->call('edit', $job->id)->call('removePhoto')->call('save')->assertHasNoErrors();
        $this->assertNull($job->refresh()->photo_path);
    }

    public function test_a_job_without_telugu_is_offered_the_words_not_a_poster(): void
    {
        $job = $this->job();
        $job->update(['telugu' => null]);

        $this->assertSame(['en'], array_column(app(JobPoster::class)->missing($job), 'lang'));
        $this->assertSame($job->title, $job->words('title', 'te'));
        Livewire::actingAs($this->manager())->test(Openings::class)->assertSee('Add Telugu words');
    }

    public function test_the_telugu_page_shows_the_job_in_telugu(): void
    {
        $job = $this->job();
        Setting::set(SiteText::TELUGU_ENABLED, '1');
        $this->withCookie(SiteText::COOKIE, 'te')->get('/careers/'.$job->slug)->assertOk()
            ->assertSee($job->telugu['title'])->assertSee($job->telugu['duties'][0])->assertSee('నెల్లూరు');
    }

    public function test_the_post_idea_for_a_job_carries_its_poster(): void
    {
        $job = $this->job();
        $this->saveBoth($job);
        $method = new \ReflectionMethod(PostIdeas::class, 'jobs');
        $ideas = json_encode($method->invoke(app(PostIdeas::class), '#Nellore', 'Nellore'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->assertStringContainsString(app(JobPoster::class)->path($job, 'te'), $ideas);
        $this->assertStringContainsString($job->telugu['title'], $ideas);
    }
}
