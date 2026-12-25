<?php

namespace App\Services\Careers;

use App\Models\JobOpening;
use App\Support\InfoPages\CareersPage;
use App\Support\InfoPages\ContactDetails;
use App\Support\SiteText;
use Illuminate\Support\Facades\Storage;

/**
 * Owner 2026-12-25: a detailed poster of each job to share on WhatsApp, Instagram and Facebook, one in English and one
 * in Telugu (1080 × 1350, the tallest shape Instagram takes): real photo, title, what we look for, the work, what they
 * get, pay, phone and link.
 *
 * The server's picture library cannot join Telugu letters, so the poster is DRAWN IN THE ADMIN'S BROWSER
 * (public/js/job-poster.js) and kept here: Admin → Careers page draws every missing one by itself when it opens and
 * right after a job is saved. The file name carries a hash of everything on the poster, so a changed job never shows an
 * old poster: until the new one is drawn there is none.
 */
class JobPoster
{
    public const W = 1080;
    public const H = 1350;
    public const LANGS = ['en' => 'English', 'te' => 'తెలుగు'];
    private const VERSION = 2; // bump when the design in job-poster.js changes: every poster is drawn again
    private const DIR = 'careers/posters';

    /** Everything on the poster, or null when there is none to make (closed job, or no Telugu words yet). */
    public function card(JobOpening $job, string $lang): ?array
    {
        if (! isset(self::LANGS[$lang]) || ! $job->isAccepting() || ($lang === 'te' && ! $job->hasTelugu())) {
            return null;
        }

        $was = app()->getLocale();
        app()->setLocale($lang);
        try {
            $style = CareersPage::shareStyle($job->team);

            return [
                'lang' => $lang,
                'photo' => $job->photoUrl(),
                'from' => $style['from'],
                'to' => $style['to'],
                'logo' => asset('images/brand/1callfix-logo-round.png'),
                'hiring' => SiteText::get('careers.poster.hiring'),
                'title' => $job->words('title', $lang),
                'meta' => array_values(array_filter([
                    CareersPage::placeName($job->location, $lang),
                    SiteText::get('careers.type.'.$job->employment_type),
                    $job->openings === 1 ? SiteText::get('careers.openings_one') : SiteText::get('careers.openings', ['count' => $job->openings]),
                ])),
                'pay' => $job->pay_text ? SiteText::get('careers.job.pay').': '.$job->pay_text : null,
                'sections' => array_values(array_filter([
                    ['key' => 'requirements', 'title' => SiteText::get('careers.job.requirements'), 'colour' => '#7C3AED', 'lines' => $job->words('requirements', $lang)],
                    ['key' => 'duties', 'title' => SiteText::get('careers.job.duties'), 'colour' => '#2563EB', 'lines' => $job->words('duties', $lang)],
                    ['key' => 'perks', 'chips' => true, 'title' => SiteText::get('careers.job.perks'), 'colour' => '#059669', 'lines' => $job->words('perks', $lang)],
                ], fn ($s) => $s['lines'] !== [])),
                'applyBy' => $job->apply_by ? SiteText::get('careers.job.apply_by', ['date' => $job->apply_by->format('j M Y')]) : null,
                'apply' => SiteText::get('careers.job.apply_now'),
                'phone' => ContactDetails::shown('phone'),
                'link' => preg_replace('~^https?://(www\.)?~', '', $job->url()),
            ];
        } finally {
            app()->setLocale($was);
        }
    }

    public function hash(array $card): string
    {
        // The host a page is opened on (www or bare) must not change the poster.
        $card['photo'] = parse_url($card['photo'], PHP_URL_PATH).'?'.parse_url($card['photo'], PHP_URL_QUERY);
        unset($card['logo']);

        return substr(sha1(json_encode([self::VERSION, $card])), 0, 12);
    }

    private function pathFor(JobOpening $job, string $lang, string $hash): string
    {
        return self::DIR."/job-{$job->id}-{$lang}-{$hash}.jpg";
    }

    /** The saved poster's path on the public disk, or null when it is not drawn yet. */
    public function path(JobOpening $job, string $lang): ?string
    {
        $card = $this->card($job, $lang);
        if ($card === null) {
            return null;
        }
        $path = $this->pathFor($job, $lang, $this->hash($card));

        return Storage::disk('public')->exists($path) ? $path : null;
    }

    /** @return array<string, string> lang => address, the saved ones only, the visitor's language first */
    public function urls(JobOpening $job): array
    {
        $langs = array_keys(self::LANGS);
        if (app()->getLocale() === 'te') {
            $langs = array_reverse($langs);
        }
        $out = [];
        foreach ($langs as $lang) {
            if ($path = $this->path($job, $lang)) {
                $out[$lang] = Storage::disk('public')->url($path);
            }
        }

        return $out;
    }

    /** What the admin's browser still has to draw for this job. @return list<array{id: int, lang: string, hash: string, card: array}> */
    public function missing(JobOpening $job): array
    {
        $out = [];
        foreach (array_keys(self::LANGS) as $lang) {
            $card = $this->card($job, $lang);
            if ($card && ! $this->path($job, $lang)) {
                $out[] = ['id' => $job->id, 'lang' => $lang, 'hash' => $this->hash($card), 'card' => $card];
            }
        }

        return $out;
    }

    /**
     * Keep a drawn poster. Refused when it is not a 1080 × 1350 picture, or when the job changed while it was being
     * drawn (the screen then draws the new one). Re-encoded here, so only a real picture is ever stored.
     */
    public function save(JobOpening $job, string $lang, string $hash, string $file): bool
    {
        $card = $this->card($job, $lang);
        $size = @getimagesize($file);
        if ($card === null || ! hash_equals($this->hash($card), $hash)
            || ! $size || [$size[0], $size[1]] !== [self::W, self::H] || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return false;
        }
        $im = @imagecreatefromstring((string) file_get_contents($file));
        if (! $im) {
            return false;
        }
        ob_start();
        imagejpeg($im, null, 90);
        $jpeg = (string) ob_get_clean();
        imagedestroy($im);

        return Storage::disk('public')->put($this->pathFor($job, $lang, $hash), $jpeg);
    }
}
