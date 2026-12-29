<?php

namespace App\Services\Security;

use App\Console\Commands\TestAccountsCommand;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminLoginCodeNotification;
use App\Services\OtpService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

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
 * An admin who chose a 4-digit PIN (AdminPins, owner 2026-12-29) types that instead; no email is sent unless they ask.
 *
 * Switched on or off by Super Admin on Admin → My account (owner 2026-12-14; password asked, audit-logged, red banner while
 * off), or on the server with ADMIN_TWO_STEP=false in .env. When the email does not arrive, `php artisan
 * admin:sign-in-code <email>` prints the code on the server's screen.
 */
final class AdminTwoStep
{
    public const PURPOSE = 'admin_login';

    private const PASSED = 'admin_two_step.passed';

    /** The Super Admin's switch. Only the exact value '0' turns the code off. */
    public const SWITCH = 'security.admin_sign_in_code';

    public static function enabled(): bool
    {
        return (bool) config('auth.admin_two_step', true) && (string) Setting::get(self::SWITCH, '1') !== '0';
    }

    /** May this person open the admin panel at all? */
    public static function isAdmin(User $user): bool
    {
        return $user->role === 'super_admin' || $user->roleAssignments()->exists();
    }

    /** A fresh code for the server's own screen (admin:sign-in-code); nothing is sent. */
    public static function codeForServer(User $user): string
    {
        $shown = '';
        app(OtpService::class)->generateWith(self::identifier($user), self::PURPOSE, function (string $code) use (&$shown) {
            $shown = $code;
        }, noWait: true);

        return $shown;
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
            try {
                $to->notify(new AdminLoginCodeNotification($code, $expiry, $phone !== null, $isTest ? (string) $user->email : ''));
            } catch (TransportExceptionInterface $e) {
                Log::error('Admin sign-in code email failed: '.$e->getMessage());
                throw new \RuntimeException('We could not email the code: our email service is not working right now. On the office PC, a code can be printed on the server (admin:sign-in-code). Once you are in, choose a 4-digit PIN in My account, so you never need the email.');
            }
        }, $ip);

        return array_values(array_filter([
            ...array_map(fn ($e) => self::maskEmail($e), $emails),
            $phone !== null ? self::maskPhone($phone) : null,
        ]));
    }

    /** @return array{ok: bool, reason: ?string} reason: invalid | expired | locked | not_found | pin_wrong | pin_wait | pin_stopped */
    public static function verify(User $user, string $code): array
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        // 4 digits = the PIN; the emailed / server-printed code has 6 and its own limits.
        if (strlen($code) === AdminPins::LENGTH && self::pinOn($user)) {
            $pin = AdminPins::check($user, $code);
            if ($pin === 'ok') {
                self::markPassed($user);
            }

            return ['ok' => $pin === 'ok', 'reason' => $pin === 'ok' ? null : 'pin_'.$pin];
        }

        $result = app(OtpService::class)->verify(self::identifier($user), self::PURPOSE, $code);
        if ($result['success']) {
            AdminPins::clearWrongTries($user);
            self::markPassed($user);
        }

        return ['ok' => $result['success'], 'reason' => $result['reason']];
    }

    /** Has this admin chosen a PIN? Never for test logins: their codes go to the Super Admins. */
    public static function pinOn(User $user): bool
    {
        return self::mayUsePin($user) && AdminPins::isSet($user);
    }

    public static function mayUsePin(User $user): bool
    {
        return ! str_ends_with(strtolower((string) $user->email), strtolower(TestAccountsCommand::DOMAIN));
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
