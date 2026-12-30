<?php

namespace App\Livewire\Customer\Account;

use App\Livewire\Concerns\FillsByVoice;
use App\Models\PropertySale;
use App\Models\Zone;
use App\Services\ActivityLogger;
use App\Services\PropertySales\CheckFeeService;
use App\Services\PropertySales\PropertySaleService;
use App\Services\WalletService;
use App\Support\ImageShrinker;
use App\Support\PropertySaleSettings;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Account → Sell land or a house → post / change a property (owner 2026-12-12). First one question: owner or agent
 * (fixed after the first save). Then numbered, coloured steps: photos, what it is, price, where, papers, pay for the
 * check. Nearly everything is a tap; the title is made for the person. Papers go to the private disk and are never
 * shown back. An agent gets a link to send to the real owner, who must say yes.
 */
class PropertySaleEditor extends Component
{
    use FillsByVoice;
    use WithFileUploads;

    #[Locked]
    public ?int $saleId = null;

    /** '' until the first tap; then owner | agent. */
    #[Locked]
    public string $postedBy = '';

    public string $kind = '';

    public string $areaValue = '';

    public string $areaUnit = '';

    public ?int $bedrooms = null;

    public string $builtUp = '';

    public string $facing = '';

    public bool $roadFacing = false;

    public string $layout = '';

    public string $about = '';

    public string $price = '';

    public bool $negotiable = false;

    public string $zoneId = '';

    public string $landmark = '';

    public string $lat = '';

    public string $lng = '';

    public string $furnishing = '';

    /** @var list<string> extras tapped, all optional */
    public array $features = [];

    public string $surveyNumber = '';

    public string $ownerName = '';

    public string $ownerPhone = '';

    /** @var list<string> saved photos */
    #[Locked]
    public array $photos = [];

    public $cover = null;

    public array $newPhotos = [];

    /** The paper being added: its kind (tapped first) and the file. */
    public string $docKind = '';

    public $paper = null;

    /** Papers picked before the first save. @var list<array{kind: string, file: mixed}> */
    public array $newPapers = [];

    #[Locked]
    public array $newPaperKinds = [];

    public string $notice = '';

    public function mount(?int $sale = null): void
    {
        $this->saleId = $sale;
        $s = $this->sale();
        abort_if($sale !== null && $s === null, 404);
        if ($s === null) {
            $zones = PropertySaleService::postingZones();
            $this->zoneId = $zones->count() === 1 ? (string) $zones->first()->id : '';
            // From the homepage card ("Sell a house"): the kind is already tapped.
            $kind = request()->query('kind');
            if (is_string($kind) && array_key_exists($kind, PropertySale::KINDS)) {
                $this->kind = $kind;
                $this->updatedKind($kind);
            }

            return;
        }
        $plain = fn ($v) => $v === null ? '' : (str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v);
        $this->postedBy = $s->posted_by;
        $this->kind = (string) $s->kind;
        $this->areaValue = $plain($s->area_value);
        $this->areaUnit = (string) $s->area_unit;
        $this->bedrooms = $s->bedrooms;
        $this->builtUp = $plain($s->built_up_sqft);
        $this->facing = (string) $s->facing;
        $this->roadFacing = $s->road_facing;
        $this->layout = (string) $s->layout_approval;
        $this->about = (string) $s->about;
        $this->price = $plain($s->pending_price ?? $s->price);
        $this->negotiable = $s->negotiable;
        $this->zoneId = (string) $s->zone_id;
        $this->landmark = (string) $s->landmark;
        $this->lat = (string) $s->lat;
        $this->lng = (string) $s->lng;
        $this->furnishing = (string) $s->furnishing;
        $this->features = array_values((array) $s->features);
        $this->surveyNumber = (string) $s->survey_number;
        $this->ownerName = (string) $s->owner_name;
        $this->ownerPhone = (string) $s->owner_phone;
        $this->photos = array_values((array) $s->photos);
    }

    private function sale(): ?PropertySale
    {
        return $this->saleId ? PropertySale::where('user_id', auth()->id())->find($this->saleId) : null;
    }

    /** The post as it would be, for prices and limits before the first save. */
    private function draft(): PropertySale
    {
        $zone = $this->zoneId !== '' ? Zone::with('franchise')->find((int) $this->zoneId) : null;

        return $this->sale() ?? (new PropertySale(['posted_by' => $this->postedBy ?: 'owner', 'zone_id' => $zone?->id, 'franchise_id' => $zone?->franchise_id]))->setRelation('franchise', $zone?->franchise);
    }

