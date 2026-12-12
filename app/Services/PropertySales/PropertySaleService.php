<?php

namespace App\Services\PropertySales;

use App\Models\PropertySale;
use App\Models\PropertySaleDocument;
use App\Models\User;
use App\Models\Zone;
use App\Support\PhoneNumber;
use App\Support\PropertySaleSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Property for sale (owner 2026-12-12): the rules in one place.
 *
 * - Posting: a signed-in person with a verified mobile number, as the owner (a few posts) or as an agent (more posts,
 *   always badged). An agent gives the owner's name and number, and the owner must say yes.
 * - Papers: at least one ownership paper and the survey / door number, on the private disk, for the checking team only.
 * - A live post: "can be discussed" and the words change at once; an owner's price too; an agent's price waits for the
 *   owner's OK; anything else goes back to the team (no new fee while the papers check is good).
 * - Contact only: no sale money runs through us, so no benefit or money rule applies to the sale itself.
 */
class PropertySaleService
{
    /** What the form may set. Everything else (status, check, owner's yes, ...) is set by the rules, never by a form. */
    private const FIELDS = [
        'kind', 'area_value', 'area_unit', 'price', 'negotiable', 'bedrooms', 'built_up_sqft', 'facing', 'road_facing', 'layout_approval', 'about',
        'zone_id', 'landmark', 'lat', 'lng', 'cover_image', 'photos', 'survey_number', 'owner_name', 'owner_phone',
    ];

    /** Fields of a live post that change at once (an owner's price too). */
    private const CHANGE_AT_ONCE = ['negotiable', 'about'];

    /** What the owner said yes to: a change by the agent asks the owner again. */
    private const OWNER_AGREED_TO = ['kind', 'area_value', 'area_unit', 'survey_number', 'owner_phone'];

    public static function onIn(array $scope): bool
    {
        return PropertySaleSettings::on('propsale.enabled', $scope);
    }

    /** Areas where a person can post now. @return Collection<int, Zone> */
    public static function postingZones(): Collection
    {
        return Zone::query()->with('franchise')->whereHas('franchise', fn ($q) => $q->where('status', 'active'))->orderBy('name')->get()
            ->filter(fn (Zone $z) => self::onIn(self::zoneScope($z)))->values();
    }

    private static function zoneScope(?Zone $zone): array
    {
        return array_filter([
            'zone_id' => $zone?->id, 'franchise_id' => $zone?->franchise_id,
            'city_id' => $zone?->franchise?->city_id, 'country_id' => $zone?->franchise?->country_id,
        ]);
    }

    /** Posts of this person, as owner or as agent, that count toward their limit. */
    public static function liveCount(User $user, string $postedBy, ?int $exceptId = null): int
    {
        return PropertySale::where('user_id', $user->id)->where('posted_by', $postedBy)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->get()
            ->filter(fn (PropertySale $s) => $s->countsTowardLimit())->count();
    }

    /** Null when this person may post (another) property here, else a plain reason to show them. */
    public static function cannotPostReason(User $user, array $scope, string $postedBy, ?int $exceptId = null): ?string
    {
        if (! $user->phone || $user->phone_verified_at === null) {
            return 'Please verify your mobile number first. It keeps everyone safe.';
        }
        if ($user->status !== 'active') {
            return 'Your account cannot post property right now. Please contact us.';
        }
        $max = (int) PropertySaleSettings::get($postedBy === 'agent' ? 'propsale.max_live_agent' : 'propsale.max_live_owner', $scope);
        if (self::liveCount($user, $postedBy, $exceptId) >= $max) {
            return $postedBy === 'agent'
                ? "You can have {$max} posts up at a time. Mark one as sold to post another."
                : "An owner can have {$max} posts up at a time. Mark one as sold to post another. Selling for other people? Post as an agent.";
        }

        return null;
    }

    private static function assertPoster(User $poster, PropertySale $sale): void
    {
        if ($sale->user_id !== $poster->id) {
            throw new \RuntimeException('This is not your post.');
        }
    }

