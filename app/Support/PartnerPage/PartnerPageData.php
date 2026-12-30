<?php

namespace App\Support\PartnerPage;

use App\Models\Module;
use App\Services\ModuleActivationService;
use App\Support\PartnerPage\PartnerPageSettings as P;

/**
 * REF 1CF-PARTNER-PAGE-001 — everything the /partners view renders, assembled from the two allowed sources:
 * the module registry (role cards) and the settings store (all text and lists). The view holds no wording.
 */
final class PartnerPageData
{

    /**
     * Role cards from the module registry. `live` is the registry's own answer (ModuleActivationService), read live;
     * a module that is not live is "Opening soon" and its leads go to the waiting list. A role that `hands_off`
     * continues into the one partner sign-up (/provider/register: OTP, documents, admin approval) — the service role
     * once services are live, and the delivery rider role as soon as parcel prices are set somewhere, so riders are
     * signed up BEFORE parcel opens to customers (owner rule 2026-10-25: every partner joins through /partners).
     * Sellers ("Seller or shop") hand off when Super Admin turns on Shop Settings → "Take seller sign-ups", so shops
     * are approved and stocked before Commerce opens to customers.
     *
     * @return list<array{code:string, label:string, blurb:string, module:string, live:bool, hands_off:bool}>
     */
    public static function roles(): array
    {
        $registry = Module::query()->whereIn('code', P::ROLE_ORDER)->get(['code'])->pluck('code')->all();
        // One Rental (owner 2026-11-14): hall owners and vehicle / equipment owners both join Rental; each card follows
        // its own kinds in Rental Settings. With Vehicles and Equipment both off, their card is not shown at all.
        $rentalKinds = ['halls' => [\App\Support\RentalKinds::HALLS], 'homes' => [\App\Support\RentalKinds::PROPERTIES],
            'vehicles' => [\App\Support\RentalKinds::VEHICLES], 'rental' => [\App\Support\RentalKinds::EQUIPMENT]];
        if (in_array('rental', $registry, true)) {
            $registry[] = 'halls';
            $registry[] = 'homes';
            $registry[] = 'vehicles';
        }
        $hidden = P::hiddenModules();
        $wording = P::roleWording();
        $activation = app(ModuleActivationService::class);

        $cards = [];
        foreach (P::ROLE_ORDER as $code) {
            if (! in_array($code, $registry, true) || in_array($code, $hidden, true)) {
                continue;
            }
            $kindsOn = isset($rentalKinds[$code]) && collect($rentalKinds[$code])->contains(fn ($k) => $code === 'rental' ? \App\Support\RentalKinds::on($k) : \App\Support\RentalKinds::onAnywhere($k)); // 'rental' (equipment) has no sign-up of its own yet
            if (isset($rentalKinds[$code]) && ! $kindsOn) {
                continue;
            }
            // Owner 2026-11-07: modules are switched on per city/franchise (Nellore), never for the whole country, so
            // "live" = switched on in at least one place. The country-level check showed Food and Shop as "Opening soon".
            $live = $activation->isActiveAnywhere(isset($rentalKinds[$code]) ? \App\Support\Modules::RENTAL : $code);
            $cards[] = [
                'code' => $code,
                'label' => $wording[$code]['label'],
                'blurb' => $wording[$code]['blurb'],
                'terms' => $wording[$code]['terms'],
                'module' => P::ROLE_MODULE_NAMES[$code] ?? '',
                'live' => $live,
                // Owner 2026-11-13: "Live" always means "Apply now" (never Live + Join the waitlist). Before a module is
                // live, its own early sign-up switch can still open it. Parcel keeps its rider readiness check.
                'hands_off' => ($live && $code !== 'parcel') || ($code === 'parcel' && app(\App\Services\Parcel\ParcelReadiness::class)->recruitingRiders())
                    || ($code === 'commerce' && \App\Support\MarketplaceSettings::recruitingSellers())
                    || ($code === 'food' && \App\Support\FoodSettings::recruitingRestaurants())
                    || ($code === 'hotel' && \App\Support\HotelSettings::recruitingHotels())
                    || ($code === 'events' && \App\Support\EventSettings::recruitingOrganisers())
                    || ($code === 'halls' && \App\Support\HallSettings::recruitingOwners())
                    || ($code === 'homes' && \App\Support\HomeSettings::recruitingOwners())
                    || ($code === 'vehicles' && \App\Support\VehicleListingSettings::recruitingOwners()),
                'enquiry' => false,
            ];
        }

        // Owner 2026-11-07: franchise owners apply through this same form (one way in for every partner). Not a module:
        // the lead is kept as "new" for the HQ team to call; there is no sign-up hand-off. Card and words: Admin → Franchise page.
        if (\App\Support\InfoPages\FranchisePage::accepting()) {
            $f = \App\Support\InfoPages\FranchisePage::content();
            $cards[] = [
                'code' => \App\Support\InfoPages\FranchisePage::ROLE,
                'label' => $f['card_label'] ?: 'Franchise owner',
                'blurb' => $f['card_blurb'],
                'module' => '',
                'live' => false,
                'hands_off' => false,
                'enquiry' => true,
            ];
        }

        return $cards;
    }

