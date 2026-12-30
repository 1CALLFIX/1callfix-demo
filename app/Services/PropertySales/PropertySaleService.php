<?php

namespace App\Services\PropertySales;

use App\Console\Commands\TestAccountsCommand;
use App\Models\City;
use App\Models\PropertySale;
use App\Models\PropertySaleContactView;
use App\Models\PropertySaleDocument;
use App\Models\PropertySaleReport;
use App\Models\Store;
use App\Models\User;
use App\Models\Zone;
use App\Notifications\PropertySaleOwnerNotice;
use App\Notifications\Support\ChannelResolver;
use App\Services\ActivityLogger;
use App\Support\MarketplaceSettings;
use App\Support\PhoneNumber;
use App\Support\PropertySaleSettings;
use App\Support\Seo\CityModules;
use Illuminate\Database\Eloquent\Builder;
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
        'furnishing', 'features', 'zone_id', 'landmark', 'lat', 'lng', 'cover_image', 'photos', 'survey_number', 'owner_name', 'owner_phone',
    ];

    /** Fields of a live post that change at once (an owner's price too). */
    private const CHANGE_AT_ONCE = ['negotiable', 'about', 'furnishing', 'features'];

    /** What the owner said yes to: a change by the agent asks the owner again. */
    private const OWNER_AGREED_TO = ['kind', 'area_value', 'area_unit', 'survey_number', 'owner_phone'];

    public static function onIn(array $scope): bool
    {
        return PropertySaleSettings::on('propsale.enabled', $scope);
    }

    /** Free posts without a papers check are on here (owner 2026-12-30); the Verified badge is asked for separately. */
    public static function freePosting(array $scope): bool
    {
        return PropertySaleSettings::on('propsale.free_posting', $scope);
    }

    /** Free posting is on in some area of this city: the list then says what the Verified badge means. */
    public static function freeIn(City $city): bool
    {
        return self::postingZones()->contains(fn (Zone $z) => $z->franchise?->city_id === $city->id && self::freePosting(self::zoneScope($z)));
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

        $askedBefore = $sale?->pending_price;
        [$sale, $again] = DB::transaction(function () use ($poster, $sale, $fields, $postedBy, $zone) {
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

            // A live post (its papers check still good, or a free post): some changes at once, the rest looked at again.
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
        if ($sale->pending_price !== null && $sale->pending_price !== $askedBefore) {
            $this->tell(self::ownerAccount($sale), 'price_asked', $sale);
        }

        return [$sale, $again];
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
        // The survey number is only for the papers check: added to a free post, it changes nothing buyers see.
        $atOnce = array_merge(self::CHANGE_AT_ONCE, $sale->checkValid() ? [] : ['survey_number']);
        $again = array_diff($changed, $atOnce, ['price', 'title', 'franchise_id']) !== [];
        // Run out, so not counted: going back to the team brings it up again, which needs room like a new post does.
        if ($again && $sale->isExpired() && ($reason = self::cannotPostReason($sale->user, $sale->scope(), $sale->posted_by, $sale->id))) {
            throw new \RuntimeException($reason);
        }
        $sale->update($again ? $fields + ['status' => 'in_review', 'submitted_at' => now()] : array_intersect_key($fields, array_flip(array_merge($atOnce, ['price', 'pending_price', 'owner_confirmed_at', 'owner_confirmed_via']))));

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
        $out['furnishing'] = $building ? $pick('furnishing', PropertySale::FURNISHINGS) : null;
        $out['features'] = array_values(array_intersect(array_keys(PropertySale::featuresFor($kind)), array_filter((array) ($fields['features'] ?? []), 'is_string'))) ?: null;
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
        // A survey number written for the first time (for the papers check) is not a change of what the owner agreed to.
        $changed = $sale->survey_number === null ? array_diff($changed, ['survey_number']) : $changed;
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

    /** What is still missing before this post can be sent, or null when it is ready. $papers = for the papers check. */
    public static function readyReason(PropertySale $sale, bool $papers = true): ?string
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
            ! $papers => null,
            ! $sale->survey_number => 'Please enter the survey number or door number.',
            ! self::hasPapers($sale) => 'Please add a photo of one ownership paper.',
            default => null,
        };
    }

    private static function hasPapers(PropertySale $sale): bool
    {
        return $sale->documents()->where('kind', '!=', 'ec')->exists();
    }

    /** Post it free, without a papers check: the team looks at it, then it goes up without the Verified badge. */
    public function postFree(User $poster, PropertySale $sale): PropertySale
    {
        self::assertPoster($poster, $sale);
        if (! self::freePosting($sale->scope())) {
            throw new \RuntimeException('Your papers must be checked before this goes up. Please add them.');
        }
        if ($sale->isSold() || ! $sale->isEditable()) {
            throw new \RuntimeException('This post cannot be sent now.');
        }
        if ($reason = self::cannotPostReason($poster, $sale->scope(), $sale->posted_by, $sale->id) ?? self::readyReason($sale, false)) {
            throw new \RuntimeException($reason);
        }
        $sale->update(['status' => 'in_review', 'submitted_at' => now(), 'rejection_reason' => null]);

        return $sale->fresh();
    }

    /** May papers be added or removed now? Not while the team is checking, nor after. */
    public static function papersOpen(PropertySale $sale): bool
    {
        return $sale->isEditable() || ($sale->status === 'approved' && ! $sale->checkValid() && $sale->check_requested_at === null);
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
        if ($extension === null || $file->getSize() > 10 * 1024 * 1024) {
            throw new \RuntimeException('Please add a JPG, PNG or PDF of up to 10 MB.');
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
            throw new \RuntimeException('Only a property that is up and not sold can be changed here.');
        }
    }

    /** Sold: it leaves every list; its page stays up saying "Sold" (links never break). No undo. */
    public function markSold(User $poster, PropertySale $sale): PropertySale
    {
        self::assertVerified($poster, $sale);
        $sale->update(['sold_at' => now(), 'is_active' => false, 'is_featured' => false, 'featured_until' => null, 'pending_price' => null]);
        $this->tell(self::ownerAccount($sale), 'sold', $sale);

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
        if (! $sale->mayShow()) {
            throw new \RuntimeException('Your papers check is over a year old. Send it for a new check.');
        }
        if ($sale->isExpired() && ($reason = self::cannotPostReason($poster, $sale->scope(), $sale->posted_by, $sale->id))) {
            throw new \RuntimeException($reason);
        }
        $sale->update(['expires_at' => now()->addDays((int) PropertySaleSettings::get('propsale.listing_days', $sale->scope())), 'is_active' => true]);

        return $sale->fresh();
    }

    // ── the owner's yes (agent posts) ──────────────────────────────────────────────────────────────────────────────

    /** The link the agent shares with the owner. */
    public static function confirmLink(PropertySale $sale): string
    {
        return route('customer.property-confirm', $sale->owner_confirm_token);
    }

    /** WhatsApp to the owner with that link: the first yes, or the OK on a new price. */
    public static function ownerWhatsApp(PropertySale $sale): string
    {
        $words = $sale->ownerConfirmed() ? 'Please OK the new price of your property: ' : 'Please confirm my listing of your property: ';

        return 'https://wa.me/91'.$sale->owner_phone.'?text='.rawurlencode($words.self::confirmLink($sale));
    }

    /** Is this signed-in person the owner the agent named? Only a verified number proves it. */
    public static function isNamedOwner(User $user, PropertySale $sale): bool
    {
        return $sale->isAgent() && $user->id !== $sale->user_id && $user->phone_verified_at !== null && $user->status === 'active'
            && PropertySale::phoneKey($user->phone) !== '' && PropertySale::phoneKey($user->phone) === PropertySale::phoneKey($sale->owner_phone);
    }

    /** The real owner's account: the one that said yes, or (a yes on a call) whoever has that verified number. */
    private static function ownerAccount(PropertySale $sale): ?User
    {
        $phone = PropertySale::phoneKey($sale->owner_phone);
        if ($sale->owner || $phone === '') {
            return $sale->owner;
        }

        return User::whereIn('phone', [$phone, PhoneNumber::e164($phone), ltrim(PhoneNumber::e164($phone), '+'), '0'.$phone])->get()
            ->first(fn (User $u) => self::isNamedOwner($u, $sale));
    }

    /** What the owner is asked to agree to: the new price when one is waiting. */
    public static function askedPrice(PropertySale $sale): float
    {
        return (float) ($sale->pending_price ?? $sale->price);
    }

    /** The owner acts on their own property: checked, locked, and the post re-read. */
    private function asOwner(User $owner, PropertySale $sale, callable $action): PropertySale
    {
        return DB::transaction(function () use ($owner, $sale, $action) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (! self::isNamedOwner($owner, $sale)) {
                throw new \RuntimeException('Please sign in with the mobile number the agent gave: ending '.substr((string) $sale->owner_phone, -4).'.');
            }
            if ($sale->status === 'refused' || $sale->isSold()) {
                throw new \RuntimeException('This post is closed.');
            }
            $action($sale);

            return $sale->fresh();
        });
    }

    private static function assertPriceSeen(PropertySale $sale, ?float $seen): void
    {
        if ($seen !== null && $seen !== self::askedPrice($sale)) {
            throw new \RuntimeException('The price has just changed. Please look at it again.');
        }
    }

    /** "Yes, I allow this agent to sell at ₹X". $seenPrice = the price on the owner's screen. */
    public function ownerConfirm(User $owner, PropertySale $sale, ?float $seenPrice = null): PropertySale
    {
        $sale = $this->asOwner($owner, $sale, function (PropertySale $s) use ($owner, $seenPrice) {
            self::assertPriceSeen($s, $seenPrice);
            $s->update(['owner_user_id' => $owner->id] + self::yes($s, 'link'));
            ActivityLogger::logModel($owner, $s, 'Owner said yes to the agent at '.PropertySale::money($s->price));
        });
        $this->tell($sale->user, 'owner_said_yes', $sale);

        return $sale;
    }

    /** The owner's yes, for the price asked. A post the owner had stopped comes back. */
    private static function yes(PropertySale $sale, string $via): array
    {
        if (self::askedPrice($sale) <= 0) {
            throw new \RuntimeException('The agent has not written the price yet.');
        }

        return [
            'owner_confirmed_at' => now(), 'owner_confirmed_via' => $via, 'price' => self::askedPrice($sale), 'pending_price' => null, 'owner_withdrew_at' => null,
        ] + ($sale->status === 'approved' && $sale->owner_withdrew_at !== null ? ['is_active' => true] : []);
    }

    /** "No, I did not allow this": closed for good. */
    public function ownerDeny(User $owner, PropertySale $sale): PropertySale
    {
        $sale = $this->asOwner($owner, $sale, function (PropertySale $s) use ($owner) {
            $s->update([
                'owner_user_id' => $owner->id, 'owner_confirmed_at' => null, 'owner_confirmed_via' => null, 'pending_price' => null,
                'status' => 'refused', 'is_active' => false, 'rejection_reason' => 'The owner said they did not allow this agent.',
            ]);
            self::closeReports($owner, $s, 'upheld');
            ActivityLogger::logModel($owner, $s, 'Owner said they did not allow this agent');
        });
        $this->tell($sale->user, 'owner_said_no', $sale);

        return $sale;
    }

    /** The owner stops the agent: the post leaves the site at once. Only the owner's new yes brings it back. */
    public function ownerWithdraw(User $owner, PropertySale $sale): PropertySale
    {
        $sale = $this->asOwner($owner, $sale, function (PropertySale $s) use ($owner) {
            $s->update(['owner_user_id' => $owner->id, 'owner_withdrew_at' => now(), 'is_active' => false, 'pending_price' => null]);
            ActivityLogger::logModel($owner, $s, 'Owner stopped the agent');
        });
        $this->tell($sale->user, 'owner_withdrew', $sale);

        return $sale;
    }

    public function ownerApprovePrice(User $owner, PropertySale $sale, ?float $seenPrice = null): PropertySale
    {
        $sale = $this->asOwner($owner, $sale, function (PropertySale $s) use ($owner, $seenPrice) {
            self::assertPriceWaiting($s);
            self::assertPriceSeen($s, $seenPrice);
            $s->update(['owner_user_id' => $owner->id, 'price' => $s->pending_price, 'pending_price' => null]);
            ActivityLogger::logModel($owner, $s, 'Owner agreed to the new price '.PropertySale::money($s->price));
        });
        $this->tell($sale->user, 'price_agreed', $sale);

        return $sale;
    }

    public function ownerRejectPrice(User $owner, PropertySale $sale): PropertySale
    {
        $sale = $this->asOwner($owner, $sale, function (PropertySale $s) use ($owner) {
            self::assertPriceWaiting($s);
            ActivityLogger::logModel($owner, $s, 'Owner did not agree to the new price '.PropertySale::money($s->pending_price));
            $s->update(['owner_user_id' => $owner->id, 'pending_price' => null]);
        });
        $this->tell($sale->user, 'price_refused', $sale);

        return $sale;
    }

    private static function assertPriceWaiting(PropertySale $sale): void
    {
        if ($sale->pending_price === null) {
            throw new \RuntimeException('There is no new price to answer.');
        }
    }

    /** The team called the owner and they said yes (for owners who do not use the app). The caller checks the permission. */
    public function confirmByCall(User $checker, PropertySale $sale, string $note): PropertySale
    {
        $note = trim($note);
        if (! $sale->isAgent()) {
            throw new \RuntimeException("Only an agent post needs the owner's yes.");
        }
        if (mb_strlen($note) < 10) {
            throw new \RuntimeException('Please write what the owner said on the call.');
        }

        return DB::transaction(function () use ($checker, $sale, $note) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status === 'refused' || $sale->isSold()) {
                throw new \RuntimeException('This post is closed.');
            }
            $sale->update(self::yes($sale, 'call'));
            ActivityLogger::logModel($checker, $sale, 'Owner said yes on a call at '.PropertySale::money($sale->price).': '.$note);

            return $sale->fresh();
        });
    }

    /** The team called the owner about a new price and they agreed. Only while the owner's yes to the agent stands. */
    public function priceOkByCall(User $checker, PropertySale $sale, string $note): PropertySale
    {
        self::assertNotOwn($checker, $sale);
        if (! $sale->ownerConfirmed()) {
            throw new \RuntimeException('The owner has not allowed this agent, or stopped them. They must say yes themselves.');
        }
        self::assertPriceWaiting($sale);
        $sale = $this->confirmByCall($checker, $sale, $note);
        $this->tell($sale->user, 'price_agreed', $sale);

        return $sale;
    }

    // ── the team's check (franchise or HQ; the caller checks the permission and scope) ──────────────────────────────

    /** The checker is never the poster or the owner, by account or by mobile number. */
    private static function assertNotOwn(User $checker, PropertySale $sale): void
    {
        $phone = PropertySale::phoneKey($checker->phone);
        $theirs = array_filter([PropertySale::phoneKey($sale->user?->phone), PropertySale::phoneKey($sale->owner_phone)]);
        if (in_array($checker->id, [$sale->user_id, $sale->owner_user_id], true) || in_array($phone, $theirs, true)) {
            throw new \RuntimeException('You cannot check your own listing. Ask another team member or HQ.');
        }
    }

    /**
     * Papers match: the post goes live. $ticks: name_ok, record_ok (both needed), ec_ok, owner_called (agent posts:
     * the team called the owner; the note says what they said).
     */
    public function verify(User $checker, PropertySale $sale, array $ticks, string $note): PropertySale
    {
        $tick = fn (string $key) => (bool) ($ticks[$key] ?? false);
        $note = trim($note);
        $wasUp = $sale->status === 'approved';
        $sale = DB::transaction(function () use ($checker, $sale, $tick, $note) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            self::assertNotOwn($checker, $sale);
            if (($sale->status !== 'in_review' && ! $sale->waitsForBadge()) || $sale->isSold()) {
                throw new \RuntimeException('This post is not waiting for a check.');
            }
            if (! self::hasPapers($sale)) {
                throw new \RuntimeException('There is no ownership paper on this post, so it cannot be verified.');
            }
            if (! $tick('name_ok') || ! $tick('record_ok')) {
                throw new \RuntimeException('Please tick both: the name matches, and you checked the government record.');
            }
            $sale = $this->needOwnersYes($checker, $sale, $tick('owner_called'), $note);
            $sale->update([
                // A free post its owner paused stays paused when the badge comes.
                'status' => 'approved', 'rejection_reason' => null, 'is_active' => $sale->status === 'approved' ? $sale->is_active : true, 'check_requested_at' => null,
                // Where posting is free, it stays up (without the badge) when the check runs out.
                'free_ok_at' => $sale->free_ok_at ?? (self::freePosting($sale->scope()) ? now() : null), 'checked_at' => now(), 'checked_by' => $checker->id,
                // Looking again at a changed post does not give another year: only a new paid check does.
                'check_expires_at' => $sale->checkValid() ? $sale->check_expires_at : now()->addDays((int) PropertySaleSettings::get('propsale.check_valid_days', $sale->scope())),
                'expires_at' => now()->addDays((int) PropertySaleSettings::get('propsale.listing_days', $sale->scope())),
                'check_name_ok' => true, 'check_record_ok' => true, 'check_ec_ok' => $tick('ec_ok'), 'check_note' => $note !== '' ? $note : null,
            ]);

            return $sale->fresh();
        });
        $this->tell($sale->user, 'verified', $sale);
        $wasUp || $this->tell(self::ownerAccount($sale), 'owner_verified', $sale);

        return $sale;
    }

    private function needOwnersYes(User $checker, PropertySale $sale, bool $called, string $note): PropertySale
    {
        if ($sale->ownerConfirmed()) {
            return $sale;
        }
        if (! $called) {
            throw new \RuntimeException('The owner has not said yes yet. Ask the agent to send the link, or call the owner and tick the box.');
        }

        return $this->confirmByCall($checker, $sale, $note);
    }

    /** The post looks real: up as a free post, without the Verified badge. A papers check asked for stays in the queue. */
    public function showWithoutBadge(User $checker, PropertySale $sale, bool $ownerCalled = false, string $note = ''): PropertySale
    {
        $sale = DB::transaction(function () use ($checker, $sale, $ownerCalled, $note) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            self::assertNotOwn($checker, $sale);
            if ($sale->status !== 'in_review' || $sale->isSold()) {
                throw new \RuntimeException('This post is not waiting for you.');
            }
            if (! self::freePosting($sale->scope())) {
                throw new \RuntimeException('Free posting is off here: check the papers first.');
            }
            if ($sale->checkValid()) {
                throw new \RuntimeException('This post has the Verified badge. Look at the papers again and tap Verify.');
            }
            $sale = $this->needOwnersYes($checker, $sale, $ownerCalled, trim($note));
            $sale->update([
                'status' => 'approved', 'rejection_reason' => null, 'is_active' => true, 'free_ok_at' => $sale->free_ok_at ?? now(), 'checked_by' => $checker->id,
                'expires_at' => now()->addDays((int) PropertySaleSettings::get('propsale.listing_days', $sale->scope())),
            ]);

            return $sale->fresh();
        });
        $this->tell($sale->user, 'shown', $sale);
        $this->tell(self::ownerAccount($sale), 'owner_verified', $sale);

        return $sale;
    }

    /** The papers are not clear enough: the free post stays up, the person adds better ones and asks again, free. */
    public function askForPapers(User $checker, PropertySale $sale, string $reason): PropertySale
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new \RuntimeException('Tell the person which paper is missing or not clear.');
        }
        $sale = DB::transaction(function () use ($checker, $sale, $reason) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            self::assertNotOwn($checker, $sale);
            if (! $sale->waitsForBadge() || $sale->isSold()) {
                throw new \RuntimeException('This post is not waiting for the Verified badge.');
            }
            $sale->update(['check_requested_at' => null, 'rejection_reason' => mb_substr(trim($reason), 0, 500)]);

            return $sale->fresh();
        });
        $this->tell($sale->user, 'papers_unclear', $sale);

        return $sale;
    }

    private function close(User $checker, PropertySale $sale, string $reason, string $status, string $event, string $ask): PropertySale
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new \RuntimeException($ask);
        }
        $sale = DB::transaction(function () use ($checker, $sale, $reason, $status) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            self::assertNotOwn($checker, $sale);
            if (! in_array($sale->status, ['in_review', 'approved'], true) || $sale->isSold()) {
                throw new \RuntimeException('This post is closed or not sent yet.');
            }
            $sale->update(['status' => $status, 'rejection_reason' => mb_substr($reason, 0, 500), 'is_active' => false, 'check_requested_at' => null, 'checked_by' => $checker->id]);

            return self::closeReports($checker, $sale, 'upheld'); // taken down: nothing is left to look at
        });
        $this->tell($sale->user, $event, $sale);

        return $sale;
    }

    /** Needs changes: the person fixes it and sends it again, free. */
    public function sendBack(User $checker, PropertySale $sale, string $reason): PropertySale
    {
        return $this->close($checker, $sale, $reason, 'rejected', 'needs_changes', 'Tell the person what to change.');
    }

    /** The papers do not match: closed for good. The fee is not returned (a refund is a manual money action). */
    public function refuse(User $checker, PropertySale $sale, string $reason): PropertySale
    {
        return $this->close($checker, $sale, $reason, 'refused', 'refused', 'Tell the person why it is refused.');
    }

    /** How many other property posts this person sent in: many "owner" posts is a sign of an agent. */
    public static function otherPostsBy(PropertySale $sale): int
    {
        return PropertySale::where('user_id', $sale->user_id)->whereKeyNot($sale->id)->where('status', '!=', 'draft')->count();
    }

    // ── what buyers see ────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Live posts in this city whose own zone has it on: papers checked within the year or let up as a free post, not run out, not hidden, and
     * an agent's only while the owner's yes stands; never of a suspended or closed account. With $withSold, sold ones too: their page stays up saying "Sold"
     * (links never break), never in lists. Test accounts are hidden by the shop rule.
     */
    public static function publicIn(City $city, bool $withSold = false): Builder
    {
        $query = PropertySale::query()->where('status', 'approved')->whereNull('hidden_for_reports_at')
            ->where(fn ($q) => $q->where('posted_by', 'owner')->orWhere(fn ($a) => $a->whereNotNull('owner_confirmed_at')->whereNull('owner_withdrew_at')))
            ->where(fn ($q) => $q->where(fn ($live) => $live->where('is_active', true)->whereNull('sold_at')
                ->where(fn ($ok) => $ok->where('check_expires_at', '>', now())->orWhereNotNull('free_ok_at'))
                ->where(fn ($e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now())))
                ->when($withSold, fn ($or) => $or->orWhereNotNull('sold_at')))
            ->whereHas('franchise', fn ($q) => $q->where('city_id', $city->id))
            ->whereHas('user', fn ($q) => $q->where('status', 'active'));
        CityModules::wherePropertySaleOn($query, $city);
        if (MarketplaceSettings::on('marketplace.hide_test_shops') && ! Store::isTestViewer(auth()->user())) {
            $query->whereDoesntHave('user', fn ($q) => $q->where('email', 'like', '%'.TestAccountsCommand::DOMAIN));
        }

        return $query;
    }

    /** Can buyers see and call about this post now? */
    public static function visible(PropertySale $sale): bool
    {
        $city = $sale->franchise?->city;

        return $city !== null && self::publicIn($city)->whereKey($sale->id)->exists();
    }

    /** May this buyer see the number now? 'ok' | 'verify' | 'limit'. A number already seen stays visible. */
    public static function phoneAccess(User $buyer, PropertySale $sale): string
    {
        if ($buyer->phone_verified_at === null) {
            return 'verify';
        }
        if (PropertySaleContactView::where('customer_id', $buyer->id)->where('property_sale_id', $sale->id)->exists()) {
            return 'ok';
        }
        $seen = PropertySaleContactView::where('customer_id', $buyer->id)->where('created_at', '>=', now()->subDay())->count();

        return $seen >= (int) PropertySaleSettings::get('propsale.phone_views_per_day', $sale->scope()) ? 'limit' : 'ok';
    }

    /**
     * The number of the person who posted (an agent's post gives the agent's, never the owner's); every look is logged.
     *
     * @throws \RuntimeException with a reason to show the buyer
     */
    public function revealPhone(User $buyer, PropertySale $sale): string
    {
        if (! self::visible($sale)) {
            throw new \RuntimeException('This property is not available right now.');
        }
        if ($sale->user_id === $buyer->id) {
            throw new \RuntimeException('This is your own post.');
        }
        match (self::phoneAccess($buyer, $sale)) {
            'verify' => throw new \RuntimeException('Please verify your mobile number first. It keeps everyone safe.'),
            'limit' => throw new \RuntimeException('You have seen many numbers today. Please try tomorrow.'),
            default => null,
        };
        PropertySaleContactView::firstOrCreate(['property_sale_id' => $sale->id, 'customer_id' => $buyer->id]);

        return (string) $sale->user?->phone;
    }

    // ── reports ────────────────────────────────────────────────────────────────────────────────────────────────────

    /** One report per person; enough open reports hide the post until the team looks. */
    public function report(User $by, PropertySale $sale, string $reason, ?string $note = null): PropertySaleReport
    {
        if ($sale->user_id === $by->id) {
            throw new \RuntimeException('This is your own post.');
        }
        if (! array_key_exists($reason, PropertySaleReport::REASONS)) {
            throw new \RuntimeException('Please pick a reason.');
        }

        return DB::transaction(function () use ($by, $sale, $reason, $note) {
            $sale = PropertySale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->reports()->where('user_id', $by->id)->exists()) {
                throw new \RuntimeException('You have already reported this property. Thank you, the team will check it.');
            }
            $report = $sale->reports()->create(['user_id' => $by->id, 'reason' => $reason, 'note' => ($n = trim((string) $note)) !== '' ? mb_substr($n, 0, 500) : null]);
            $open = $sale->reports()->where('status', 'open')->count();
            $hide = $open >= (int) PropertySaleSettings::get('propsale.reports_to_hide', $sale->scope());
            $sale->update(['open_reports' => $open] + ($hide && $sale->hidden_for_reports_at === null ? ['hidden_for_reports_at' => now()] : []));

            return $report;
        });
    }

    private static function closeReports(User $by, PropertySale $sale, string $as): PropertySale
    {
        $sale->reports()->where('status', 'open')->update(['status' => $as, 'handled_by' => $by->id, 'handled_at' => now()]);
        $sale->update(['open_reports' => 0, 'hidden_for_reports_at' => null]);

        return $sale->fresh();
    }

    /** The post is fine: reports closed, and it is up again if they had hidden it. */
    public function dismissReports(User $by, PropertySale $sale): PropertySale
    {
        self::assertNotOwn($by, $sale);

        return DB::transaction(fn () => self::closeReports($by, $sale, 'dismissed'));
    }

    /** The reports are right: taken down and sent back with the reason. */
    public function upholdReports(User $by, PropertySale $sale, string $reason): PropertySale
    {
        return $this->sendBack($by, $sale, $reason);
    }

    /**
     * A closed account's personal details are erased (AccountDeletionService, 30 days after closing): their own posts
     * come down and lose the papers and every private detail; an agent's post that names them as the owner loses their
     * name and number, and with them the yes.
     */
    public static function eraseFor(User $user): void
    {
        $ownerGone = ['owner_name' => null, 'owner_phone' => null, 'owner_user_id' => null, 'owner_confirm_token' => null, 'owner_confirmed_at' => null, 'owner_confirmed_via' => null, 'pending_price' => null, 'is_active' => false];
        PropertySale::where('user_id', $user->id)->with('documents')->get()->each(function (PropertySale $sale) use ($ownerGone) {
            Storage::disk('local')->delete($sale->documents->pluck('path')->all());
            $sale->documents()->delete();
            $sale->update($ownerGone + ['survey_number' => null, 'lat' => null, 'lng' => null, 'check_note' => null]);
        });
        $phone = $user->phone_verified_at !== null ? PropertySale::phoneKey($user->phone) : '';
        PropertySale::where('posted_by', 'agent')->where('user_id', '!=', $user->id)
            ->where(fn ($q) => $q->where('owner_user_id', $user->id)->when($phone !== '', fn ($or) => $or->orWhere('owner_phone', $phone)))
            ->get()->each(fn (PropertySale $sale) => $sale->update($ownerGone));
    }

    /** Daily (homes:tidy): a post whose papers check is over a year old comes down, and the poster is told once. */
    public function tidy(): int
    {
        $done = 0;
        PropertySale::where('status', 'approved')->where('is_active', true)->whereNull('sold_at')->where('check_expires_at', '<=', now())->whereNull('free_ok_at')
            ->with('user')->chunkById(100, function ($sales) use (&$done) {
                foreach ($sales as $sale) {
                    $sale->update(['is_active' => false]);
                    $this->tell($sale->user, 'check_expired', $sale);
                    $done++;
                }
            });

        return $done;
    }

    /** A message to the poster or the owner. Never stops the action when it cannot be sent. */
    private function tell(?User $person, string $event, PropertySale $sale): void
    {
        if ($person) {
            rescue(fn () => $person->notify(new PropertySaleOwnerNotice($event, $sale, ChannelResolver::resolve($sale->scope()))));
        }
    }
}
