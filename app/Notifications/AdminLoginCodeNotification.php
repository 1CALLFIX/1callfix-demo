<?php

namespace App\Notifications;

use App\Models\Setting;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The admin sign-in code (owner 2026-11-29: "Login otp same code on mobile & email"). One code, sent by email and, where
 * the live SMS provider is set up, by SMS. Sent at once (not queued): the admin is waiting on the code screen.
 */
class AdminLoginCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly int $expirySeconds,
        public readonly bool $withSms,
        public readonly string $forName = '',
    ) {}

    public function via($notifiable): array
    {
        return $this->withSms ? ['mail', SmsChannel::class] : ['mail'];
    }

    private function minutes(): int
    {
        return max(1, (int) round($this->expirySeconds / 60));
    }

    public function toMail($notifiable): MailMessage
    {
        $platform = Setting::get('branding.platform_name', '1CallFix');
        $mail = (new MailMessage)
            ->subject("{$this->code} is your {$platform} admin sign-in code")
            ->greeting('Admin sign-in code')
            ->line("Use this code to finish signing in to the {$platform} admin panel.");
        if ($this->forName !== '') {
            $mail->line("Sign-in for the test login: {$this->forName}.");
        }

        return $mail
            ->line("**{$this->code}**")
            ->line("It expires in {$this->minutes()} minute(s). Never share it: {$platform} staff will never ask you for it.")
            ->line('Did not try to sign in? Someone has your password. Change it now and tell the Super Admin.');
    }

    public function toSms($notifiable): string
    {
        $platform = Setting::get('branding.platform_name', '1CallFix');

        return "{$this->code} is your {$platform} admin sign-in code. Valid {$this->minutes()} min. Never share it.";
    }
}
