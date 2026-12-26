<?php

namespace App\Livewire\Partners;

use App\Actions\AddPartnerForThemAction;
use App\Actions\RegisterHotelAction;
use App\Exceptions\AccountAlreadyExistsException;
use App\Models\Provider;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\ActivityLogger;
use App\Services\AuthorizationService;
use App\Services\Customer\CustomerLocationContext;
use App\Services\Catalog\ServiceCatalogQuery;
use App\Support\FillIn;
use App\Support\MapPin;
use App\Support\PhoneNumber;
use App\Support\ShopTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Add a partner (owner 2026-12-25): a shop, restaurant, hotel ... sends its details on WhatsApp; the team adds it here and
 * fills in the rest on the partner's own screens (App\Support\FillIn). The owner later signs in with a code on their own
 * mobile. Franchise and zone staff see and add only partners of their own area.
 */
class Setup extends Component
{
    use WithPagination;

    public bool $adding = false;

    public string $kind = '';

    public string $owner = '';

    public string $phone = '';

    public string $business = '';

    public string $shopType = '';

    public string $hotelType = '';

    /** @var array<int|string> */
    public array $skills = [];

    public string $address = '';

    public string $mapLink = '';

    public $lat = null;

    public $lng = null;

    public $zoneId = '';

    public bool $asked = false;

    public string $search = '';

    // The "Address & mobile" card of one business.
    public string $editKind = '';

    public ?int $editId = null;

    public string $notice = '';

    public function mount(): void
    {
        $this->guard();
        FillIn::stop(); // back on this page = done filling in
        if ($this->zones()->count() === 1) {
            $this->zoneId = (string) $this->zones()->first()->id;
        }
    }

    private function guard(): void
    {
        abort_unless(auth()->user()?->hasPermissionAnywhere(FillIn::PERMISSION), 403, 'You do not have permission to add partners.');
    }

    /** Only areas this person works in. */
    private function zones()
    {
        return once(fn () => Zone::with('franchise')->where('is_active', true)->whereNotNull('franchise_id')->orderBy('name')->get()->filter(fn (Zone $z) => $this->covers($z))->values());
    }

    private function covers(Zone $z): bool
    {
        return auth()->user()->hasPermission(FillIn::PERMISSION, array_filter(['zone_id' => $z->id, 'franchise_id' => $z->franchise_id,
            'city_id' => $z->franchise?->city_id, 'country_id' => $z->franchise?->country_id]));
    }

    public function toggleSwitch(): void
    {
        abort_unless(auth()->user()->role === 'super_admin', 403);
        Setting::set(FillIn::SWITCH, FillIn::on() ? '0' : '1');
        ActivityLogger::log(auth()->user(), 'setting', 0, 'Fill in for partners switched '.(FillIn::on() ? 'on' : 'off'));
    }

    public function startAdding(): void
    {
        $this->reset('kind', 'owner', 'phone', 'business', 'shopType', 'hotelType', 'skills', 'address', 'mapLink', 'lat', 'lng', 'asked', 'editId', 'editKind', 'notice');
        $this->resetErrorBag();
        $this->adding = true;
    }

    public function cancel(): void
    {
        $this->adding = false;
        $this->reset('editId', 'editKind');
        $this->resetErrorBag();
    }

    public function updatedMapLink(): void
    {
        $this->resetErrorBag('mapLink');
        if (trim($this->mapLink) === '') {
            return;
        }
        if ($pin = MapPin::fromText($this->mapLink)) {
            [$this->lat, $this->lng] = $pin;
        } else {
            $this->addError('mapLink', 'We could not read a place from that. Open the link, then tap the same place on the map below.');
        }
    }

    /** The place on the map, checked: inside a zone this person works in. Null pin = none given. */
    private function pinZone(): ?Zone
    {
        if (! is_numeric($this->lat) || ! is_numeric($this->lng)) {
            $this->lat = $this->lng = null;

            return null;
        }
        $zone = app(CustomerLocationContext::class)->nearestCoveringZone((float) $this->lat, (float) $this->lng);
        if ($zone === null || ! $this->covers($zone)) {
            $this->addError('mapLink', $zone === null ? 'That place is outside our delivery areas.' : 'That place is outside your area.');
        }

        return $zone;
    }

