<?php

namespace App\Services\Partners;

use App\Models\Accommodation;
use App\Models\EventOrganiser;
use App\Models\FieldWorker;
use App\Models\Hall;
use App\Models\Provider;
use App\Models\Store;
use App\Models\VehicleListing;
use App\Support\DrawsPictures;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Owner 2026-12-30: an approved partner gets their own QR with the approval message, for every kind of partner. It is the QR
 * they already have (a person's ID card, a business's certificate), so the live check, Active or Not active, stays the one check.
 * A person's QR still waits for an approved face photo: without it a customer could not tell who is showing it.
 */
class IdentityQr
{
    use DrawsPictures;

    public const W = 1200;

    public const H = 630;

    private const S = 2; // drawn at 2x, then scaled down

    private const VERSION = 1; // bump when the design changes

    public function __construct(private IdCardService $cards, private CertificateService $certificates) {}

    /** The partner's page with their QR to save; null while they cannot have one. */
    public function link(Model $subject): ?string
    {
        $user = $this->isPerson($subject) ? $subject->user : $subject->provider?->user;
        if (! $user || ! $subject->exists) {
            return null;
        }
        if ($this->isPerson($subject)) {
            $card = $this->cards->state($subject) === 'ready' ? $this->cards->cardFor($user, $subject) : null;
            $ok = $card && $this->cards->status($card, $subject) === 'active';
        } elseif ($subject instanceof Store || $subject instanceof Accommodation || $subject instanceof Hall || $subject instanceof VehicleListing || $subject instanceof EventOrganiser) {
            $card = $this->certificates->state($subject) === 'ready' ? $this->certificates->certificateFor($user, $subject) : null;
            $ok = $card && $this->certificates->status($card, $subject) === 'active';
        } else {
            return null;
        }

        return $ok ? route('partner.verify', ['token' => $card->token, 'mine' => 1]) : null;
    }

    /** May the message and the picture say "verified"? A hall or vehicle approved without documents may not. */
    public function verified(Model $subject): bool
    {
        return $this->isPerson($subject) || $this->certificates->verified($subject);
    }

    public function needsPhoto(Model $subject): bool
    {
        return $this->isPerson($subject) && in_array($this->cards->state($subject), ['no_photo', 'photo_rejected'], true);
    }

    /**
     * The picture WhatsApp shows with the link, and the one the partner saves. Made once per wording.
     *
     * @param  array{name: string, code: string, city: string, url: string}  $c  the card's or certificate's data()
     */
    public function picture(array $c, string $what, string $colour): ?string
    {
        $card = ['name' => $c['name'], 'code' => $c['code'], 'city' => $c['city'], 'url' => $c['url'], 'what' => $what, 'colour' => $colour]
            + (($c['verified'] ?? true) ? [] : ['verified' => false]); // only then in the file name: every picture already made stays
        $path = 'partners/qr/'.substr(sha1(json_encode([self::VERSION, $card])), 0, 32).'.jpg';

        return rescue(function () use ($path, $card) {
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                $disk->put($path, $this->draw($card));
            }

            return $disk->url($path);
        });
    }

    public function draw(array $card): string
    {
        $s = self::S;
        [$w, $h] = [self::W * $s, self::H * $s];
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, ...$this->rgb($card['colour'])));
        $white = imagecolorallocate($im, 255, 255, 255);
        $dark = imagecolorallocate($im, 0x0F, 0x17, 0x2A);
        $gold = imagecolorallocate($im, 0xFB, 0xBF, 0x24);

        // The QR on white, on the right.
        $this->roundRect($im, 700 * $s, 55 * $s, 1145 * $s, 575 * $s, 28 * $s, $white);
        $qr = imagecreatefromstring((string) base64_decode(substr(strrchr($this->cards->qrDataUri($card['url']), ','), 1)));
        imagecopyresized($im, $qr, 727 * $s, 75 * $s, 0, 0, 391 * $s, 391 * $s, imagesx($qr), imagesy($qr));
        imagedestroy($qr);
        $scan = 'Scan to check';
        $this->text($im, 34 * $s, (int) (922.5 * $s - $this->width(34 * $s, $scan, 'ExtraBold') / 2), 530 * $s, $dark, $scan, 'ExtraBold');

        $x = 60 * $s;
        $maxW = 600 * $s;
        $this->pill($im, $x, 60 * $s, '1CallFix', 34 * $s, $white, $dark, 'ExtraBold');
        $this->pill($im, $x, 160 * $s, ($card['verified'] ?? true) ? 'VERIFIED PARTNER' : 'ON 1CALLFIX', 24 * $s, $gold, $dark, 'ExtraBold');
        $y = 225 * $s;
        // Our font has Latin letters only: a name in another script is left to the page itself.
        $name = preg_match('/[^\x{0020}-\x{024F}\x{2010}-\x{2026}]/u', $card['name']) || trim($card['name']) === '' ? $this->plain($card['what']) : $card['name'];
        [$size, $lines] = $this->fit($name, $maxW, [66, 58, 50, 42, 36], 2);
        foreach ($lines as $line) {
            $y += (int) round($size * 1.22);
            $this->text($im, $size, $x, $y, $white, $line, 'ExtraBold');
        }
        $details = array_filter([$name === $card['name'] ? $this->plain($card['what']) : '', $this->plain($card['city'])]);
        [$size, $lines] = $this->fit(implode(' · ', $details) ?: '1CallFix', $maxW, [32, 28, 24], 2);
        $y += 16 * $s;
        foreach ($lines as $line) {
            $y += (int) round($size * 1.35);
            $this->text($im, $size, $x, $y, $white, $line, 'Bold');
        }
        $this->text($im, 32 * $s, $x, 565 * $s, $white, 'ID '.$card['code'], 'ExtraBold');

        $out = imagecreatetruecolor(self::W, self::H);
        imagecopyresampled($out, $im, 0, 0, 0, 0, self::W, self::H, $w, $h);
        imagedestroy($im);
        ob_start();
        imagejpeg($out, null, 90);
        imagedestroy($out);

        return (string) ob_get_clean();
    }

    private function plain(string $text): string
    {
        return trim((string) preg_replace('/[^\x{0020}-\x{024F}\x{2010}-\x{2026}]/u', '', $text));
    }

    private function isPerson(Model $subject): bool
    {
        return $subject instanceof Provider || $subject instanceof FieldWorker;
    }
}