    /**
     * The person saves their post (new or existing).
     *
     * @return array{0: PropertySale, 1: bool} the post, and whether it went back to the team for a quick check
     */
    public function save(User $poster, ?PropertySale $sale, array $fields): array
    {
        if ($sale !== null) {
            self::assertPoster($poster, $sale);
            match (true) {
                $sale->isSold() => throw new \RuntimeException('This property is sold. Post it again if you have another one.'),
                $sale->status === 'in_review' => throw new \RuntimeException('We are checking this property. You can change it once we reply.'),
                $sale->status === 'refused' => throw new \RuntimeException('This post was refused and cannot be changed.'),
                default => null,
            };
        }
        // Owner or agent is chosen once: the badge, the fee and the limit all depend on it.
        $postedBy = $sale?->posted_by ?? (($fields['posted_by'] ?? null) === 'agent' ? 'agent' : 'owner');
        $zone = Zone::with('franchise')->find($fields['zone_id'] ?? null);
        $fields = $this->clean($poster, $postedBy, $fields);
        $fields['franchise_id'] = $zone?->franchise_id;
        $fields['title'] = PropertySale::makeTitle((string) $fields['kind'], (float) $fields['area_value'], (string) $fields['area_unit'], $fields['bedrooms'], $zone?->name);

        return DB::transaction(function () use ($poster, $sale, $fields, $postedBy, $zone) {
            if ($sale === null) {
                if (! $zone || ! self::onIn(self::zoneScope($zone))) {
                    throw new \RuntimeException('Posting property is not open in this area yet.');
                }
                if ($reason = self::cannotPostReason($poster, self::zoneScope($zone), $postedBy)) {
                    throw new \RuntimeException($reason);
                }

                return [PropertySale::create($fields + [
                    'user_id' => $poster->id, 'posted_by' => $postedBy, 'slug' => PropertySale::uniqueSlug($fields['title']),
                    'owner_confirm_token' => $postedBy === 'agent' ? Str::random(40) : null,
                ]), false];
            }
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $changed = array_keys(array_filter($fields, fn ($value, $field) => ! self::same($sale->getAttribute($field), $value), ARRAY_FILTER_USE_BOTH));
            if ($sale->isAgent()) {
                $fields += $this->askOwnerAgain($sale, $changed);
            }

            // A live post (its papers check still good): some changes at once, the rest looked at again.
            if ($sale->status === 'approved' && ! $sale->checkExpired()) {
                return $this->changeLive($sale, $fields, $changed);
            }

            // Not seen by customers now: just save. A link that was public once never changes.
            if ($sale->checked_at === null && $sale->title !== $fields['title']) {
                $fields['slug'] = PropertySale::uniqueSlug($fields['title'], $sale->id);
            }
            if ($sale->isAgent() && in_array('price', $changed, true)) {
                $fields = ['owner_confirmed_at' => null, 'owner_confirmed_via' => null, 'pending_price' => null] + $fields;
            }
            $sale->update($fields);

            return [$sale->fresh(), false];
        });
    }

    /** @return array{0: PropertySale, 1: bool} */
    private function changeLive(PropertySale $sale, array $fields, array $changed): array
    {
        if (in_array('price', $changed, true) && ($reason = self::priceReason($fields['price'], $sale->scope()))) {
            throw new \RuntimeException($reason);
        }
        if ($word = self::bannedWordIn([$fields['about'], $fields['landmark']], $sale->scope())) {
            throw new \RuntimeException("Sorry, \"{$word}\" cannot be in a property post.");
        }
        if ($sale->isAgent()) {
            // The owner sees every price: customers keep the agreed one until the owner says OK.
            $fields['pending_price'] = in_array('price', $changed, true) ? $fields['price'] : null;
            unset($fields['price']);
        }
        $again = array_diff($changed, self::CHANGE_AT_ONCE, ['price', 'title', 'franchise_id']) !== [];
        $sale->update($again ? $fields + ['status' => 'in_review', 'submitted_at' => now()] : array_intersect_key($fields, array_flip(array_merge(self::CHANGE_AT_ONCE, ['price', 'pending_price']))));

        return [$sale->fresh(), $again];
    }