    public function pickRole(string $role): void
    {
        if ($this->saleId === null && in_array($role, ['owner', 'agent'], true)) {
            $this->postedBy = $role;
        }
    }

    public function changeRole(): void
    {
        if ($this->saleId === null) {
            $this->postedBy = '';
        }
    }

    public function pickZone(int $zoneId): void
    {
        $this->zoneId = (string) $zoneId;
    }

    /** A sensible size unit for what it is, so the person only types the number. */
    public function updatedKind(string $kind): void
    {
        $this->areaUnit = match ($kind) {
            'farm_land' => 'acres', 'commercial' => 'cents', 'flat' => 'sq_ft', default => 'sq_yards',
        };
        $this->docKind = '';
    }

    public function pickDocKind(string $kind): void
    {
        $this->docKind = array_key_exists($kind, PropertySale::DOC_KINDS) ? $kind : '';
    }

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    /** A paper was picked: saved at once on a saved post, else kept until the first save. */
    public function updatedPaper(): void
    {
        $this->validateOnly('paper', ['paper' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:20480']], [
            'paper.mimes' => 'Please add a JPG, PNG or PDF of up to 10 MB.', 'paper.max' => 'Please add a JPG, PNG or PDF of up to 10 MB.',
        ]);
        $kind = $this->docKind !== '' ? $this->docKind : self::usualPaper($this->kind);
        try {
            if ($sale = $this->sale()) {
                app(PropertySaleService::class)->addDocument(auth()->user(), $sale, $this->paper, $kind);
            } elseif (count($this->newPapers) < PropertySale::MAX_DOCUMENTS) {
                $this->newPapers[] = $this->paper;
                $this->newPaperKinds[] = $kind;
            }
        } catch (\RuntimeException $e) {
            $this->addError('paper', $e->getMessage());
        }
        $this->reset('paper', 'docKind');
    }

    /** The paper people usually have for this kind of property. */
    public static function usualPaper(string $kind): string
    {
        return $kind === 'farm_land' ? 'passbook' : 'sale_deed';
    }

    public function removeNewPaper(int $index): void
    {
        unset($this->newPapers[$index], $this->newPaperKinds[$index]);
        $this->newPapers = array_values($this->newPapers);
        $this->newPaperKinds = array_values($this->newPaperKinds);
    }

    public function removePaper(int $id): void
    {
        if (! ($sale = $this->sale())) {
            return;
        }
        try {
            app(PropertySaleService::class)->removeDocument(auth()->user(), $sale, $id);
        } catch (\RuntimeException $e) {
            $this->addError('paper', $e->getMessage());
        }
    }