    public function add(AddPartnerForThemAction $action): void
    {
        $this->guard();
        if (! FillIn::on()) {
            $this->addError('kind', 'Adding partners is switched off.');

            return;
        }
        $named = ! in_array($this->kind, ['homes', 'vehicles', 'service'], true);
        $this->validate([
            'kind' => ['required', Rule::in(array_keys(FillIn::KINDS))],
            'owner' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'business' => [$named ? 'required' : 'nullable', 'string', 'min:2', 'max:120'],
            'shopType' => [$this->kind === 'commerce' ? 'required' : 'nullable', Rule::in(ShopTypes::pickable())],
            'hotelType' => [$this->kind === 'hotel' ? 'required' : 'nullable', Rule::in(RegisterHotelAction::joinableTypes()->pluck('slug')->all())],
            'skills' => [$this->kind === 'service' ? 'required' : 'nullable', 'array'],
            'skills.*' => ['integer', Rule::in($this->services()->pluck('id')->all())],
            'address' => ['required', 'string', 'min:6', 'max:255'],
            'asked' => ['accepted'],
        ], [
            'kind.required' => 'Tap what they run.', 'owner.required' => 'Type the owner’s name.', 'phone.required' => 'Type the owner’s mobile number.',
            'business.required' => 'Type the name of the business.', 'shopType.required' => 'Tap what the shop sells.', 'hotelType.required' => 'Tap the kind of stay.',
            'skills.required' => 'Tap at least one service.', 'address.required' => 'Type the address.', 'address.min' => 'Type a little more of the address.',
            'asked.accepted' => 'Tick this only when they asked you to add them.',
        ]);
        if (! PhoneNumber::looksValid($this->phone) || preg_match('/^(\d)\1+$/', PhoneNumber::national($this->phone))) {
            $this->addError('phone', 'Type the owner’s real 10-digit mobile number. They sign in with it.');
        }
        $zone = $this->pinZone();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        $zone ??= $this->zones()->firstWhere('id', (int) $this->zoneId);
        if (! $zone) {
            $this->addError('zoneId', 'Choose the area.');

            return;
        }

        try {
            $made = $action->execute(auth()->user(), $zone, [
                'kind' => $this->kind, 'owner' => trim($this->owner), 'phone' => $this->phone, 'business' => trim($this->business),
                'address' => trim($this->address), 'lat' => $this->lat === null ? null : (float) $this->lat, 'lng' => $this->lng === null ? null : (float) $this->lng,
                'shop_type' => $this->shopType, 'hotel_type' => $this->hotelType, 'skills' => array_map('intval', $this->skills),
            ]);
        } catch (AccountAlreadyExistsException) {
            $this->addError('phone', 'This mobile number already has this kind of business, or cannot be used. Search for it below.');

            return;
        }

        $this->adding = false;
        if ($made['business'] !== null && FillIn::refusal(auth()->user(), $made['provider']) === null) {
            $this->fill_in(FillIn::kindOf($made['business']), $made['business']->id);

            return;
        }
        $this->notice = 'Added. '.$made['provider']->user->name.' can sign in with a code on their mobile.';
        $this->search = '';
    }

    /** The business, only when it is in this person's area. */
    private function find(string $kind, int $id): Model
    {
        $this->guard();
        $class = FillIn::KINDS[$kind][2] ?? null;
        abort_if($class === null, 404);
        $m = $class::with(['provider.user', 'franchise'])->findOrFail($id);
        abort_unless(FillIn::kindOf($m) === $kind && auth()->user()->hasPermission(FillIn::PERMISSION, FillIn::scopeOf($m)), 404);

        return $m;
    }

    public function fill_in(string $kind, int $id): void
    {
        $m = $this->find($kind, $id);
        if ($why = FillIn::refusal(auth()->user(), $m->provider)) {
            session()->now('setup-error', $why);

            return;
        }
        FillIn::start(auth()->user(), $m->provider, $kind, $m);
        $this->redirect(FillIn::pagesFor($kind, $m)[0][1]);
    }

    public function editPlace(string $kind, int $id): void
    {
        $m = $this->find($kind, $id);
        $this->startAdding();
        $this->adding = false;
        $this->editKind = $kind;
        $this->editId = $id;
        $this->owner = (string) $m->provider?->user?->name;
        $this->phone = (string) $m->provider?->user?->phone;
        $this->address = (string) $m->address_line;
        $this->lat = $m->lat ?? null;
        $this->lng = $m->lng ?? null;
    }

    /** The owner's name and mobile can change only until they have signed in with a code themselves. */
    public static function numberIsOpen(?User $u): bool
    {
        return $u !== null && $u->phone_verified_at === null && in_array($u->role, ['customer', 'provider'], true) && ! $u->roleAssignments()->exists();
    }

