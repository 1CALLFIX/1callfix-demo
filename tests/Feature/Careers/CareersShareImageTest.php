<?php

namespace Tests\Feature\Careers;

use App\Livewire\Careers\Openings;
use App\Models\JobOpening;
use App\Services\Careers\JobShareImage;
use App\Support\InfoPages\CareersPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-07: "on careers page create relevant images to match the job and if we share the job link then they
 * can easily know the job details". Each job has a real photo on the page (owner 2026-12-25), and a shared job link shows a picture with
 * the job's title, place, openings and pay (og:image, 1200 × 630).
 */
class CareersShareImageTest extends TestCase
{
    use RbacTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function sharePath(string $html): string
    {
        $this->assertSame(1, preg_match('~<meta property="og:image" content="[^"]*/storage/(careers/share/[^"]+\.jpg)"~', $html, $m), 'og:image is the job picture');

        return $m[1];
    }

    public function test_a_shared_job_link_shows_a_picture_of_that_job(): void
    {
        $job = JobOpening::where('slug', 'partner-onboarding-executive')->sole();
        $job->update(['pay_text' => '₹15,000 – ₹18,000 a month + incentives']);

        $html = $this->get('/careers/partner-onboarding-executive')->assertOk()
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta property="og:image:height" content="630">', false)
            ->assertSee('<meta property="og:image:alt" content="Partner Onboarding Executive (Field) · Nellore">', false)
            ->assertSee('summary_large_image', false)
            ->assertSee('images/careers/photos/sales.jpg', false)
            ->getContent();

        $path = $this->sharePath($html);
        $this->assertStringStartsWith('careers/share/job-'.$job->id.'-', $path);
        Storage::disk('public')->assertExists($path);
        $size = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1200, 630, 'image/jpeg'], [$size[0], $size[1], $size['mime']]);
    }

    public function test_an_edited_job_gets_a_new_picture_and_an_unchanged_one_is_not_made_again(): void
    {
        $job = JobOpening::where('slug', 'customer-support-executive')->sole();
        $first = app(JobShareImage::class)->forJob($job);
        $this->assertSame($first, app(JobShareImage::class)->forJob($job->fresh()), 'same words: same file');
        $this->assertCount(1, Storage::disk('public')->files('careers/share'));

        $job->update(['openings' => 5]);
        $second = app(JobShareImage::class)->forJob($job->fresh());
        $this->assertNotSame($first, $second, 'WhatsApp keeps a preview by its address: a new address shows the change');
        $this->assertCount(2, Storage::disk('public')->files('careers/share'));
    }

    public function test_the_careers_page_shares_a_picture_of_the_open_jobs_and_each_card_has_its_photo(): void
    {
        $html = $this->get('/careers')->assertOk()
            ->assertSee('images/careers/photos/sales.jpg', false)
            ->assertSee('images/careers/photos/support.jpg', false)
            ->assertSee('images/careers/photos/operations.jpg', false)
            ->getContent();

        $this->assertStringStartsWith('careers/share/careers-', $this->sharePath($html));
    }

    public function test_a_closed_job_makes_no_picture(): void
    {
        JobOpening::where('slug', 'city-operations-marketing-manager')->update(['is_open' => false]);

        $this->get('/careers/city-operations-marketing-manager')->assertOk()->assertDontSee('og:image:width', false);
        $this->assertSame([], Storage::disk('public')->files('careers/share'));
    }

    public function test_every_team_has_a_photo_and_a_drawing_and_a_long_title_still_fits(): void
    {
        foreach ([...CareersPage::teams(), null, 'A team added later'] as $team) {
            $this->assertFileExists(public_path('images/careers/'.CareersPage::shareStyle($team)['art'].'.png'), (string) $team);
            $this->assertFileExists(CareersPage::photoFile($team), (string) $team);
        }

        $job = JobOpening::create([
            'title' => str_repeat('Very Long Job Title For Testing ', 8), 'slug' => 'long-one', 'team' => 'Finance',
            'employment_type' => 'internship', 'location' => 'Visakhapatnam', 'region' => 'Andhra Pradesh', 'openings' => 1,
            'pay_text' => str_repeat('₹9,999 ', 20), 'is_open' => true,
        ]);
        $url = app(JobShareImage::class)->forJob($job);
        $this->assertNotNull($url);
        $this->assertStringContainsString('careers/share/job-'.$job->id.'-', $url);
    }

    public function test_admin_sees_the_share_picture_of_each_open_job(): void
    {
        $id = JobOpening::where('slug', 'partner-onboarding-executive')->value('id');

        Livewire::actingAs($this->makeUserWithPermission('careers.manage', 'global'))->test(Openings::class)
            ->assertSee('data-share-picture="'.$id.'"', false)
            ->assertSee('Share picture');
    }
}
