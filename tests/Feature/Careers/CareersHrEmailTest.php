<?php

namespace Tests\Feature\Careers;

use App\Livewire\Careers\Applications;
use App\Livewire\Careers\ApplyForm;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Setting;
use App\Notifications\Careers\JobApplicationReceived;
use App\Support\InfoPages\CareersPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-07: "whenever a job is applied on careers page a mail should be received on hr@1callfix.com".
 */
class CareersHrEmailTest extends TestCase
{
    use RbacTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        RateLimiter::clear('cust-auth:job-apply|ip|127.0.0.1');
        Notification::fake();
    }

    private function apply(string $slug = 'partner-onboarding-executive', ?\Closure $more = null)
    {
        $form = Livewire::test(ApplyForm::class, ['jobId' => JobOpening::where('slug', $slug)->value('id')])
            ->set('name', 'Ravi Kumar')->set('phone', '98765 43210')->set('city', 'Nellore')
            ->set('experience', 'fresher')->set('consent', true);
        if ($slug === 'partner-onboarding-executive') {
            $form->set('twoWheeler', 'yes');
        }
        if ($more) {
            $more($form);
        }

        return $form->call('submit')->assertHasNoErrors()->assertSet('done', true);
    }

    private function sentTo(): array
    {
        $to = [];
        Notification::assertSentTo(new AnonymousNotifiable, JobApplicationReceived::class, function ($n, $channels, $notifiable) use (&$to) {
            $to[] = $notifiable->routes['mail'];

            return true;
        });

        return $to;
    }

    public function test_every_application_is_emailed_to_hr_with_all_details_and_the_cv(): void
    {
        $this->apply(more: fn ($f) => $f->set('email', 'ravi@example.com')->set('currentWork', 'Delivery rider')
            ->set('message', 'I know every street in Nellore')
            ->set('cv', UploadedFile::fake()->create('ravi.pdf', 200, 'application/pdf')));

        $this->assertSame(['hr@1callfix.com'], $this->sentTo());

        $application = JobApplication::sole();
        $mail = (new JobApplicationReceived($application))->toMail(new AnonymousNotifiable);
        $this->assertSame('New job application: Partner Onboarding Executive (Field) - Ravi Kumar', $mail->subject);
        $text = implode("\n", $mail->introLines);
        foreach (['Ravi Kumar', '+91 98765 43210](tel:+919876543210)', 'ravi@example\.com', 'Nellore', 'Fresher', 'Delivery rider', '**Two-wheeler:** Yes', 'I know every street in Nellore', 'CV is attached'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertSame([['ravi@example.com', 'Ravi Kumar']], $mail->replyTo);
        $this->assertCount(1, $mail->attachments);
        $this->assertSame('CV - ravi-kumar.pdf', $mail->attachments[0]['options']['as']);
        $this->assertSame(route('admin.careers.applications'), $mail->actionUrl);
        $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, new JobApplicationReceived($application), 'the applicant never waits for the mail server');
    }

    public function test_without_cv_or_email_the_mail_says_so_and_has_no_reply_to(): void
    {
        $this->apply('customer-support-executive');

        $mail = (new JobApplicationReceived(JobApplication::sole()))->toMail(new AnonymousNotifiable);
        $text = implode("\n", $mail->introLines);
        $this->assertStringContainsString('**Email:** not given', $text);
        $this->assertStringContainsString('No CV was attached.', $text);
        $this->assertStringNotContainsString('Two-wheeler', $text, 'not asked for this job');
        $this->assertSame([], $mail->attachments);
        $this->assertSame([], $mail->replyTo);
    }

    public function test_a_repeat_application_is_emailed_again_and_marked(): void
    {
        $this->apply();
        $this->apply();

        Notification::assertSentTimes(JobApplicationReceived::class, 2);
        $mail = (new JobApplicationReceived(JobApplication::sole()))->toMail(new AnonymousNotifiable);
        $this->assertStringEndsWith('(applied again)', $mail->subject);
    }

    public function test_typed_links_and_formatting_stay_plain_text(): void
    {
        $this->apply(more: fn ($f) => $f->set('message', "Click [here](http://bad.example) **now**\n# Big"));

        $html = (string) (new JobApplicationReceived(JobApplication::sole()))->toMail(new AnonymousNotifiable)->render();
        $this->assertStringNotContainsString('href="http://bad.example"', $html);
        $this->assertStringNotContainsString('now</strong>', $html);
        $this->assertMatchesRegularExpression('~>Message:</strong> Click \[here\]\(http://bad\.example\) \*\*now\*\* # Big</p>~', $html);
    }

    public function test_a_bot_and_a_refused_form_send_no_mail(): void
    {
        Livewire::test(ApplyForm::class)->set('name', 'Bot')->set('phone', '9876543210')->set('city', 'Nellore')
            ->set('experience', 'fresher')->set('consent', true)->set('website', 'spam.example')->call('submit');
        Livewire::test(ApplyForm::class)->set('name', 'Ravi')->set('phone', '12')->call('submit')->assertHasErrors();

        Notification::assertNothingSent();
    }

    public function test_a_mail_problem_never_spoils_the_thanks_screen(): void
    {
        Notification::swap(new class
        {
            public function route(...$args)
            {
                throw new \RuntimeException('mail server down');
            }
        });

        $this->apply();
        $this->assertSame(1, JobApplication::count());
    }

    public function test_super_admin_changes_the_address_and_it_is_audit_logged(): void
    {
        $admin = $this->makeSuperAdmin();

        Livewire::actingAs($admin)->test(Applications::class)
            ->assertSee('hr@1callfix.com')->assertSee('Change')
            ->call('editHrEmail')->assertSet('hrEmail', 'hr@1callfix.com')
            ->set('hrEmail', 'not an email')->call('saveHrEmail')->assertHasErrors('hrEmail')
            ->set('hrEmail', ' Jobs@1CallFix.com ')->call('saveHrEmail')->assertHasNoErrors()
            ->assertSet('hrEmail', null)->assertSee('jobs@1callfix.com');

        $this->assertSame('jobs@1callfix.com', CareersPage::hrEmail());
        $this->assertDatabaseHas('activity_log', ['description' => 'Setting careers.hr_email changed']);

        $this->apply();
        $this->assertSame(['jobs@1callfix.com'], $this->sentTo());
    }

    public function test_a_careers_manager_sees_the_address_but_cannot_change_it(): void
    {
        $manager = $this->makeUserWithPermission('careers.manage', 'global');

        Livewire::actingAs($manager)->test(Applications::class)
            ->assertSee('hr@1callfix.com')->assertDontSee('wire:click="editHrEmail"', false)
            ->call('saveHrEmail')->assertForbidden();
        $this->assertNull(Setting::where('key', CareersPage::HR_EMAIL)->first());
    }

    public function test_a_broken_saved_address_falls_back_to_hr(): void
    {
        Setting::set(CareersPage::HR_EMAIL, 'oops');

        $this->assertSame('hr@1callfix.com', CareersPage::hrEmail());
    }
}