    public function savePlace(): void
    {
        $m = $this->find($this->editKind, (int) $this->editId);
        $user = $m->provider?->user;
        $open = self::numberIsOpen($user) && FillIn::refusal(auth()->user(), $m->provider) === null;
        $this->validate(['address' => ['required', 'string', 'min:6', 'max:255']] + ($open ? ['owner' => ['required', 'string', 'min:2', 'max:120'], 'phone' => ['required', 'string', 'max:20']] : []));
        $moved = (string) $this->lat !== (string) $m->lat || (string) $this->lng !== (string) $m->lng;
        if ($moved) {
            $this->pinZone();
        }
        $national = $open ? PhoneNumber::national($this->phone) : (string) $user?->phone;
        $newNumber = $open && $national !== (string) $user->phone;
        if ($newNumber && (! PhoneNumber::looksValid($this->phone) || preg_match('/^(\d)\1+$/', $national))) {
            $this->addError('phone', 'Type the owner’s real 10-digit mobile number. They sign in with it.');
        } elseif ($newNumber && User::withTrashed()->where('phone', $national)->exists()) {
            $this->addError('phone', 'This number already belongs to another account.');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        DB::transaction(function () use ($m, $user, $open, $newNumber, $national, $moved) {
            $can = $m->getFillable();
            $place = ['address_line' => trim($this->address)] + ($moved && $this->lat !== null ? ['lat' => (float) $this->lat, 'lng' => (float) $this->lng] : []);
            $before = $m->only(array_keys($place));
            $m->update(array_intersect_key($place, array_flip($can)));
            $log = ['from' => $before, 'to' => $place];
            if ($open) {
                $old = (string) $user->phone;
                $user->forceFill(['name' => trim($this->owner), 'phone' => $national]);
                if ($newNumber) {
                    // A new number is a new person: whatever sign-in the old one had stops working.
                    $user->forceFill(['password' => null, 'remember_token' => null]
                        + (str_ends_with(strtolower((string) $user->email), \App\Console\Commands\TestAccountsCommand::DOMAIN) ? ['email' => null, 'email_verified_at' => null] : []));
                    foreach (FillIn::businesses($m->provider) as $b) {
                        $col = in_array('contact_phone', $b['model']->getFillable(), true) ? 'contact_phone' : 'phone';
                        if ((string) $b['model']->{$col} === $old) {
                            $b['model']->update([$col => $national]);
                        }
                    }
                    $log['mobile'] = ['from' => $old, 'to' => $national];
                }
                $user->save();
            }
            ActivityLogger::logModel(auth()->user(), $m, 'Team changed the address or owner details', $log);
        });
        $this->reset('editId', 'editKind');
        $this->notice = 'Saved.';
    }

    private function services()
    {
        return once(fn () => app(ServiceCatalogQuery::class)->categories()->get(['id', 'name'])
            ->concat(ServiceCategory::whereIn('external_id', ServiceCategory::STAFF_FIRST)->where('is_active', false)->orderBy('sort_order')->get(['id', 'name'])));
    }

    /** @return array<string, string> scope columns shared by every business table */
    private const COLUMNS = ['zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id'];

    private function rows()
    {
        $me = auth()->user();
        $auth = app(AuthorizationService::class);
        $classes = collect(FillIn::KINDS)->pluck(2)->filter()->unique();
        $find = trim($this->search);

        return Provider::query()->with('user')
            ->where(function ($q) use ($classes, $auth, $me, $find) {
                foreach ($classes as $class) {
                    $name = in_array('name', (new $class)->getFillable(), true) ? 'name' : 'title';
                    $mine = fn () => $auth->scopeQuery($class::query(), $me, FillIn::PERMISSION, self::COLUMNS);
                    $q->orWhere(fn ($w) => $w->whereIn('id', $mine()->select('provider_id'))
                        ->when($find !== '', fn ($w) => $w->where(fn ($s) => $s->whereIn('id', $mine()->where($name, 'like', "%{$find}%")->select('provider_id'))
                            ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$find}%")->orWhere('phone', 'like', "%{$find}%")))));
                }
            })
            ->latest('id')->paginate(15);
    }

    public function render()
    {
        $this->guard();
        $rows = $this->rows();
        $list = collect($rows->items())->map(fn (Provider $p) => ['provider' => $p,
            'businesses' => FillIn::businesses($p)->filter(fn ($b) => auth()->user()->hasPermission(FillIn::PERMISSION, FillIn::scopeOf($b['model'])))->values()]);
        $near = $this->editId ? null : $this->zones()->firstWhere('id', (int) $this->zoneId) ?? $this->zones()->first();

        return view('livewire.partners.setup', [
            'on' => FillIn::on(), 'isSuper' => auth()->user()->role === 'super_admin', 'rows' => $rows, 'list' => $list, 'zones' => $this->zones(),
            'stays' => $this->adding && $this->kind === 'hotel' ? RegisterHotelAction::joinableTypes() : collect(),
            'services' => $this->adding && $this->kind === 'service' ? $this->services() : collect(),
            'shopTypes' => $this->adding && $this->kind === 'commerce' ? array_intersect_key(ShopTypes::TYPES, array_flip(ShopTypes::pickable())) : [],
            'editing' => $this->editId ? $this->find($this->editKind, $this->editId) : null, 'near' => $near,
        ])->layout('layouts.admin', ['title' => 'Add a partner']);
    }
}