    /** Tidy what the form sent: only its own fields, in clean shapes, and only what fits this kind of property. */
    private function clean(User $poster, string $postedBy, array $fields): array
    {
        $text = fn (string $key) => ($v = trim((string) ($fields[$key] ?? ''))) !== '' ? $v : null;
        $number = fn (string $key) => is_numeric($fields[$key] ?? null) && (float) $fields[$key] > 0 ? round((float) $fields[$key], 2) : null;
        $pick = fn (string $key, array $options) => array_key_exists((string) ($fields[$key] ?? ''), $options) ? (string) $fields[$key] : null;
        $kind = $pick('kind', PropertySale::KINDS) ?? throw new \RuntimeException('Tap what kind of property it is.');
        $building = PropertySale::kindIsBuilding($kind);

        $out = array_intersect_key($fields, array_flip(self::FIELDS));
        $out['kind'] = $kind;
        $out['area_value'] = $number('area_value');
        $out['area_unit'] = $pick('area_unit', PropertySale::UNITS);
        $out['price'] = $number('price');
        $out['negotiable'] = (bool) ($fields['negotiable'] ?? false);
        $out['bedrooms'] = $building && ($n = (int) ($fields['bedrooms'] ?? 0)) > 0 ? min($n, 20) : null;
        $out['built_up_sqft'] = $building && ($n = $number('built_up_sqft')) ? (int) $n : null;
        $out['facing'] = $pick('facing', PropertySale::FACINGS);
        $out['road_facing'] = ! $building && (bool) ($fields['road_facing'] ?? false);
        $out['layout_approval'] = $kind === 'plot' ? $pick('layout_approval', PropertySale::LAYOUTS) : null;
        $out['lat'] = is_numeric($fields['lat'] ?? null) ? round((float) $fields['lat'], 7) : null;
        $out['lng'] = is_numeric($fields['lng'] ?? null) ? round((float) $fields['lng'], 7) : null;
        $out['photos'] = array_values(array_slice((array) ($fields['photos'] ?? []), 0, PropertySale::MAX_PHOTOS));
        foreach (['about', 'landmark', 'survey_number', 'cover_image'] as $key) {
            $out[$key] = $text($key);
        }
        $out['owner_name'] = $out['owner_phone'] = null;
        if ($postedBy === 'agent') {
            $out['owner_name'] = $text('owner_name') ?? throw new \RuntimeException("Please write the owner's name.");
            if (! PhoneNumber::looksValid((string) ($fields['owner_phone'] ?? ''))) {
                throw new \RuntimeException("Please enter the owner's 10-digit mobile number.");
            }
            $out['owner_phone'] = PropertySale::phoneKey($fields['owner_phone']);
            if ($out['owner_phone'] === PropertySale::phoneKey($poster->phone)) {
                throw new \RuntimeException("The owner's mobile must be different from yours. If you own it, post as the owner.");
            }
        }

        return $out;
    }

    /** The agent changed something the owner said yes to: the yes no longer counts. A new owner number gets a new link. */
    private function askOwnerAgain(PropertySale $sale, array $changed): array
    {
        $out = array_intersect($changed, self::OWNER_AGREED_TO) !== [] ? ['owner_confirmed_at' => null, 'owner_confirmed_via' => null] : [];
        if (in_array('owner_phone', $changed, true)) {
            $out += ['owner_user_id' => null, 'owner_withdrew_at' => null, 'owner_confirm_token' => Str::random(40)];
        }

        return $out;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        return match (true) {
            is_array($a) || is_array($b) => array_values((array) $a) === array_values((array) $b),
            is_bool($a) || is_bool($b) => (bool) $a === (bool) $b,
            is_numeric($a) && is_numeric($b) => (float) $a === (float) $b,
            default => (string) $a === (string) $b,
        };
    }

    private static function priceReason(mixed $price, array $scope): ?string
    {
        $min = (int) PropertySaleSettings::get('propsale.min_price', $scope);
        $max = (int) PropertySaleSettings::get('propsale.max_price', $scope);

        return $price === null || (float) $price < $min || (float) $price > $max
            ? 'Please enter a price between '.PropertySale::money($min).' and '.PropertySale::money($max).'.' : null;
    }

    /** The first banned word or phrase found (whole words, any case), or null. */
    private static function bannedWordIn(array $texts, array $scope): ?string
    {
        $text = implode(' ', array_filter($texts));
        foreach (preg_split('/\R/', (string) PropertySaleSettings::get('propsale.banned', $scope)) as $word) {
            $word = trim($word);
            if ($word !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu', $text)) {
                return $word;
            }
        }

        return null;
    }

