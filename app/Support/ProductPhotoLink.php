<?php

namespace App\Support;

/**
 * Owner 2026-11-03: product photos can be links to a picture hosted elsewhere (for example postimg.cc), so import
 * files stay small and pages load fast. A link must be the picture itself (a "direct link" ending in .jpg / .png /
 * .webp / .gif), never the host's web page - a page link shows as a broken photo in the shop.
 */
final class ProductPhotoLink
{
    public const MAX = 5;

    /** Links from one cell: several separated by |, ; or new lines. */
    public static function split(?string $cell): array
    {
        return collect(preg_split('/[|;\n]+/', (string) $cell))->map(fn ($v) => trim($v))->filter()->unique()->values()->all();
    }

    /**
     * The file name (without extension) our copy of a linked photo gets (php artisan images:copy-remote): the same
     * link always gives the same name, so a sheet uploaded again with the old link can be matched to our copy.
     */
    public static function copyName(string $link): string
    {
        return sha1(trim($link));
    }

    /** The path of our copy of $link among a product's current $images, or null when it has none. */
    public static function ownCopy(?array $images, string $link): ?string
    {
        $name = self::copyName($link);
        foreach ($images ?? [] as $path) {
            if (is_string($path) && ! preg_match('#^([a-z]+:)?//#i', $path) && pathinfo($path, PATHINFO_FILENAME) === $name) {
                return $path;
            }
        }

        return null;
    }

    /** Why this link cannot be a product photo, or null when it can. */
    public static function problem(string $link): ?string
    {
        if (! preg_match('#^https://#i', $link) || ! filter_var($link, FILTER_VALIDATE_URL)) {
            return "'{$link}' is not a photo link (it must start with https://)";
        }
        $host = mb_strtolower((string) parse_url($link, PHP_URL_HOST));
        if (in_array($host, ['postimg.cc', 'www.postimg.cc', 'postimages.org', 'www.postimages.org'], true)) {
            return "'{$link}' is the postimg page, not the photo: use its \"Direct link\" (starts with https://i.postimg.cc/)";
        }
        // ImgBB (already used for the service photos): the page is ibb.co/..., the photo is i.ibb.co/....
        if (in_array($host, ['ibb.co', 'www.ibb.co', 'imgbb.com', 'www.imgbb.com'], true)) {
            return "'{$link}' is the ImgBB page, not the photo: use its \"Direct link\" (starts with https://i.ibb.co/)";
        }
        if (! preg_match('/\.(jpe?g|png|webp|gif)$/i', (string) parse_url($link, PHP_URL_PATH))) {
            return "'{$link}' is not a direct photo link (it must end in .jpg, .png, .webp or .gif)";
        }

        return null;
    }
}
