<?php

namespace App\Support;

/** Text, labels and rounded boxes for the pictures we draw (job share pictures, partner QR). The class sets S, the drawing scale. */
trait DrawsPictures
{
    private function font(string $weight): string
    {
        return resource_path('fonts/open-sans/OpenSans-'.$weight.'.ttf');
    }

    private function width(int $size, string $text, string $weight): int
    {
        $box = imagettfbbox($size * 0.75, 0, $this->font($weight), $text);

        return (int) abs($box[2] - $box[0]);
    }

    /** Draws text with its baseline at $y; returns the x where it ends. Size is in pixels. */
    private function text($im, int $size, int $x, int $y, int $colour, string $text, string $weight): int
    {
        imagettftext($im, $size * 0.75, 0, $x, $y, $colour, $this->font($weight), $text);

        return $x + $this->width($size, $text, $weight);
    }

    /** The biggest size (pixels at 1×) at which the text fits in $maxLines lines of $maxW; the last line is cut with "…". */
    private function fit(string $text, int $maxW, array $sizes, int $maxLines): array
    {
        $weight = 'ExtraBold';
        foreach ($sizes as $i => $px) {
            $size = $px * self::S;
            $lines = [];
            $line = '';
            foreach (preg_split('/\s+/u', trim($text)) as $word) {
                $try = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && $this->width($size, $try, $weight) > $maxW) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
            $last = $i === count($sizes) - 1;
            if (count($lines) <= $maxLines && max(array_map(fn ($l) => $this->width($size, $l, $weight), $lines)) <= $maxW) {
                return [$size, $lines];
            }
            if ($last) {
                $lines = array_slice($lines, 0, $maxLines);
                $end = $lines[$maxLines - 1];
                while ($end !== '' && $this->width($size, $end.'…', $weight) > $maxW) {
                    $end = mb_substr($end, 0, -1);
                }
                $lines[$maxLines - 1] = rtrim($end).'…';

                return [$size, $lines];
            }
        }

        return [$sizes[0] * self::S, [$text]];
    }

    /** A rounded label; returns its right edge, or null if it would pass $limit (then nothing is drawn). */
    private function pill($im, int $x, int $y, string $label, int $size, int $bg, int $fg, string $weight, ?int $limit = null): ?int
    {
        $padX = (int) round($size * 0.8);
        $hgt = (int) round($size * 2);
        $right = $x + $this->width($size, $label, $weight) + 2 * $padX;
        if ($limit !== null && $right > $limit) {
            return null;
        }
        $this->roundRect($im, $x, $y, $right, $y + $hgt, (int) ($hgt / 2), $bg);
        $this->text($im, $size, $x + $padX, $y + (int) round($hgt / 2 + $size * 0.36), $fg, $label, $weight);

        return $right;
    }

    private function roundRect($im, int $x1, int $y1, int $x2, int $y2, int $r, int $colour): void
    {
        if ($r <= 0) {
            imagefilledrectangle($im, $x1, $y1, $x2, $y2, $colour);

            return;
        }
        // Alpha colours must not overlap themselves: one centre band, two side bands, four corner halves.
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $colour);
        imagefilledrectangle($im, $x1, $y1 + $r, $x1 + $r - 1, $y2 - $r, $colour);
        imagefilledrectangle($im, $x2 - $r + 1, $y1 + $r, $x2, $y2 - $r, $colour);
        imagefilledarc($im, $x1 + $r, $y1 + $r, 2 * $r, 2 * $r, 180, 270, $colour, IMG_ARC_PIE);
        imagefilledarc($im, $x2 - $r, $y1 + $r, 2 * $r, 2 * $r, 270, 360, $colour, IMG_ARC_PIE);
        imagefilledarc($im, $x1 + $r, $y2 - $r, 2 * $r, 2 * $r, 90, 180, $colour, IMG_ARC_PIE);
        imagefilledarc($im, $x2 - $r, $y2 - $r, 2 * $r, 2 * $r, 0, 90, $colour, IMG_ARC_PIE);
    }

    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