    /** @return array<string, mixed> */
    public static function build(): array
    {
        $roles = self::roles();
        // Live answers first (read from the app at render time), then the admin's own questions.
        $faq = array_merge(P::on('show.live_faq') ? PartnerFaq::live($roles) : [], P::faq());
        $faqByTab = [];
        foreach ($faq as $item) {
            $faqByTab[$item['tab']][] = $item;
        }
        $tabs = [];
        foreach (P::FAQ_TABS as $key => $label) {
            if (! empty($faqByTab[$key])) {
                $tabs[$key] = ['label' => $label, 'items' => $faqByTab[$key]];
            }
        }

        $phones = array_map(fn ($line) => ['text' => \App\Support\InfoPages\ContactDetails::pretty($line), 'tel' => preg_replace('/[^0-9+]/', '', $line)], P::lines('support_phones'));

        return [
            'heroTitle' => P::text('hero.title'),
            'heroLines' => P::lines('hero.title'),
            'heroBadge' => P::text('hero.badge'),
            'heroTicks' => P::lines('hero.ticks'),
            'rolesLead' => P::text('roles.lead'),
            'joinLead' => P::text('join.lead'),
            'heroSubtitle' => P::text('hero.subtitle'),
            'heroCta' => P::text('hero.cta_label'),
            'band' => P::on('show.nellore_band') ? P::text('nellore_band.text') : null,
            'roles' => $roles,
            'steps' => P::on('show.steps') ? P::steps() : [],
            'needs' => P::lines('needs'),
            'benefits' => P::on('show.benefits') ? P::benefits() : [],
            'faqTabs' => P::on('show.faq') ? $tabs : [],
            'faqHasLive' => P::on('show.faq') && collect($tabs)->flatMap(fn ($t) => $t['items'])->contains(fn ($i) => ! empty($i['live'])),
            'claims' => collect(P::CLAIM_TEXT)->filter(fn ($text, $key) => P::on($key))->mapWithKeys(fn ($text, $key) => [substr($key, 7) => $text])->all(),
            'commission' => P::commissionLine(),
            'payoutTiming' => P::text('payout_timing'),
            'approvalTime' => P::text('approval_time'),
            'phones' => $phones,
            'footerContact' => P::text('footer_contact'),
            'androidUrl' => P::text('store.android_url'),
            'iosUrl' => P::text('store.ios_url'),
            'consentText' => P::text('form.consent_text'),
            'seoTitle' => P::text('seo.title') ?: 'Partner with us',
            'seoDescription' => P::text('seo.description') ?: P::text('hero.subtitle'),
        ];
    }
}
