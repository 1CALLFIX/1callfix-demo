<?php

namespace App\Support;

use App\Models\HelpVideo;
use Illuminate\Support\Collection;

/**
 * How-to videos (owner 2026-12-02: "the video will be a youtube video linked to our video section, with this the app
 * will be lighter"). Admin adds a YouTube link under a topic for customers, partners or riders; the Videos page
 * (/videos) and the partner apps show a small picture and load YouTube's player only when someone taps play.
 * Topic names are Website text (videos.topic.*), so they have Telugu too.
 */
final class HelpVideos
{
    public const AUDIENCES = ['customer', 'partner', 'rider'];

    /** Topics per audience, in the order they show. "more" is for anything else. */
    public const TOPICS = [
        'customer' => ['book_service', 'shop', 'food', 'parcel', 'hotel', 'hall', 'rent', 'transport', 'events', 'payments', 'account', 'more'],
        'partner' => ['join', 'documents', 'sell', 'restaurant', 'hotel', 'rentals', 'events', 'service_jobs', 'orders', 'payments', 'more'],
        'rider' => ['join', 'documents', 'go_online', 'deliver', 'cash', 'payments', 'more'],
    ];

    public const LANGUAGES = ['en' => 'English', 'te' => 'తెలుగు'];

    public static function audienceLabel(string $audience): string
    {
        return SiteText::get('videos.for_'.$audience);
    }

    public static function topicLabel(string $audience, string $topic): string
    {
        return SiteText::get("videos.topic.{$audience}.{$topic}");
    }

    /** @return array<string, string> topic key => label */
    public static function topics(string $audience): array
    {
        return collect(self::TOPICS[$audience] ?? [])->mapWithKeys(fn ($t) => [$t => self::topicLabel($audience, $t)])->all();
    }

    /**
     * The 11-character video id from whatever the admin pastes: a watch, youtu.be, Shorts, live or embed link, or the id.
     */
    public static function youtubeId(?string $link): ?string
    {
        $link = trim((string) $link);
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $link)) {
            return $link;
        }
        $patterns = [
            '~youtu\.be/([A-Za-z0-9_-]{11})~',
            '~youtube(?:-nocookie)?\.com/(?:shorts|embed|live|v)/([A-Za-z0-9_-]{11})~',
            '~youtube\.com/.*[?&]v=([A-Za-z0-9_-]{11})~',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $link, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * Active videos for one audience, grouped by topic in topic order. The visitor's language comes first in a topic.
     *
     * @return Collection<string, Collection<int, HelpVideo>>
     */
    public static function grouped(string $audience): Collection
    {
        $locale = app()->getLocale();
        $order = array_flip(self::TOPICS[$audience] ?? []);

        return HelpVideo::where('audience', $audience)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->sortBy(fn (HelpVideo $v) => [$order[$v->topic] ?? 999, $v->language === $locale ? 0 : 1, $v->sort_order, $v->id])
            ->groupBy('topic');
    }

    /** One video for a topic, in the visitor's language when there is one ("▶ Watch how" on Go live). */
    public static function first(string $audience, array $topics): ?HelpVideo
    {
        $locale = app()->getLocale();
        $order = array_flip($topics);

        return HelpVideo::where('audience', $audience)->whereIn('topic', $topics)->where('is_active', true)->get()
            ->sortBy(fn (HelpVideo $v) => [$order[$v->topic], $v->language === $locale ? 0 : 1, $v->sort_order, $v->id])
            ->first();
    }

    public static function has(string $audience): bool
    {
        return HelpVideo::where('audience', $audience)->where('is_active', true)->exists();
    }
}
