<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserPushToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Notification;

/**
 * Which 1CallFix Android app a push belongs to (owner rule 2026-11-06). A plumbing job rings on the Partner app,
 * a delivery on the Rider app, a booking update on the Customer app, even when one account uses all three on one
 * phone. A notification can say so itself with pushApp(); otherwise the list below decides. null = no app (admin
 * alerts), which goes to the browser token as before.
 */
final class PushApp
{
    public const APPS = ['customer', 'rider', 'partner'];

    /** Notification class (short name) => app. Anything not listed is a customer notification. */
    private const BY_CLASS = [
        'ProviderJobOfferNotification' => 'partner',
        'ProviderJobStatusNotification' => 'partner',
        'ProviderShiftReminderNotification' => 'partner',
        'ProviderWakeUpNotification' => 'partner',
        'WorkAssignmentNotification' => 'partner',
        'PayoutStatusNotification' => 'partner',
        'KycNotification' => 'partner',
        'RiderParcelOfferNotification' => 'rider',
        'AdminOpsAlertNotification' => null,
    ];

    public static function for(Notification $notification): ?string
    {
        if (method_exists($notification, 'pushApp')) {
            return $notification->pushApp();
        }
        $short = class_basename($notification);

        return array_key_exists($short, self::BY_CLASS) ? self::BY_CLASS[$short] : 'customer';
    }

    /**
     * The token to push this notification to: that app's own token. If the account has none for that app, its
     * browser token (users.fcm_token), unless that token is really one of its other apps' (then nothing, so an
     * alert never opens in the wrong app).
     */
    public static function tokenFor(User $user, mixed $notification): ?string
    {
        $app = $notification instanceof Notification ? self::for($notification) : null;
        $tokens = UserPushToken::where('user_id', $user->id)->pluck('token', 'app');

        if ($app !== null && ! empty($tokens[$app])) {
            return $tokens[$app];
        }
        if ($user->fcm_token && ! $tokens->contains($user->fcm_token)) {
            return $user->fcm_token;
        }
        if ($notification instanceof Notification && method_exists($notification, 'pushAnyApp') && $notification->pushAnyApp()) {
            return $tokens->first();
        }

        return null;
    }

    /** Would a push for this app ring on one of this person's phones? The same choice as tokenFor(), for a users query. */
    public static function whereRings(Builder $users, string $app): Builder
    {
        return $users->where(fn (Builder $q) => $q
            ->whereHas('pushTokens', fn (Builder $t) => $t->where('app', $app))
            ->orWhere(fn (Builder $q) => $q->whereNotNull('users.fcm_token')->where('users.fcm_token', '!=', '')
                ->whereDoesntHave('pushTokens', fn (Builder $t) => $t->whereColumn('user_push_tokens.token', 'users.fcm_token'))));
    }

    public static function rings(User $user, string $app): bool
    {
        return self::whereRings(User::query()->whereKey($user->getKey()), $app)->exists();
    }

    /** Save this phone's token for the app it came from, and take it off any other account or app. */
    public static function register(User $user, string $app, string $token): void
    {
        UserPushToken::where('token', $token)
            ->where(fn ($q) => $q->where('user_id', '!=', $user->id)->orWhere('app', '!=', $app))
            ->delete();
        User::where('fcm_token', $token)->update(['fcm_token' => null]);
        UserPushToken::updateOrCreate(['user_id' => $user->id, 'app' => $app], ['token' => $token]);
    }

    /** True for a token one of the Android apps saved (a browser's token lives only on users.fcm_token). */
    public static function isAppToken(string $token): bool
    {
        return UserPushToken::where('token', $token)->exists();
    }

    /**
     * The notification's page on the address the Android apps open (config app.native_app_url, www.1callfix.com).
     * Links are built from APP_URL (1callfix.com, no www), and the sign-in cookie of the app's www address is not
     * sent there, so tapping the notification opened the sign-in page (owner report 2026-11-24). Our own links,
     * with or without www, or a bare path, move to the app's address; anyone else's link is left alone.
     */
    public static function appLink(string $link): string
    {
        $app = rtrim((string) config('app.native_app_url'), '/');
        $appHost = self::bareHost(parse_url($app, PHP_URL_HOST));
        $parts = parse_url($link);
        if ($parts === false || $appHost === '') {
            return $link;
        }
        $host = $parts['host'] ?? null;
        $own = $host === null || in_array(self::bareHost($host), [$appHost, self::bareHost(parse_url((string) config('app.url'), PHP_URL_HOST))], true);
        if (! $own) {
            return $link;
        }

        return $app.'/'.ltrim($parts['path'] ?? '', '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    private static function bareHost(?string $host): string
    {
        return preg_replace('/^www\./', '', strtolower((string) $host));
    }

    /** A token FCM said is dead: remove it wherever it is stored. */
    public static function forget(string $token): void
    {
        UserPushToken::where('token', $token)->delete();
        User::where('fcm_token', $token)->update(['fcm_token' => null]);
    }
}