    private function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(PropertySale::KINDS))],
            'areaValue' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'areaUnit' => ['nullable', Rule::in(array_keys(PropertySale::UNITS))],
            'bedrooms' => ['nullable', 'integer', 'between:1,20'],
            'builtUp' => ['nullable', 'numeric', 'min:1', 'max:999999'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'about' => ['nullable', 'string', 'max:2000'],
            'zoneId' => ['required', Rule::in(PropertySaleService::postingZones()->pluck('id')->push($this->sale()?->zone_id)->filter()->map(fn ($id) => (string) $id)->all())],
            'landmark' => ['nullable', 'string', 'max:160'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'furnishing' => ['nullable', 'string', 'max:12'],
            'features' => ['array', 'max:30'],
            'features.*' => ['string', 'max:30'],
            'surveyNumber' => ['nullable', 'string', 'max:80'],
            'ownerName' => ['nullable', 'string', 'max:120'],
            'ownerPhone' => ['nullable', 'string', 'max:20'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'newPhotos' => ['array', 'max:'.PropertySale::MAX_PHOTOS],
            'newPhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'newPapers' => ['array', 'max:'.PropertySale::MAX_DOCUMENTS],
            'newPapers.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:20480'],
        ];
    }

    private const MESSAGES = [
        'kind.required' => 'Tap what kind of property it is.', 'kind.in' => 'Tap what kind of property it is.',
        'areaValue.numeric' => 'Write the size as a number, e.g. 2 or 2.5.', 'areaValue.min' => 'Write the size as a number, e.g. 2 or 2.5.',
        'price.numeric' => 'Write the price as a number, e.g. 4000000.',
        'zoneId.required' => 'Tap your area.', 'zoneId.in' => 'Tap your area.',
        'newPhotos.max' => 'Up to 10 photos.',
    ];

    public function save(): ?PropertySale
    {
        $this->reset('notice');
        if ($this->postedBy === '') {
            return null;
        }
        try {
            $this->validate($this->rules(), self::MESSAGES);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('sale-missing'); // the page moves to the first missing answer: this form is long
            throw $e;
        }
        if (count($this->photos) + count($this->newPhotos) > PropertySale::MAX_PHOTOS) {
            $this->addError('newPhotos', 'Up to '.PropertySale::MAX_PHOTOS.' photos. Remove some first.');

            return null;
        }
        $existing = $this->sale();
        $folder = 'property-photos/'.auth()->id();
        $service = app(PropertySaleService::class);
        $fields = [
            'posted_by' => $this->postedBy, 'kind' => $this->kind, 'area_value' => $this->areaValue, 'area_unit' => $this->areaUnit, 'price' => $this->price,
            'negotiable' => $this->negotiable, 'bedrooms' => $this->bedrooms, 'built_up_sqft' => $this->builtUp, 'facing' => $this->facing,
            'road_facing' => $this->roadFacing, 'layout_approval' => $this->layout, 'about' => $this->about, 'zone_id' => (int) $this->zoneId,
            'landmark' => $this->landmark, 'lat' => $this->lat, 'lng' => $this->lng, 'survey_number' => $this->surveyNumber,
            'furnishing' => $this->furnishing, 'features' => $this->features,
            'owner_name' => $this->ownerName, 'owner_phone' => $this->ownerPhone,
            'cover_image' => $this->cover ? ImageShrinker::store($this->cover, $folder, 'item_photo') : $existing?->cover_image,
            'photos' => array_merge($this->photos, array_map(fn ($f) => ImageShrinker::store($f, $folder, 'item_photo'), $this->newPhotos)),
        ];
        try {
            [$sale, $again] = $service->save(auth()->user(), $existing, $fields);
            $this->saleId = $sale->id;
            foreach ($this->newPapers as $i => $file) {
                $service->addDocument(auth()->user(), $sale, $file, $this->newPaperKinds[$i] ?? self::usualPaper($this->kind));
            }
        } catch (\RuntimeException $e) {
            $this->addError('sale', $e->getMessage());

            return null;
        }
        $this->reset('cover', 'newPhotos', 'newPapers', 'newPaperKinds');
        $this->photos = array_values((array) $sale->photos);
        ActivityLogger::logModel(auth()->user(), $sale, $existing ? 'Property for sale post updated' : 'Property for sale post added');
        $this->notice = match (true) {
            $again => 'Saved. We will quickly check your change; the property shows again after that.',
            $sale->pending_price !== null => "Saved. The owner must OK the new price. Until then buyers see the old price.",
            $sale->status === 'approved' && ! $sale->checkExpired() => 'Saved. Buyers see it at once.',
            default => 'Saved.',
        };
        $this->dispatch('sale-message'); // the message is at the top of a long form

        return $sale;
    }

    /** Save, then do $step with the saved post; a plain reason on screen when it cannot go yet. */
    private function saveThen(callable $step): void
    {
        $sale = $this->save();
        if ($sale === null) {
            return;
        }
        try {
            $step(app(CheckFeeService::class), $sale);
        } catch (\RuntimeException $e) {
            $this->notice = '';
            $this->addError('sale', $e->getMessage());
        }
    }

    private function sent(PropertySale $sale): void
    {
        $this->toList("Sent! We will check the papers of \"{$sale->title}\"".($sale->status === 'approved' ? ' for the ✓ Verified badge' : ' and put it up').', usually within 2 days.');
    }

    private function toList(string $notice): void
    {
        session()->flash(PropertySales::NOTICE, $notice);
        $this->redirectRoute('customer.property-sales', navigate: true);
    }

    /** Free posting (owner 2026-12-30): the team looks at it, no papers and no fee needed. */
    public function postFree(): void
    {
        $this->saveThen(function ($fees, PropertySale $sale) {
            app(PropertySaleService::class)->postFree(auth()->user(), $sale);
            $this->toList("Sent, free! We take a quick look at \"{$sale->title}\" and put it up.");
        });
    }

    public function payFromWallet(): void
    {
        $this->saveThen(function (CheckFeeService $fees, PropertySale $sale) {
            $fees->payFromWallet(auth()->user(), $sale);
            $this->sent($sale);
        });
    }

    public function payOnline(): void
    {
        $this->saveThen(fn (CheckFeeService $fees, PropertySale $sale) => $this->dispatch('razorpay-open', order: $fees->startOnline(auth()->user(), $sale))->self());
    }

    /** A free check, or one already paid for. */
    public function send(): void
    {
        $this->saveThen(function (CheckFeeService $fees, PropertySale $sale) {
            $fees->submit(auth()->user(), $sale);
            $this->sent($sale);
        });
    }

    /** "Speak to fill": "2 acres farm land, 40 lakh" / "3 BHK flat, 1200 square feet, 65 lakh". */
    protected function voiceForm(): array
    {
        return [
            'kind' => 'a property to sell (land, plot, house or flat)',
            'example' => '2 acres farm land, 40 lakh rupees',
            'fields' => [
                'kind' => ['prop' => 'kind', 'label' => 'Kind', 'type' => 'choice', 'options' => PropertySale::KINDS, 'main' => true],
                'size' => ['prop' => 'areaValue', 'label' => 'Size', 'type' => 'number', 'hint' => 'The number only, e.g. 2.5'],
                'unit' => ['prop' => 'areaUnit', 'label' => 'Size in', 'type' => 'choice', 'options' => PropertySale::UNITS],
                'bedrooms' => ['prop' => 'bedrooms', 'label' => 'Bedrooms', 'type' => 'choice', 'int' => true, 'options' => [1 => '1 BHK', 2 => '2 BHK', 3 => '3 BHK', 4 => '4 BHK', 5 => '5 BHK'], 'hint' => 'House or flat only'],
                'price' => ['prop' => 'price', 'label' => 'Price', 'type' => 'number', 'main' => true, 'hint' => 'In rupees: 40 lakh = 4000000, 1 crore = 10000000'],
                'facing' => ['prop' => 'facing', 'label' => 'Facing', 'type' => 'choice', 'options' => PropertySale::FACINGS],
                'furnishing' => ['prop' => 'furnishing', 'label' => 'Furnishing', 'type' => 'choice', 'options' => PropertySale::FURNISHINGS, 'hint' => 'House or flat only'],
                'negotiable' => ['prop' => 'negotiable', 'label' => 'Price can be discussed', 'type' => 'bool', 'hint' => 'true only when they said the price can be discussed / negotiable'],
                'landmark' => ['prop' => 'landmark', 'label' => 'Landmark', 'type' => 'text', 'max' => 160, 'hint' => 'Only a place they said it is near'],
                'about' => ['prop' => 'about', 'label' => 'About it', 'type' => 'text', 'max' => 2000, 'hint' => 'Only what else they said about it (water, road, age), in short sentences'],
            ],
        ];
    }

    public function render()
    {
        $sale = $this->sale();
        $draft = $this->draft();
        $fees = app(CheckFeeService::class);
        $open = $sale === null || PropertySaleService::papersOpen($sale);

        return view('livewire.customer.account.property-sale-editor', [
            'sale' => $sale,
            'editable' => $sale === null || (! $sale->isSold() && in_array($sale->status, ['draft', 'rejected', 'approved'], true)),
            'free' => PropertySaleService::freePosting($draft->scope()),
            'featureChoices' => $this->kind !== '' ? PropertySale::featuresFor($this->kind) : [],
            'open' => $open && ! $sale?->isSold(),
            'agent' => $this->postedBy === 'agent',
            'building' => PropertySale::kindIsBuilding($this->kind),
            'blocked' => $sale === null && $this->postedBy !== '' ? PropertySaleService::cannotPostReason(auth()->user(), $draft->scope(), $this->postedBy) : null,
            'zones' => PropertySaleService::postingZones(),
            'papers' => $sale?->documents()->orderBy('id')->get() ?? collect(),
            'docKinds' => $this->kind === 'farm_land' ? PropertySale::DOC_KINDS : array_diff_key(PropertySale::DOC_KINDS, ['one_b' => 1, 'adangal' => 1] + ($this->kind === 'commercial' || $this->kind === '' ? [] : ['passbook' => 1])),
            'pickedDoc' => $this->docKind !== '' ? $this->docKind : self::usualPaper($this->kind),
            'minPhotos' => (int) PropertySaleSettings::get('propsale.min_photos', $draft->scope()),
            'fee' => CheckFeeService::price($draft),
            'normalFee' => CheckFeeService::normalPrice($draft),
            'paid' => $sale !== null && CheckFeeService::alreadyPaid($sale),
            'wallet' => app(WalletService::class)->balance(auth()->user()),
            'online' => $fees->onlineAvailable($draft),
            'priceWords' => is_numeric($this->price) ? PropertySale::money((float) $this->price) : null,
            'confirmLink' => $sale?->isAgent() && $sale->owner_confirm_token && (! $sale->ownerConfirmed() || $sale->pending_price !== null) && $sale->status !== 'refused' && ! $sale->isSold() ? PropertySaleService::confirmLink($sale) : null,
        ])->layout('components.layouts.customer', ['title' => $sale ? 'Change your property post' : 'Sell your property']);
    }
}
