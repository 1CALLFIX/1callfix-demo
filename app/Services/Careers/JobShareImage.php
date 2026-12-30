<?php

namespace App\Services\Careers;

use App\Models\JobOpening;
use App\Support\InfoPages\CareersPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Owner 2026-12-07: "if we share the job link then they can easily know the job details". The picture WhatsApp,
 * Facebook, LinkedIn and X show for a shared /careers link: 1200 × 630 JPEG with the job's real photo (its own or its
 * team's, owner 2026-12-25; the old drawing only if the photo is missing), the job title, team, type, place,
 * openings, pay and the link to apply. /careers gets one with the open jobs.
 *
 * Made once per wording on the public disk (careers/share/…-{hash}.jpg): an edited job gets a new file name, so apps
 * that keep an old preview by URL show the new one. Words are English (the font has no Telugu); the page itself stays
 * in the visitor's language. Drawn at 2× and scaled down for smooth edges.
 */
class JobShareImage
{
    use \App\Support\DrawsPictures;

    public const W = 1200;
    public const H = 630;
    private const S = 2; // drawn at 2× then scaled down
    private const VERSION = 2; // bump when the design changes: every picture is made again
    private const DIR = 'careers/share';

    /** The photo on the picture being made (owner 2026-12-25: real photos instead of drawings). */
    private ?string $photo = null;

    /** Public URL of the job's share picture (made if missing), or null if it could not be made. */
    public function forJob(JobOpening $job): ?string
    {
        $facts = array_values(array_filter([
            $job->openings === 1 ? '1 opening' : $job->openings.' openings',
            $job->needs_two_wheeler ? 'Two-wheeler needed' : null,
            $job->apply_by ? 'Apply by '.$job->apply_by->format('j M Y') : null,
        ]));
        $card = [
            'kind' => 'job',
            'title' => $job->title,
            'chips' => array_values(array_filter([$job->location, $job->typeLabel(), $job->team])), // place first: a chip that does not fit is left out
            'facts' => $facts,
            'pay' => $job->pay_text,
            'link' => $this->shortLink($job->url()),
            'team' => $job->team,
            'photo' => $job->photo_path ?: CareersPage::photoVersion($job->team),
        ];
        $this->photo = $job->photoFile();

        return $this->url('job-'.$job->id, $card);
    }

    /** /careers: "We're hiring in Nellore" and the open jobs. */
    public function forList(Collection $jobs): ?string
    {
        $places = $jobs->pluck('location')->filter()->unique()->values();
        $card = [
            'kind' => 'list',
            'title' => $jobs->isEmpty() ? 'Join our team' : "We're hiring".($places->count() === 1 ? ' in '.$places->first() : ''),
            'jobs' => $jobs->take(3)->map(fn (JobOpening $j) => ['title' => $j->title, 'team' => $j->team])->all(),
            'more' => max(0, $jobs->count() - 3),
            'link' => $this->shortLink(route('customer.careers')),
            'team' => null,
            'photo' => $jobs->first()?->photo_path ?: CareersPage::photoVersion($jobs->first()?->team),
        ];
        $this->photo = $jobs->first()?->photoFile() ?? CareersPage::photoFile(null);

        return $this->url('careers', $card);
    }

    private function url(string $name, array $card): ?string
    {
        $path = self::DIR.'/'.$name.'-'.substr(sha1(json_encode([self::VERSION, $card])), 0, 12).'.jpg';
        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                $disk->put($path, $this->draw($card));
            }

