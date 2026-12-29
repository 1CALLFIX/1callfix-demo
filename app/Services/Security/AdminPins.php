<?php

namespace App\Services\Security;

use App\Models\AdminPin;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The 4-digit secret PIN an admin types after the password (owner 2026-12-29: no code to generate every time).
 *
 * Four digits are only 10,000 guesses, so the limits matter: 5 wrong in a row = 15 minutes' wait, 10 wrong in a row =
 * the PIN stops working until the admin signs in with an emailed or server-printed code. The count is kept per person
 * in the database, so typing the password again, another browser or a cache clear never gives more guesses.
 */
final class AdminPins
{
    public const LENGTH = 4;

    public const WAIT_AFTER = 5;

    public const STOP_AFTER = 10;

    public static function isSet(User $user): bool
    {
        return AdminPin::query()->where('user_id', $user->id)->exists();
    }

    /** Why this PIN is not allowed, in plain words; null when it is fine. */
    public static function problem(User $user, string $pin): ?string
    {
        if (! preg_match('/^\d{'.self::LENGTH.'}$/', $pin)) {
            return 'Your PIN must be 4 digits.';
        }
        $phone = preg_replace('/\D/', '', (string) $user->phone) ?? '';
        if (str_contains('01234567890', $pin) || str_contains('09876543210', $pin)
            || substr($pin, 0, 2) === substr($pin, 2, 2)
            || preg_match('/^(19|20)\d\d$/', $pin)
            || ($phone !== '' && (str_starts_with($phone, $pin) || str_ends_with($phone, $pin)))) {
            return 'That PIN is easy to guess. Do not use 1234, repeated numbers, a year or your phone number.';
        }

        return null;
    }

    public static function set(User $user, string $pin): void
    {
        AdminPin::updateOrCreate(['user_id' => $user->id], ['pin' => Hash::make(self::mixed($pin)), 'wrong_tries' => 0, 'wait_until' => null]);
    }

    public static function remove(User $user): void
    {
        AdminPin::query()->where('user_id', $user->id)->delete();
    }

    /** Signed in with a stronger code: the PIN may be tried again. */
    public static function clearWrongTries(User $user): void
    {
        AdminPin::query()->where('user_id', $user->id)->update(['wrong_tries' => 0, 'wait_until' => null]);
    }

    /** @return string ok | wrong | wait | stopped */
    public static function check(User $user, string $pin): string
    {
        $result = DB::transaction(function () use ($user, $pin) {
            $row = AdminPin::query()->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $row) {
                return 'wrong';
            }
            if ($row->wrong_tries >= self::STOP_AFTER) {
                return 'stopped';
            }
            if ($row->wait_until?->isFuture()) {
                return 'wait';
            }
            if (Hash::check(self::mixed($pin), $row->pin)) {
                $row->update(['wrong_tries' => 0, 'wait_until' => null]);

                return 'ok';
            }
            $tries = $row->wrong_tries + 1;
            $row->update(['wrong_tries' => $tries, 'wait_until' => $tries === self::WAIT_AFTER ? now()->addMinutes(15) : null]);

            return $tries >= self::STOP_AFTER ? 'now_stopped' : ($tries === self::WAIT_AFTER ? 'wait' : 'wrong');
        });
        if ($result === 'now_stopped') {
            ActivityLogger::logModel($user, $user, 'Admin PIN stopped after 10 wrong tries');

            return 'stopped';
        }

        return $result;
    }

    /** Mixed with the app key, so a copy of the database alone cannot be used to work the PIN out. */
    private static function mixed(string $pin): string
    {
        return hash_hmac('sha256', $pin, 'admin-pin|'.config('app.key'));
    }
}
