<?php

namespace App\Support;

/** The place in a Google Maps link, a WhatsApp location or plain "14.44, 79.98" text. Never opens the link. */
final class MapPin
{
    /** @return array{0: float, 1: float}|null */
    public static function fromText(string $text): ?array
    {
        $t = urldecode(trim($text));
        $n = '(-?\d{1,3}\.\d{3,})';
        // !3d..!4d is the place itself; @.. only where the map was looking.
        foreach (["/!3d{$n}!4d{$n}/", "/[?&](?:q|query|ll|destination)=(?:loc:)?{$n},\s*{$n}/", "/@{$n},{$n}/", "/^{$n}\s*,\s*{$n}$/"] as $p) {
            if (preg_match($p, $t, $m) && abs((float) $m[1]) <= 90 && abs((float) $m[2]) <= 180) {
                return [(float) $m[1], (float) $m[2]];
            }
        }

        return null;
    }
}
