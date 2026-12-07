<?php

namespace App\Notifications\Careers;

use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Owner 2026-12-07: "whenever a job is applied on careers page a mail should be received on hr@1callfix.com".
 * One email per application (a repeat submit says so in the subject), to CareersPage::hrEmail(). Everything the
 * person filled in, a tap-to-call number, Reply goes to the applicant when they gave an email, and the CV PDF is
 * attached. Queued, so the applicant never waits for the mail server.
 */
class JobApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public JobApplication $application)
    {
        $this->afterCommit();
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function subject(): string
    {
        $a = $this->application;

        return 'New job application: '.$a->jobTitle().' - '.$a->name.($a->submit_count > 1 ? ' (applied again)' : '');
    }

    public function toMail($notifiable): MailMessage
    {
        $a = $this->application->loadMissing('opening');
        $phone = '+91 '.substr($a->phone, 0, 5).' '.substr($a->phone, 5);

        $mail = (new MailMessage)
            ->subject($this->subject())
            ->greeting('New job application')
            ->line('**Job:** '.self::plain($a->jobTitle()))
            ->line('**Name:** '.self::plain($a->name))
            ->line('**Mobile:** ['.$phone.'](tel:+91'.$a->phone.')')
            ->line('**Email:** '.($a->email ? self::plain($a->email) : 'not given'))
            ->line('**City:** '.self::plain($a->city))
            ->line('**Experience:** '.(JobApplication::EXPERIENCE[$a->experience] ?? $a->experience));

        if ($a->current_work) {
            $mail->line('**Works now as:** '.self::plain($a->current_work));
        }
        if ($a->two_wheeler !== null) {
            $mail->line('**Two-wheeler:** '.($a->two_wheeler ? 'Yes' : 'No'));
        }
        if ($a->message) {
            $mail->line('**Message:** '.self::plain($a->message));
        }
        if ($a->submit_count > 1) {
            $mail->line('This person applied for this job before; this is their latest form ('.$a->submit_count.' times in all).');
        }

        $cv = $a->cv_path && Storage::disk('local')->exists($a->cv_path) ? $a->cv_path : null;
        $mail->line($cv ? 'Their CV is attached.' : 'No CV was attached.');

        if ($cv) {
            $mail->attach(Storage::disk('local')->path($cv), [
                'as' => 'CV - '.(Str::slug($a->name) ?: 'applicant').'.pdf',
                'mime' => 'application/pdf',
            ]);
        }
        if ($a->email) {
            $mail->replyTo($a->email, $a->name);
        }

        return $mail->action('Open Job applications', route('admin.careers.applications'))
            ->salutation('Sent by the Careers page on 1callfix.com');
    }

    /** What the applicant typed, shown as typed: no Markdown links, bold or headings; one paragraph. */
    private static function plain(string $text): string
    {
        $text = (string) preg_replace('/\s+/u', ' ', trim($text));

        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $text);
    }
}
