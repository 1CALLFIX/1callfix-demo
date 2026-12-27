<?php

namespace App\Support;

/**
 * Catalogue photos at the size a page really shows (owner 2026-12-27: "every image HD, small in size, fast to load").
 * Photos on Unsplash are cut and shrunk by its own image server from the address: a 64 px icon no longer downloads a
 * 1200 px photo, and a 4:3 card gets a 4:3 cut without grey strips. Ask for about twice the size on screen, so it stays
 * sharp on phones. `auto=format` sends AVIF or WebP where the browser can show it. Any other address, our own uploads
 * included (already shrunk by ImageShrinker), is returned as it is.
 */
final class PhotoSize
{
    private const HOST = 'https://images.unsplash.com/';

    public static function url(?string $url, int $width, int $height): ?string
    {
        if ($url === null || ! str_starts_with($url, self::HOST)) {
            return $url;
        }

        return strtok($url, '?')."?w={$width}&h={$height}&q=65&auto=format&fit=crop";
    }
}
