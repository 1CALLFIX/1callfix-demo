<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Covers every KYC/withdrawal-restriction lifecycle event — one class,
 * matching LoyaltyPointsNotification/PayoutStatusNotification's own
 * multi-event pattern rather than a notification class per event.
 *
 * Mission Phase 18 (performance/scale audit) finding: the only OTHER real
 * bulk-notify loop found alongside CampaignNotification's (see that
 * class's own docblock) — KycReminderService::dispatchDue() (the daily
 * reminder-milestone cron) already `chunkById(200, ...)`s its provider
 * scan, so it was never a memory risk, but every notify() inside that
 * chunk still ran fully synchronously. Lower severity than Campaign's (a
 * scheduled command overrunning its own tick isn't a live HTTP request
 * timing out), but the same bug shape, found while investigating the
 * first one — implements ShouldQueue for the same reason.
 */
class KycNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $event, private array $channels, private array $context = [])
    {
    }

    /** A rider's KYC result rings on the Rider app; a service partner's on the Partner app. */
    public function pushApp(): string
    {
        return ($this->context['app'] ?? null) === 'rider' ? 'rider' : 'partner';
    }

    /** Someone who joined inside the main app has no Partner app yet: tell them on the app they do have (owner 2026-12-28). */
    public function pushAnyApp(): bool
    {
        return true;
    }

    public function via($notifiable): array
    {
        return $this->channels;
    }

    public function eventKey(): string
    {
        return "kyc.{$this->event}";
    }

    private function copy(): array
    {
        return match ($this->event) {
            'deadline_reminder' => ['subject' => 'KYC completion reminder', 'body' => 'Please complete your KYC documents soon to avoid a withdrawal restriction.'],
            'deadline_warning' => ['subject' => 'KYC deadline approaching', 'body' => 'Your KYC completion deadline is approaching. Please submit any missing documents.'],
            'deadline_final_warning' => ['subject' => 'KYC deadline tomorrow', 'body' => 'Your KYC deadline is tomorrow. Withdrawals will be restricted if KYC is not completed in time.'],
            'withdrawal_restricted' => ['subject' => 'Withdrawals restricted', 'body' => 'Your KYC deadline has passed — withdrawals are temporarily restricted. You can continue accepting and completing jobs. Please complete your KYC or contact your Franchise Office.'],
            'withdrawal_restored' => ['subject' => 'Withdrawals restored', 'body' => 'Your withdrawal eligibility has been restored.'],
            // Partners part B (owner 2026-11-12): plain-language messages through joining.
            'joined' => ['subject' => 'Welcome to 1CallFix', 'body' => 'You have joined. To go live, upload your documents and set up what customers will see — open "Go live" in your partner app.'],
            // Owner 2026-12-02: an admin added a shop for this partner (Admin → Stores → New Store).
            'store_added' => ['subject' => 'Upload your documents to go live', 'body' => 'Your '.($this->context['place'] ?? 'shop').' "'.($this->context['store'] ?? '').'" is added on 1CallFix. To go live, upload your documents: sign in with your mobile number and open "Go live".'],
            'documents_in' => ['subject' => 'We have your documents', 'body' => 'Thank you — all your documents are in. We are checking them and will tell you as soon as you are approved.'],
            'document_rejected' => ['subject' => 'Please upload a document again', 'body' => 'We could not accept your '.($this->context['document'] ?? 'document').': '.($this->context['reason'] ?? 'it was not clear').'. Please upload it again from "Go live".'],
            // Owner 2026-12-30: say what is approved, never "You are approved".
            'kyc_approved' => ($this->context['app'] ?? null) === 'rider'
                ? ['subject' => 'Your rider account is approved', 'body' => 'Congrats! Your rider account has been approved. Go online in the app to start getting deliveries.']
                : ['subject' => 'Your partner account is approved', 'body' => 'Congrats! Your partner account has been approved. Customers can now find you on 1CallFix.'],
            // Owner 2026-12-29: a shop, restaurant, hotel, hall or organiser is approved (App\Support\Partners\ApprovedMessage).
            'business_approved' => ['subject' => $this->context['title'] ?? 'Your business is approved', 'body' => $this->context['line'] ?? 'Your business has been approved.'],
            'kyc_rejected' => ['subject' => 'Not approved yet', 'body' => 'We could not approve you yet: '.rtrim((string) ($this->context['reason'] ?? 'see "Go live" for the details'), '. ').'. If we asked for a document again, open "Go live" and upload it.'],
            'resubmission_required' => ['subject' => 'KYC resubmission required', 'body' => 'Please resubmit the requested KYC document(s).'],
            default => ['subject' => 'KYC update', 'body' => 'There is an update to your KYC status.'],
        };
    }

    public function toMail($notifiable): MailMessage
    {
        $copy = $this->copy();

        $mail = (new MailMessage)->subject($copy['subject'])->line($copy['body']);

        // The joining messages open "Go live" straight away.
        return isset($this->context['link']) ? $mail->action('Open', $this->context['link'])
            : ($this->opensGoLive() ? $mail->action('Go live', \App\Support\Partners\GoLiveLink::url()) : $mail);
    }

    /** The joining messages carry the Go live link: it signs the partner in with a code and opens the upload page. */
    private function opensGoLive(): bool
    {
        return in_array($this->event, ['joined', 'store_added', 'business_approved', 'document_rejected', 'kyc_rejected'], true);
    }

    public function toSms($notifiable): string
    {
        return $this->copy()['body'].(isset($this->context['link']) ? ' '.$this->context['link'] : ($this->opensGoLive() ? ' '.\App\Support\Partners\GoLiveLink::url() : ''));
    }

    public function toPush($notifiable): array
    {
        $copy = $this->copy();

        return ['title' => $copy['subject'], 'body' => $copy['body']];
    }
}
