<?php

namespace App\Services\Security;

use App\Console\Commands\TestAccountsCommand;
use App\Models\User;
use App\Notifications\AdminLoginCodeNotification;
use App\Services\OtpService;
use Illuminate\Support\Facades\Notification;

/**
 * Admin two-step sign-in (owner 2026-11-29: "Login otp same code on mobile & email").
 *
 * After the right password the admin is NOT signed in yet: one 6-digit code (OtpService: hashed at rest, 5 minutes,
 * 5 tries, 30-second resend wait) goes to their email and, once the live SMS provider is set up, to their mobile too.
 * Only the right code signs them in. The session then carries a "passed" mark for that user; the admin panel
 * (EnsureHasAdminAccess) asks for the code again for anyone signed in without it (e.g. a staff member who signed in
 * through the customer pages, which share accounts).
 *
 * Test logins (@1callfix.test, no real inbox) get their code at the Super Admins' email, so a test admin login can only
 * be used with the owner's help and never on a guessed password alone.
 *
 * Off only through config (ADMIN_TWO_STEP=false in .env): a break-glass switch for the server, not an admin setting.
 */
final class AdminTwoStep
{
    public const PURPOSE = 'admin_login';

    private const PASSED = 'admin_two_step.passed';

    public static function enabled(): bool
    {
        return (bool) config('auth.admin_two_step', true);
    }

    public static function identifier(User $user): string
    {
        return 'admin-login:'.$user->id;
    }

    public static function passed(?User $user): bool
    {
        return $user !== null && (int) session(self::PASSED) === (int) $user->id;
    }

    public static function markPassed(User $user): void
    {
        session([self::PASSED => (int) $user->id]);
    }

    /** SMS goes out only through a real provider; the "log" driver would write the code into the log file. */
    public static function smsLive(): bool
    {
        return ! in_array((string) config('services.sms.driver', 'log'), ['', 'log'], true);
    }

    /** Where the code goes: [emails, phone or null]. */
    public static function destinations(User $user): array
    {
        $email = (string) $user->email;
        if (str_ends_with(strtolower($email), strtolower(TestAccountsCommand::DOMAIN))) {
            $owners = User::query()->where('role', 'super_admin')->where('status', 'active')->pluck('email')
                ->filter(fn ($e) => $e && ! str_ends_with(strtolower($e), strtolower(TestAccountsCommand::DOMAIN)))
                ->values()->all();

            return [$owners, null];
        }

        return [$email !== '' ? [$email] : [], self::smsLive() && filled($user->phone) ? (string) $user->phone : null];
    }

    /**
     * Send a fresh code. Returns the masked places it went, for the screen ("y***@1callfix.com and ******3210").
     *
     * @return list<string>
     * @throws \RuntimeException within the resend wait, or when the admin has no email to send to
     */
    public static function send(User $user, ?string $ip = null): array
    {
        [$emails, $phone] = self::destinations($user);
        if ($emails === [] && $phone === null) {
            throw new \RuntimeException('No email or mobile to send the code to. Ask the Super Admin to add your email.');
        }
        $isTest = str_ends_with(strtolower((string) $user->email), strtolower(TestAccountsCommand::DOMAIN));

        app(OtpService::class)->generateWith(self::identifier($user), self::PURPOSE, function (string $code, int $expiry) use ($emails, $phone, $isTest, $user) {
            $to = Notification::route('mail', $emails);
            if ($phone !== null) {
                $to = $to->route('sms', $phone);
            }
            $to->notify(new AdminLoginCodeNotification($code, $expiry, $phone !== null, $isTest ? (string) $user->email : ''));
        }, $ip);

        return array_values(array_filter([
            ...array_map(fn ($e) => self::maskEmail($e), $emails),
            $phone !== null ? self::maskPhone($phone) : null,
        ]));
    }

    /** @return array{ok: bool, reason: ?string} reason: invalid | expired | locked | not_found */
    public static function verify(User $user, string $code): array
    {
        $result = app(OtpService::class)->verify(self::identifier($user), self::PURPOSE, preg_replace('/\D/', '', $code) ?? '');
        if ($result['success']) {
            self::markPassed($user);
        }

        return ['ok' => $result['success'], 'reason' => $result['reason']];
    }

    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'***@'.$domain;
    }

    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return str_repeat('•', max(0, min(6, strlen($digits) - 4))).substr($digits, -4);
    }
}
