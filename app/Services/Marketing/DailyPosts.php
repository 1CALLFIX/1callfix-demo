<?php

namespace App\Services\Marketing;

use App\Console\Commands\TestAccountsCommand;
use App\Models\Accommodation;
use App\Models\Banner;
use App\Models\City;
use App\Models\Event;
use App\Models\Franchise;
use App\Models\Hall;
use App\Models\HouseListing;
use App\Models\Provider;
use App\Models\RentalItem;
use App\Models\Setting;
use App\Models\SocialPost;
use App\Models\Store;
use App\Models\VehicleListing;
use App\Services\ActivityLogger;
use App\Services\Catalog\ServiceCatalogQuery;
use App\Services\Parcel\ParcelReadiness;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Three posts a day by themselves (owner 2026-12-29: "any 1 module in morning and 1 service in afternoon and 1 shop in
 * evening", the same post on Facebook, Instagram, Google and as an app alert, for the local people of every city).
 *
 * Today's and tomorrow's posts are made ahead as normal scheduled social posts, so the team sees them in Social posts and
 * can edit or skip them; AutoPoster sends them at their time. Only things people can really book are picked: a module that
 * is on and has something in it, a service with an approved partner in the city, a shop with something to sell. The one
 * posted longest ago comes first. A post the team planned within two hours of a slot takes that slot.
 */
class DailyPosts
{
    public const ON = 'marketing.daily.on';

    public const APP = 'marketing.daily.app';

    public const TIME = 'marketing.daily.time.';

    /** slot => [icon and words, what it posts, default time, times to choose from] */
    public const SLOTS = [
        'morning' => ['🌅 Morning', 'one module', '09:00', ['08:00', '09:00', '10:00']],
        'afternoon' => ['☀️ Afternoon', 'one service', '13:00', ['12:00', '13:00', '15:00']],
        'evening' => ['🌆 Evening', 'one shop', '18:30', ['17:30', '18:30', '20:00']],
    ];

    /** Our shop banners show many kinds of goods: they go out only when a city has this many shops selling. */
    public const ENOUGH_SHOPS = 7;

    /** Made for the "open your shop" post. */
    public const JOIN_PICTURE = '/images/marketing/open-your-shop.jpg';

    public const SWITCHED_OFF = 'Daily posts switched off';

    /** module => [page after the city, words in English, words in Telugu] */
    private const MODULES = [
        'service' => ['services', '🔧 Need help at home? AC, plumbing, electrical and more. Book in a few taps.', '🔧 ఇంటి పనులకు సహాయం కావాలా? ఏసీ, ప్లంబింగ్, ఎలక్ట్రికల్ ఇంకా ఎన్నో. కొన్ని ట్యాప్‌లలో బుక్ చేసుకోండి.'],
        'parcel' => ['parcel', '📦 Send a parcel across town. We pick it up at your door.', '📦 ఊళ్లో ఎక్కడికైనా పార్సెల్ పంపండి. మీ ఇంటి దగ్గరకే వచ్చి తీసుకుంటాం.'],
        'shop' => ['shop', '🛍️ Your local shops are online. Order from home.', '🛍️ మీ ఊరి షాపులు ఇప్పుడు ఆన్‌లైన్‌లో. ఇంటి నుంచే ఆర్డర్ చేయండి.'],
        'food' => ['food', '🍽️ Hungry? Order from restaurants near you.', '🍽️ ఆకలిగా ఉందా? దగ్గరలోని రెస్టారెంట్ల నుంచి ఆర్డర్ చేయండి.'],
        'hotel' => ['hotels', '🏨 Family or guests coming? Book a room in minutes.', '🏨 బంధువులు వస్తున్నారా? నిమిషాల్లో రూమ్ బుక్ చేసుకోండి.'],
        'events' => ['events', '🎉 See what is happening near you and get your tickets.', '🎉 మీ దగ్గరలో జరిగే ఈవెంట్లు చూడండి, టికెట్లు తీసుకోండి.'],
        'rental' => ['rentals', '🔑 Halls, homes, vehicles and more on rent.', '🔑 ఫంక్షన్ హాళ్లు, ఇళ్లు, వాహనాలు అద్దెకు.'],
        'listings' => ['second-hand', '♻️ Buy and sell used things near you.', '♻️ మీ దగ్గరలో పాత వస్తువులు కొనండి, అమ్మండి.'],
    ];

    public function __construct(private ModuleGate $gate, private PostingRoutes $routes, private ServiceCatalogQuery $catalog, private ParcelReadiness $parcel) {}

    public static function on(): bool
    {
        return Setting::get(self::ON, '0') === '1';
    }

    public static function appOn(): bool
    {
        return Setting::get(self::APP, '1') === '1';
    }

    public static function time(string $slot): string
    {
        $t = (string) Setting::get(self::TIME.$slot, '');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : self::SLOTS[$slot][2];
    }

    /** Make the missing posts for today and tomorrow in every live city. Returns how many were made. */
    public function make(): int
    {
        if (! self::on()) {
            return 0;
        }
        $made = 0;
        $cities = City::where('is_active', true)->whereIn('id', Franchise::where('status', 'active')->whereNotNull('city_id')->select('city_id'))->orderBy('id')->get();
        $today = CarbonImmutable::now(SocialPostPlanner::zone())->startOfDay();
        foreach ([$today, $today->addDay()] as $day) {
            foreach ($cities as $i => $city) {
                foreach (array_keys(self::SLOTS) as $n => $slot) {
                    // Every city shares our one Facebook page, so the cities take turns there; the app alert is per city.
                    $made += (int) $this->makeOne($city, $slot, $day, ($day->dayOfYear + $n) % $cities->count() === $i);
                }
            }
        }

        return $made;
    }

    private function makeOne(City $city, string $slot, CarbonImmutable $day, bool $social): bool
    {
        [$h, $m] = explode(':', self::time($slot));
        $when = $day->setTime((int) $h, (int) $m);
        $marker = "marketing.daily.{$city->id}.{$slot}.{$day->toDateString()}";
        if ($when->isPast() || Cache::has($marker)) {
            return false;
        }
        $made = SocialPost::where('source', "daily_{$slot}")->where('city_id', $city->id)
            ->whereBetween('scheduled_for', [$day->utc(), $day->endOfDay()->utc()])
            ->where(fn ($q) => $q->whereNull('skip_reason')->orWhere('skip_reason', '!=', self::SWITCHED_OFF))->exists();
        $teamPost = SocialPost::whereIn('status', ['scheduled', 'approval', 'posted'])->where('source', 'not like', 'daily_%')
            ->where(fn ($q) => $q->whereNull('city_id')->orWhere('city_id', $city->id))
            ->whereBetween('scheduled_for', [$when->subHours(2)->utc(), $when->addHours(2)->utc()])->exists();
        $platforms = array_merge($social ? array_values(array_intersect(['facebook', 'instagram', 'google_business'], $this->routes->autoPlatforms())) : [],
            self::appOn() ? ['app'] : []);
        if ($made || $teamPost || $platforms === [] || ! ($pick = $this->pick($slot, $city))) {
            return false;
        }

        $franchises = Franchise::where('city_id', $city->id)->limit(2)->pluck('id');
        $post = SocialPost::create([
            'title' => Str::limit($pick['title'], 110, ''), 'caption_en' => $pick['en'], 'caption_te' => $pick['te'],
            'hashtags' => '#1CallFix #'.Str::studly($city->name).' '.$pick['tag'],
            'image_path' => $pick['image'], 'link_url' => $pick['link'], 'module' => $pick['module'],
            'city_id' => $city->id, 'country_id' => $city->country_id, 'franchise_id' => $franchises->count() === 1 ? $franchises->first() : null,
            'platforms' => $platforms, 'scheduled_for' => $when->utc(), 'status' => 'scheduled',
            'source' => "daily_{$slot}", 'source_ref' => $pick['group'].'|'.$pick['ref'],
        ]);
        // A post the team deletes stays deleted.
        Cache::put($marker, true, now()->addDays(3));
        ActivityLogger::logModel(null, $post, 'Daily post made automatically', ['slot' => $slot]);

        return true;
    }

    /** The candidate whose group (module, service category, shop), then itself, was posted longest ago. */
    private function pick(string $slot, City $city): ?array
    {
        $all = match ($slot) {
            'morning' => $this->modules($city),
            'afternoon' => $this->services($city),
            default => $this->shops($city),
        };
        // Facebook and Instagram take real photos only (not the drawn placeholder pictures); "[QA]" test rows never go out.
        $all = $all->filter(fn ($c) => $c['image'] && ! preg_match('/^data:|\.svg(\?|$)/i', $c['image']) && strlen($c['image']) <= 500 && ! str_contains($c['title'], '[QA]') && ! $this->gate->offReason($c['module'], $city->id));
        $refs = [];
        $groups = [];
        foreach (SocialPost::where('source', "daily_{$slot}")->where('city_id', $city->id)->orderBy('scheduled_for')->get(['source_ref', 'scheduled_for']) as $p) {
            $refs[$p->source_ref] = $groups[Str::before((string) $p->source_ref, '|')] = $p->scheduled_for->timestamp;
        }

        return $all->shuffle()->sortBy([
            fn ($a, $b) => ($groups[$a['group']] ?? 0) <=> ($groups[$b['group']] ?? 0),
            fn ($a, $b) => ($refs[$a['group'].'|'.$a['ref']] ?? 0) <=> ($refs[$b['group'].'|'.$b['ref']] ?? 0),
        ])->first();
    }

    private function modules(City $city): Collection
    {
        $has = [];
        $can = function (string $module) use (&$has, $city) {
            return $has[$module] ??= $this->hasSomething($module, $city);
        };
        $cleaning = $this->services($city)->contains(fn ($s) => str_contains($s['tag'], 'Clean'));

        // The picture must not promise what nobody here does: cleaning without a cleaner, "everything" with half of it empty.
        return $this->banners($city)->filter(fn ($b) => $can($b['module'])
            && ($cleaning || ! preg_match('/clean/i', $b['about']) || $b['module'] !== 'service')
            && (! preg_match('/everything/i', $b['about']) || collect(array_keys(self::MODULES))->every($can)));
    }

    /** Our live banners as pictures, each with the words of the module its link opens. */
    private function banners(City $city): Collection
    {
        return Banner::query()->currentlyLive()->whereNotNull('image')->orderBy('id')->get()->map(function (Banner $b) use ($city) {
            [$module, $linkCity] = ItemPost::place((string) $b->link);
            if (! isset(self::MODULES[$module]) || ($linkCity && $linkCity->id !== $city->id)) {
                return null;
            }
            [$page, $en, $te] = self::MODULES[$module];

            return ['about' => (string) $b->title, 'group' => $module, 'ref' => 'banner:'.$b->id, 'title' => preg_replace('/^(.*?[.?]).*$/us', '$1', $en), 'en' => "{$en}\n\n📍 {$city->name}", 'te' => $te,
                'tag' => '#'.Str::studly($page), 'image' => $b->image, 'link' => "/{$city->slug}/{$page}", 'module' => $module];
        })->filter()->values();
    }

    private function services(City $city): Collection
    {
        $skills = Provider::query()->where('kyc_status', 'approved')->where('is_active', true)->whereNotNull('skills')
            ->whereIn('franchise_id', $this->franchises($city))->whereDoesntHave('user', $this->testUser())
            ->pluck('skills')->flatten()->map(fn ($id) => (int) $id)->unique();

        return $this->catalog->services(['main_only' => true])->whereIn('category_id', $skills)->whereNotNull('cover_image')->with('category:id,name')->get()
            // Nobody looks for "un-install" in an advert.
            ->reject(fn ($s) => $s->needsPrice() || ! $s->slug || preg_match('/\bun-?\s?install/i', $s->name))
            ->map(fn ($s) => ['group' => 'category:'.$s->category_id, 'ref' => 'service:'.$s->id, 'title' => $s->name,
                'en' => "🔧 {$s->name} in {$city->name}, at your home.\n\nBook on 1CallFix in a few taps. A checked local professional comes to you.",
                'te' => "🔧 {$city->name} లో {$s->name}, మీ ఇంటి దగ్గరే. 1CallFix లో బుక్ చేసుకోండి.",
                'tag' => '#'.Str::studly(preg_replace('/[^A-Za-z0-9 ]+/', ' ', (string) $s->category?->name)), 'image' => $s->cover_image,
                'link' => "/{$city->slug}/services/{$s->slug}", 'module' => 'service'])->toBase()->values();
    }

    /** Shops and restaurants with something to sell. Few shops: "open your shop" takes a turn too. */
    private function shops(City $city): Collection
    {
        $shops = $this->storesIn($city)->with(['products' => fn ($q) => $q->where('is_active', true)->where('is_approved', true)])->get();
        $out = collect();
        foreach ($shops as $s) {
            $food = $s->isRestaurant();
            $base = ['group' => 'store:'.$s->id, 'tag' => $food ? '#Food' : '#Shop', 'link' => "/{$city->slug}/".($food ? 'food' : 'shop')."/{$s->slug}", 'module' => $food ? 'food' : 'shop'];
            if ($image = $s->cover_image ?: $s->logo) {
                $out->push($base + ['ref' => 'shop', 'title' => $s->name, 'image' => $image,
                    'en' => ($food ? '🍽️' : '🛍️')." {$s->name}, {$city->name}.\n\nNow on 1CallFix. Order from home.",
                    'te' => "{$city->name} లోని {$s->name} ఇప్పుడు 1CallFix లో. ఇంటి నుంచే ఆర్డర్ చేయండి."]);
            }
            foreach ($s->products->filter(fn ($p) => ! empty($p->images))->take(30) as $p) {
                $out->push($base + ['ref' => 'product:'.$p->id, 'title' => Str::limit("{$p->name} · {$s->name}", 100, ''), 'image' => array_values($p->images)[0],
                    'en' => "✨ {$p->name}\nfrom {$s->name}, {$city->name}.\n\nOrder on 1CallFix from home.",
                    'te' => "✨ {$s->name} నుంచి {$p->name}. 1CallFix లో ఇంటి నుంచే ఆర్డర్ చేయండి."]);
            }
        }
        if ($out->pluck('group')->unique()->count() < self::ENOUGH_SHOPS) {
            $out->push(['group' => 'join', 'ref' => 'shop', 'title' => 'Open your shop on 1CallFix', 'link' => '/partners', 'tag' => '#LocalShops', 'module' => 'shop',
                'image' => self::JOIN_PICTURE,
                'en' => "🏪 Have a shop in {$city->name}? Open it on 1CallFix and sell online to people near you.",
                'te' => "🏪 {$city->name} లో మీకు షాప్ ఉందా? 1CallFix లో తెరిచి మీ దగ్గరి వారికి ఆన్‌లైన్‌లో అమ్మండి."]);
        }

        return $out;
    }

    /** Is there anything to book there today? Nobody should open the post and find an empty page. */
    private function hasSomething(string $module, City $city): bool
    {
        $in = fn ($query) => $query->whereIn('franchise_id', $this->franchises($city));
        $real = fn ($query) => $in($query)->whereDoesntHave('provider.user', $this->testUser());

        return match ($module) {
            'service' => $this->services($city)->isNotEmpty(),
            'parcel' => $this->parcel->riderCount('city', $city->id) > 0,
            'shop' => $this->storesIn($city)->where('module', '!=', \App\Support\Modules::FOOD)->count() >= self::ENOUGH_SHOPS,
            'food' => $this->storesIn($city)->where('module', \App\Support\Modules::FOOD)->exists(),
            'hotel' => $real(Accommodation::query()->bookable())->whereHas('roomTypes', fn ($q) => $q->where('is_active', true))->exists(),
            'events' => $in(Event::query())->where('status', 'approved')->where('starts_at', '>', now()->addDay())
                ->whereDoesntHave('organiser.provider.user', $this->testUser())->exists(),
            'rental' => collect([Hall::class, HouseListing::class, VehicleListing::class])
                ->contains(fn ($c) => $real($c::query())->where('status', 'approved')->where('is_active', true)->exists()),
            'listings' => $in(RentalItem::query())->where('status', 'approved')->where('is_active', true)->whereNull('sold_at')
                ->whereDoesntHave('user', $this->testUser())->exists(),
            default => false,
        };
    }

    private function storesIn(City $city)
    {
        return Store::query()->publiclyVisible()->notTestShop()->whereNotNull('slug')->whereIn('franchise_id', $this->franchises($city))
            ->whereHas('products', fn ($q) => $q->where('is_active', true)->where('is_approved', true));
    }

    private function franchises(City $city): array
    {
        return Franchise::where('city_id', $city->id)->where('status', 'active')->pluck('id')->all();
    }

    private function testUser(): \Closure
    {
        return fn ($q) => $q->where('email', 'like', '%'.TestAccountsCommand::DOMAIN);
    }

    /** Switched off: what was made and not sent yet does not go out. */
    public function stop(): int
    {
        return SocialPost::where('source', 'like', 'daily_%')->where('status', 'scheduled')->where('scheduled_for', '>', now())
            ->whereDoesntHave('deliveries')->get()->each(function (SocialPost $p) {
                $p->forceFill(['status' => 'skipped', 'skip_reason' => self::SWITCHED_OFF])->save();
                Cache::forget("marketing.daily.{$p->city_id}.".Str::after($p->source, 'daily_').'.'.$p->scheduled_for->setTimezone(SocialPostPlanner::zone())->toDateString());
            })->count();
    }
}
