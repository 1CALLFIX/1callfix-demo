<div>
    <h1 class="text-xl font-semibold mb-1">Homepage &amp; sign-up</h1>
    <p class="text-sm text-gray-500 mb-4">
        The first screen of the website, how pictures are shown, the "Services you offer" step of partner sign-up, and how
        many tries sign-up allows. Super Admin only; every change is audit-logged.
    </p>

    @if ($flashMessage)
        <div class="rounded px-4 py-2 mb-4 text-sm bg-green-50 text-green-700">{{ $flashMessage }}</div>
    @endif

    @php
        $input = 'w-full border rounded px-3 py-2 text-sm';
        $check = 'flex items-start gap-2 text-sm';
    @endphp

    <form wire:submit="save" class="space-y-6">
        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Homepage opener</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium mb-1" for="sc-headline">Headline</label>
                    <input id="sc-headline" type="text" maxlength="120" wire:model="headline" class="{{ $input }}">
                    @error('headline') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <label class="{{ $check }}"><input type="checkbox" wire:model="showHeadline" class="mt-0.5"> <span>Show the headline above the category icons</span></label>
                <label class="{{ $check }}"><input type="checkbox" wire:model="categoriesFirst" class="mt-0.5"> <span>Category icons first (above the top banner)@if (\App\Support\HomeLayout::hasSavedOrder()) <em class="text-gray-500">— not used: the order is set on <a href="{{ route('admin.home-sections') }}" class="text-blue-700 underline">Homepage sections</a></em>@endif</span></label>
                <label class="{{ $check }} md:col-span-2"><input type="checkbox" wire:model="showPhotoTiles" class="mt-0.5">
                    <span>Show photo tiles beside the icons (from Home Spotlight). Off keeps the first screen to the icons only.</span></label>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-limit">How many categories to show (4–40)</label>
                    <input id="sc-limit" type="number" min="4" max="40" wire:model="categoryLimit" class="{{ $input }}">
                    @error('categoryLimit') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-sm font-medium mb-1" for="sc-colm">Icons per row, phone</label>
                        <select id="sc-colm" wire:model="columnsMobile" class="{{ $input }}">
                            @foreach (range(3, 6) as $n) <option value="{{ $n }}">{{ $n }}</option> @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1" for="sc-cold">Icons per row, computer</label>
                        <select id="sc-cold" wire:model="columnsDesktop" class="{{ $input }}">
                            @foreach (range(4, 12) as $n) <option value="{{ $n }}">{{ $n }}</option> @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1" for="sc-isize">Icon size</label>
                        <select id="sc-isize" wire:model="iconSize" class="{{ $input }}">
                            <option value="small">Small</option>
                            <option value="medium">Medium</option>
                            <option value="large">Large</option>
                        </select>
                    </div>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-3">Category order and icons come from Catalogue → Categories (sort order and image). With 6 per row on a phone, Small icons fit best.</p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-1">🖼️ Homepage top banners: size</h2>
            <p class="text-xs text-gray-500 mb-3">A banner keeps its own shape, so fewer banners side by side means bigger, taller banners. Tap a size, then Save.</p>
            <div class="space-y-4">
                <div>
                    <p class="text-sm font-medium mb-2">💻 On computers and tablets</p>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Banner size on computers and tablets">
                        @foreach (\App\Support\SiteControls::BANNER_SIZES_COMPUTER as $key => [$label])
                            <label class="cursor-pointer">
                                <input type="radio" wire:model.live="bannerSizeComputer" value="{{ $key }}" class="sr-only peer" data-testid="banner-size-computer-{{ $key }}">
                                <span class="inline-flex min-h-[44px] items-center rounded-full border-2 px-4 text-sm font-semibold border-gray-200 bg-white text-gray-700 peer-checked:border-blue-600 peer-checked:bg-blue-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-blue-400">{{ $label }}@if ($key === 'two_peek') <span class="ml-1 font-normal opacity-80">(until now)</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <p class="text-sm font-medium mb-2">📱 On phones</p>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Banner size on phones">
                        @foreach (\App\Support\SiteControls::BANNER_SIZES_PHONE as $key => [$label])
                            <label class="cursor-pointer">
                                <input type="radio" wire:model.live="bannerSizePhone" value="{{ $key }}" class="sr-only peer" data-testid="banner-size-phone-{{ $key }}">
                                <span class="inline-flex min-h-[44px] items-center rounded-full border-2 px-4 text-sm font-semibold border-gray-200 bg-white text-gray-700 peer-checked:border-emerald-600 peer-checked:bg-emerald-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-400">{{ $label }}@if ($key === 'peek') <span class="ml-1 font-normal opacity-80">(until now)</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <p class="text-xs text-gray-500">The banners are 3 times as wide as they are tall, so on a phone a full-width banner is still a strip. For taller banners on phones, upload taller pictures (for example 1600 × 800) in Banners.</p>
            </div>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Pictures</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-fit">How pictures fit their box</label>
                    <select id="sc-fit" wire:model="imageFit" class="{{ $input }}">
                        <option value="contain">Whole picture — never cropped or zoomed</option>
                        <option value="cover">Fill the box — edges may be cut</option>
                    </select>
                </div>
                <div class="space-y-2 pt-1">
                    <label class="{{ $check }}"><input type="checkbox" wire:model="imageBorder" class="mt-0.5"> <span>Thin border around pictures</span></label>
                    <label class="{{ $check }}"><input type="checkbox" wire:model="imageGloss" class="mt-0.5"> <span>Glossy finish (soft highlight and slightly richer colour, no blur)</span></label>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-3">Applies to category icons, service cards, banners and the photo tiles. The best size for each picture is shown under its upload.</p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-1">Module colours</h2>
            <p class="text-xs text-gray-500 mb-3">Each business has its own colour: the strip under the header on its pages, its card on the homepage and its small buttons. 1CallFix blue stays on the main buttons.</p>
            <div class="grid gap-4 sm:grid-cols-2 md:grid-cols-4">
                @foreach (['services' => 'Services', 'food' => 'Food', 'shop' => 'Shop', 'fresh' => 'Fresh', 'parcel' => 'Parcel', 'hotels' => 'Hotels', 'events' => 'Events', 'rentals' => 'Rentals', 'secondhand' => 'Second-hand', 'propsale' => 'Property for sale'] as $m => $label)
                    <div>
                        <label class="block text-sm font-medium mb-1" for="sc-mod-{{ $m }}">{{ $label }}</label>
                        <div class="flex items-center gap-2">
                            <input type="color" id="sc-mod-{{ $m }}" wire:model.live="moduleColours.{{ $m }}" class="h-10 w-14 cursor-pointer rounded border border-gray-300 bg-white p-1">
                            <input type="text" wire:model.live="moduleColours.{{ $m }}" maxlength="7" aria-label="{{ $label }} colour code" class="{{ $input }} font-mono uppercase">
                        </div>
                        @error('moduleColours.'.$m)<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500 mt-3">Defaults: Services #2563EB, Food #E23744, Shop #16A34A, Parcel #7C3AED.</p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-1">Membership box on the homepage</h2>
            <p class="text-xs text-gray-500 mb-3">Each active membership plan shows as a card with its benefits, from Admin → Plans (name, price, benefits, quantity, value). Its words are in Website text → Homepage; on/off and position in Homepage sections.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-mem-benefits">Benefits to list on each card</label>
                    <input type="number" id="sc-mem-benefits" min="0" max="10" wire:model="membershipBenefits" class="{{ $input }} w-28">
                    <p class="text-xs text-gray-500 mt-1">The rest show as "+ 2 more". 0 = no list.</p>
                    @error('membershipBenefits')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" wire:model="membershipShowWorth" class="mt-1 rounded border-gray-300">
                    <span><span class="font-medium">Show "Benefits worth ₹…"</span><br><span class="text-xs text-gray-500">The total of each benefit's value × quantity, shown only when it is more than the plan's price.</span></span>
                </label>
            </div>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-1">Parcel card</h2>
            <p class="text-xs text-gray-500 mb-3">Shown only where Parcel is switched on (Admin → Modules). The price is the area's base fare from Parcel Settings.</p>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-ppos">Where the card sits</label>
                    <select id="sc-ppos" wire:model="parcelPosition" class="{{ $input }}">
                        <option value="top">Top — above the category icons</option>
                        <option value="after_categories">After the category icons</option>
                        <option value="after_banner">After the top banner</option>
                    </select>
                    @if (\App\Support\HomeLayout::hasSavedOrder())
                        <p class="text-xs text-gray-500 mt-1">Not used: the order is set on <a href="{{ route('admin.home-sections') }}" class="text-blue-700 underline">Homepage sections</a>.</p>
                    @endif
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-pcol">Card colour</label>
                    <select id="sc-pcol" wire:model="parcelColour" class="{{ $input }}">
                        <option value="blue">Blue</option>
                        <option value="amber">Yellow</option>
                        <option value="emerald">Green</option>
                        <option value="slate">Dark</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-ptitle">Title (also the icon's name)</label>
                    <input id="sc-ptitle" type="text" maxlength="40" wire:model="parcelTitle" class="{{ $input }}">
                    @error('parcelTitle') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-psub">Subtitle</label>
                    <input id="sc-psub" type="text" maxlength="80" wire:model="parcelSubtitle" class="{{ $input }}">
                    @error('parcelSubtitle') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium mb-1" for="sc-pchips">Chips on the card (separate with commas)</label>
                    <input id="sc-pchips" type="text" maxlength="160" wire:model="parcelChips" class="{{ $input }}">
                    @error('parcelChips') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-psend">Send button</label>
                    <input id="sc-psend" type="text" maxlength="30" wire:model="parcelSendLabel" class="{{ $input }}">
                    @error('parcelSendLabel') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-ptrack">Track button</label>
                    <input id="sc-ptrack" type="text" maxlength="30" wire:model="parcelTrackLabel" class="{{ $input }}">
                    @error('parcelTrackLabel') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-pbadge">Label on the Parcel icon</label>
                    <input id="sc-pbadge" type="text" maxlength="10" wire:model="parcelBadgeText" class="{{ $input }}">
                    @error('parcelBadgeText') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-2 pt-1">
                    <label class="{{ $check }}"><input type="checkbox" wire:model="parcelGridTile" class="mt-0.5"> <span>Show a Parcel icon as the first category icon</span></label>
                    <label class="{{ $check }}"><input type="checkbox" wire:model="parcelNewBadge" class="mt-0.5"> <span>Show the label on the Parcel icon</span></label>
                    <label class="{{ $check }}"><input type="checkbox" wire:model="parcelShowChips" class="mt-0.5"> <span>Show the chips</span></label>
                    <label class="{{ $check }}"><input type="checkbox" wire:model="parcelShowPrice" class="mt-0.5"> <span>Show "from ₹…" on the card</span></label>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-phead">/parcel page heading</label>
                    <input id="sc-phead" type="text" maxlength="60" wire:model="parcelPageHeading" class="{{ $input }}">
                    @error('parcelPageHeading') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-pintro">/parcel page line under the heading</label>
                    <input id="sc-pintro" type="text" maxlength="200" wire:model="parcelPageIntro" class="{{ $input }}">
                    @error('parcelPageIntro') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                @foreach ([['image', 'Card picture', 'parcelImageFile', $parcelImageUrl, $parcelImageUploaded], ['icon', 'Parcel icon', 'parcelIconFile', $parcelIconUrl, $parcelIconUploaded]] as [$which, $label, $field, $url, $uploaded])
                    <div>
                        <p class="block text-sm font-medium mb-1">{{ $label }}</p>
                        <div class="flex items-center gap-3">
                            <img src="{{ $url }}" alt="" class="h-14 w-20 rounded border bg-blue-50 object-contain">
                            <div class="space-y-1">
                                <input type="file" accept="image/png,image/jpeg,image/webp" wire:model="{{ $field }}" class="text-xs">
                                <x-ui.image-size :use="$which === 'image' ? 'parcel_picture' : 'parcel_icon'" />
                                @if ($uploaded)
                                    <button type="button" wire:click="resetParcelPicture('{{ $which }}')" class="text-xs text-red-600 underline">Use the built-in one</button>
                                @else
                                    <p class="text-xs text-gray-400">Built-in drawing in use.</p>
                                @endif
                            </div>
                        </div>
                        @error($field) <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500 mt-3">PNG, JPEG or WebP, up to 2 MB, saved with the Save button. A transparent background looks best: about 800×550 px for the card picture, 400×400 px for the icon.</p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Partner sign-up: "Services you offer"</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-svc">Step</label>
                    <select id="sc-svc" wire:model="servicesStep" class="{{ $input }}">
                        <option value="required">Required — at least one service must be ticked</option>
                        <option value="optional">Optional — the applicant may skip it</option>
                        <option value="hidden">Hidden — admins assign services after review</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-svcmax">Most services one applicant may tick (0 = no limit)</label>
                    <input id="sc-svcmax" type="number" min="0" max="50" wire:model="servicesMax" class="{{ $input }}">
                    @error('servicesMax') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-3">The ticked categories become the provider's assigned categories — the same list job offers are matched on, editable later on the provider's page.</p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Partner sign-up: join in 2 minutes</h2>
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" wire:model="askPassword" class="mt-0.5">
                <span><span class="font-medium">Ask for a password at sign-up</span><br>
                    <span class="text-xs text-gray-500">Off (recommended): partners sign in with a code sent to their mobile and can set a password later.</span></span>
            </label>
            <p class="mt-4 text-sm font-medium">Documents on the sign-up page</p>
            <p class="text-xs text-gray-500">Ticked: documents must be uploaded to apply. Not ticked (recommended): the partner joins first and uploads them from their portal; approval still needs every required document.</p>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                @foreach (\App\Support\SiteControls::SIGNUP_ROLE_NAMES as $role => $roleName)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="docsAtSignup.{{ $role }}"> {{ $roleName }}</label>
                @endforeach
            </div>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Sign-up attempt limits</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-pf">/partners form: tries per mobile</label>
                    <input id="sc-pf" type="number" min="1" max="100" wire:model="partnerFormPerMobile" class="{{ $input }}">
                    @error('partnerFormPerMobile') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-pfw">…within (minutes)</label>
                    <input id="sc-pfw" type="number" min="1" max="1440" wire:model="partnerFormWindowMinutes" class="{{ $input }}">
                    @error('partnerFormWindowMinutes') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="hidden md:block"></div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-otp">Sign-up: code requests per mobile</label>
                    <input id="sc-otp" type="number" min="1" max="50" wire:model="otpPerMobile" class="{{ $input }}">
                    @error('otpPerMobile') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-sub">Sign-up: submit tries per mobile</label>
                    <input id="sc-sub" type="number" min="1" max="100" wire:model="submitPerMobile" class="{{ $input }}">
                    @error('submitPerMobile') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-win">…within (minutes)</label>
                    <input id="sc-win" type="number" min="1" max="1440" wire:model="windowMinutes" class="{{ $input }}">
                    @error('windowMinutes') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-3">
                Going back and forth between /partners and sign-up in the same browser is never counted as a new try.
                These limits only slow down someone hammering the forms. Firebase's own SMS limit ("too many attempts from this device") is set by Google and is not changed here.
            </p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Partner review</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-ramber">Wait turns amber after (hours)</label>
                    <input id="sc-ramber" type="number" min="1" max="720" wire:model="reviewAmberHours" class="{{ $input }}">
                    @error('reviewAmberHours') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-rred">Overdue (red) after (hours)</label>
                    <input id="sc-rred" type="number" min="1" max="720" wire:model="reviewRedHours" class="{{ $input }}">
                    @error('reviewRedHours') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-3">
                Counted from the partner's oldest document still waiting. Overdue partners get a red row and a pulsing "Overdue" badge on Admin → Partners and Providers,
                a red count on the Needs review tab, and a red dot on Partners in the menu. Each franchise sees only its own partners.
            </p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Become a partner button</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="headerPartnerButton"> Show it in the website header
                </label>
                <div>
                    <label class="block text-sm font-medium mb-1" for="sc-hplabel">Button text</label>
                    <input id="sc-hplabel" type="text" maxlength="30" wire:model="headerPartnerLabel" class="{{ $input }}">
                    @error('headerPartnerLabel') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-3">
                Opens the partner page. Anyone can join from it — a customer who is already signed in too, with the same mobile and account.
                One account can hold several partner roles (for example a service partner who also delivers parcels). Shown in the menu on phones.
            </p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Online payment: time to pay</h2>
            <div class="max-w-xs">
                <label class="block text-sm font-medium mb-1" for="sc-unpaid">Minutes a customer has to finish an online payment</label>
                <input id="sc-unpaid" type="number" min="5" max="120" wire:model="unpaidAttemptMinutes" class="{{ $input }}">
                @error('unpaidAttemptMinutes') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <p class="text-xs text-gray-500 mt-3">
                No payment, no booking: an online service booking becomes a booking only when the payment arrives. Until then nobody sees it
                as a booking and no professional is sent. If it is not paid in these minutes it ends quietly (the customer can book again);
                money that still arrives later is refunded automatically. Admin → Bookings → "Payment attempts" lists them for support calls.
            </p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Website header: account menu and Book Now</h2>
            <div class="grid gap-3">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="headerMenuHover"> Open the account menu when the mouse rests on it (computers; phones always tap)
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="headerBookButton"> Show the blue "Book Now" button in the header
                </label>
            </div>
            <p class="text-xs text-gray-500 mt-3">
                "Book Now" only means services, and the app now has shop, food, hotels, rentals and more, so it is off by default. When on, it opens the services list.
                Its words are in Website text → Header ("Blue button").
            </p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">Voice search</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="voiceSearch"> Show a 🎤 mic button in the website search box
            </label>
            <p class="text-xs text-gray-500 mt-3">
                Customers tap the mic and say what they need ("AC repair", "plumber"); the words go into the search box. Shown only on browsers
                that can listen (Chrome on Android and computers); elsewhere the box looks as before. Free, uses the browser's own speech recognition.
                Its words are in Website text → Header ("Search box: mic…").
            </p>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-sm font-semibold mb-3">"Get the app" strip on phones</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="appBanner"> Show a small strip at the top of the website on phones
            </label>
            <div class="mt-3 max-w-xs">
                <label class="block text-sm font-medium mb-1" for="sc-app-banner-days">After the customer closes it, hide it for (days)</label>
                <input id="sc-app-banner-days" type="number" min="1" max="90" wire:model="appBannerDays" class="w-full border rounded px-3 py-2 text-sm">
                @error('appBannerDays') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <p class="text-xs text-gray-500 mt-3">
                Android phones: "Get the app" opens the 1CallFix app on the Play Store. iPhones (no iOS app): it shows how to add 1CallFix to the
                Home Screen (Share → Add to Home Screen). Never shown on computers, inside the app, or once the website is installed on the phone.
                Its words are in Website text → "Get the app strip".
            </p>
        </x-ui.card>

        <x-ui.button type="submit">Save</x-ui.button>
    </form>
</div>