    /** What is still missing before this post can be paid for and sent, or null when it is ready. */
    public static function readyReason(PropertySale $sale): ?string
    {
        $scope = $sale->scope();
        $photos = ($sale->cover_image ? 1 : 0) + count((array) $sale->photos);
        $minPhotos = (int) PropertySaleSettings::get('propsale.min_photos', $scope);

        return match (true) {
            ! $sale->cover_image => 'Please add a main photo.',
            $photos < $minPhotos => "Please add at least {$minPhotos} photos.",
            ! $sale->area_value || ! $sale->area_unit => 'Please enter the size of the property.',
            $sale->isBuilding() && ! $sale->bedrooms => 'Please tap how many bedrooms it has.',
            ($price = self::priceReason($sale->price, $scope)) !== null => $price,
            ! $sale->zone_id => 'Please tap your area.',
            ! self::onIn($scope) => 'Posting property is not open in this area yet.',
            ($word = self::bannedWordIn([$sale->about, $sale->landmark], $scope)) !== null => "Sorry, \"{$word}\" cannot be in a property post.",
            ! $sale->survey_number => 'Please enter the survey number or door number.',
            ! $sale->documents()->where('kind', '!=', 'ec')->exists() => 'Please add a photo of one ownership paper.',
            default => null,
        };
    }

    /** May papers be added or removed now? Not while the team is checking, nor after. */
    public static function papersOpen(PropertySale $sale): bool
    {
        return $sale->isEditable() || ($sale->status === 'approved' && $sale->checkExpired());
    }

    /** One ownership paper, on the private disk. @throws \RuntimeException with a reason to show the person */
    public function addDocument(User $poster, PropertySale $sale, UploadedFile $file, string $kind): PropertySaleDocument
    {
        self::assertPoster($poster, $sale);
        if (! self::papersOpen($sale)) {
            throw new \RuntimeException('Papers cannot be changed while we are checking them.');
        }
        if (! array_key_exists($kind, PropertySale::DOC_KINDS)) {
            throw new \RuntimeException('Please tap what paper this is.');
        }
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][(string) $file->getMimeType()] ?? null;
        if ($extension === null || $file->getSize() > 8 * 1024 * 1024) {
            throw new \RuntimeException('Please add a JPG, PNG or PDF of up to 8 MB.');
        }
        if ($sale->documents()->count() >= PropertySale::MAX_DOCUMENTS) {
            throw new \RuntimeException('Up to '.PropertySale::MAX_DOCUMENTS.' papers. Remove one first.');
        }
        $path = 'property-sales/'.$sale->id.'/'.Str::uuid().'.'.$extension;
        Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));

        return $sale->documents()->create(['kind' => $kind, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 200)]);
    }

    public function removeDocument(User $poster, PropertySale $sale, int $documentId): void
    {
        self::assertPoster($poster, $sale);
        if (! self::papersOpen($sale)) {
            throw new \RuntimeException('Papers cannot be changed while we are checking them.');
        }
        if ($document = $sale->documents()->find($documentId)) {
            Storage::disk('local')->delete($document->path);
            $document->delete();
        }
    }

    private static function assertVerified(User $poster, PropertySale $sale): void
    {
        self::assertPoster($poster, $sale);
        if ($sale->status !== 'approved' || $sale->isSold()) {
            throw new \RuntimeException('Only a verified property that is not sold can be changed here.');
        }
    }

    /** Sold: it leaves every list; its page stays up saying "Sold" (links never break). No undo. */
    public function markSold(User $poster, PropertySale $sale): PropertySale
    {
        self::assertVerified($poster, $sale);
        $sale->update(['sold_at' => now(), 'is_active' => false, 'is_featured' => false, 'featured_until' => null, 'pending_price' => null]);

        return $sale->fresh();
    }

    /** "Not available now" / "Available again". */
    public function setAvailable(User $poster, PropertySale $sale, bool $on): PropertySale
    {
        self::assertVerified($poster, $sale);
        $sale->update(['is_active' => $on]);

        return $sale->fresh();
    }

    /** Another listing period, free while the papers check is good. */
    public function renew(User $poster, PropertySale $sale): PropertySale
    {
        self::assertVerified($poster, $sale);
        if (! $sale->checkValid()) {
            throw new \RuntimeException('Your papers check is over a year old. Send it for a new check.');
        }
        if ($sale->isExpired() && ($reason = self::cannotPostReason($poster, $sale->scope(), $sale->posted_by, $sale->id))) {
            throw new \RuntimeException($reason);
        }
        $sale->update(['expires_at' => now()->addDays((int) PropertySaleSettings::get('propsale.listing_days', $sale->scope())), 'is_active' => true]);

        return $sale->fresh();
    }
}