            return $disk->url($path);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** "1callfix.com/careers/partner-onboarding-executive" (no https://, no www). */
    private function shortLink(string $url): string
    {
        return preg_replace('~^https?://(www\.)?~', '', rtrim($url, '/'));
    }

    // ------------------------------------------------------------------ drawing

    public function draw(array $card): string
    {
        $s = self::S;
        [$w, $h] = [self::W * $s, self::H * $s];
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, true);
        $style = CareersPage::shareStyle($card['team']);

        // Background: the team's colours, corner to corner, with a soft dot pattern.
        [$from, $to] = [$this->rgb($style['from']), $this->rgb($style['to'])];
        for ($x = 0; $x < $w; $x++) {
            $t = $x / $w;
            imageline($im, $x, 0, $x, $h, imagecolorallocate($im, ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $t), $from, $to)));
        }
        $dot = imagecolorallocatealpha($im, 255, 255, 255, 116);
        for ($y = 26 * $s; $y < $h; $y += 52 * $s) {
            for ($x = 26 * $s; $x < $w; $x += 52 * $s) {
                imagefilledellipse($im, $x, $y, 5 * $s, 5 * $s, $dot);
            }
        }

        // The real photo down the right side, else the team's drawing on a white ring.
        $art = public_path('images/careers/'.$style['art'].'.png');
        $photo = $this->photo && is_file($this->photo) ? @imagecreatefromstring((string) file_get_contents($this->photo)) : false;
        $cx = 960 * $s;
        $cy = 290 * $s;
        if ($photo) {
            [$px, $pw, $ph] = [700 * $s, $w - 700 * $s, 534 * $s];
            $k = max($pw / imagesx($photo), $ph / imagesy($photo));
            [$sw, $sh] = [(int) round($pw / $k), (int) round($ph / $k)];
            imagecopyresampled($im, $photo, $px, 0, (int) ((imagesx($photo) - $sw) / 2), (int) ((imagesy($photo) - $sh) * 0.3), $pw, $ph, $sw, $sh);
            imagedestroy($photo);
            imagefilledrectangle($im, $px - 8 * $s, 0, $px, $ph, imagecolorallocate($im, 0xFB, 0xBF, 0x24));
        } else {
            imagefilledellipse($im, $cx, $cy, 452 * $s, 452 * $s, imagecolorallocatealpha($im, 255, 255, 255, 80));
        }
        if (! $photo && is_file($art) && ($pic = @imagecreatefrompng($art))) {
            $size = 420 * $s;
            imagecopyresampled($im, $pic, $cx - $size / 2, $cy - $size / 2, 0, 0, $size, $size, imagesx($pic), imagesy($pic));
            imagedestroy($pic);
        }

        // Brand and "WE'RE HIRING".
        $x0 = 64 * $s;
        $y = 60 * $s;
        $white = imagecolorallocate($im, 255, 255, 255);
        $sky = imagecolorallocate($im, 0x11, 0xC3, 0xF2);
        $brandSize = 30 * $s;
        $bx = $x0;
        foreach ([['1', $sky], ['Call', $white], ['Fix', $sky]] as [$part, $colour]) {
            $bx = $this->text($im, $brandSize, $bx, $y + $brandSize, $colour, $part, 'ExtraBold') + 1;
        }
        $this->pill($im, $bx + 22 * $s, $y - 2 * $s, "WE'RE HIRING", 20 * $s, imagecolorallocate($im, 0xFB, 0xBF, 0x24), imagecolorallocate($im, 0x1F, 0x29, 0x37), 'ExtraBold');

        // Title: as big as fits in 3 lines.
        $maxW = 600 * $s;
        $y = 128 * $s;
        // With a pay line the title gets 2 lines, so everything fits above the bottom bar.
        [$size, $lines] = $this->fit($card['title'], $maxW, [64, 58, 52, 46, 42, 38], ! empty($card['pay']) ? 2 : 3);
        foreach ($lines as $line) {
            $y += (int) round($size * 1.22);
            $this->text($im, $size, $x0, $y, $white, $line, 'ExtraBold');
        }
        $y += 30 * $s;

        if ($card['kind'] === 'job') {
            // Chips: team, type, place.
            $chipBg = imagecolorallocatealpha($im, 255, 255, 255, 96);
            $cx0 = $x0;
            foreach ($card['chips'] as $chip) {
                $right = $this->pill($im, $cx0, $y, $chip, 21 * $s, $chipBg, $white, 'Bold', $maxW + $x0);
                if ($right === null) {
                    break;
                }
                $cx0 = $right + 12 * $s;
            }
            $y += 80 * $s;
            $soft = imagecolorallocatealpha($im, 255, 255, 255, 12);
            $this->text($im, 26 * $s, $x0, $y, $soft, implode('   •   ', $card['facts']), 'Semibold');
            if ($card['pay']) {
                $y += 24 * $s;
                [$paySize, $payLine] = $this->fit('Pay: '.$this->money($card['pay']), $maxW - 50 * $s, [24, 21, 19, 17], 1);
                $this->pill($im, $x0, $y, $payLine[0], $paySize, imagecolorallocate($im, 0x34, 0xD3, 0x99), imagecolorallocate($im, 0x02, 0x2C, 0x22), 'ExtraBold');
            }
        } else {
            $dotColour = imagecolorallocate($im, 0xFB, 0xBF, 0x24);
            foreach ($card['jobs'] as $job) {
                $line = $this->fit($job['title'], $maxW - 30 * $s, [27], 1)[1][0];
                imagefilledellipse($im, $x0 + 8 * $s, $y + 12 * $s, 14 * $s, 14 * $s, $dotColour);
                $this->text($im, 27 * $s, $x0 + 30 * $s, $y + 24 * $s, $white, $line, 'Bold');
                $y += 46 * $s;
            }
            if ($card['more'] > 0) {
                $this->text($im, 24 * $s, $x0 + 30 * $s, $y + 22 * $s, imagecolorallocatealpha($im, 255, 255, 255, 30), '+ '.$card['more'].' more', 'Semibold');
            }
        }

        // Bottom bar: Apply now + the link.
        $barY = 534 * $s;
        $this->roundRect($im, 0, $barY, $w, $h + 40 * $s, 0, imagecolorallocate($im, 255, 255, 255));
        $btnRight = $this->pill($im, $x0, $barY + 20 * $s, 'Apply now', 24 * $s, imagecolorallocate($im, 0xFB, 0xBF, 0x24), imagecolorallocate($im, 0x1F, 0x29, 0x37), 'ExtraBold');
        $link = $this->fit($card['link'], $w - $btnRight - 90 * $s, [26, 23, 20, 18], 1);
        $this->text($im, $link[0], $btnRight + 26 * $s, $barY + 60 * $s, imagecolorallocate($im, 0x1E, 0x3A, 0x8A), $link[1][0], 'Bold');

        $out = imagecreatetruecolor(self::W, self::H);
        imagecopyresampled($out, $im, 0, 0, 0, 0, self::W, self::H, $w, $h);
        imagedestroy($im);
        ob_start();
        imagejpeg($out, null, 88);
        imagedestroy($out);

        return (string) ob_get_clean();
    }

    /** Open Sans has no ₹ sign: write "Rs." so the pay never shows an empty box. */
    private function money(string $pay): string
    {
        return trim(preg_replace('/₹\s*/u', 'Rs. ', $pay));
    }
}
