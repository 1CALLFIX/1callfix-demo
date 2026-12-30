<?php

namespace App\Support\Partners;

use App\Models\Accommodation;
use App\Models\EventOrganiser;
use App\Models\FieldWorker;
use App\Models\Hall;
use App\Models\HouseListing;
use App\Models\Provider;
use App\Models\RentalItem;
use App\Models\Setting;
use App\Models\Store;
use App\Models\VehicleListing;
use App\Notifications\KycNotification;
use App\Notifications\Support\ChannelResolver;
use App\Services\Homes\ListingFeeService;
use App\Services\Partners\IdentityQr;
use App\Support\ProviderContactMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * "Congrats ... has been approved" (owner 2026-12-29), for every kind of partner: the words, the WhatsApp link with them
 * typed (click-to-chat to the registered mobile; no WhatsApp API is connected, so a person taps Send), and the automatic
 * app / email alert for a business. Owner 2026-12-30: everyone gets it, so property, vehicle and posted-item owners too;
 * those and hall owners land where their listing is, everyone else on Go live. The link opens Go live, which lists what to add; it signs the partner in first.
 */
final class ApprovedMessage
{
    /** What it is called, and what the partner adds next. @return array{0: string, 1: string} */
    private static function words(Model $subject): array
    {
        return match (true) {
            $subject instanceof Store => $subject->isRestaurant()
                ? ['restaurant', 'Please add your menu to start the sales.']
                : ['shop', 'Please add your products to start the sales.'],
            $subject instanceof Accommodation => ['hotel', 'Please keep your rooms and prices up to date to start the bookings.'],
            $subject instanceof EventOrganiser => ['event organiser account', 'Please add your events to start the ticket sales.'],
            $subject instanceof Hall => ['function hall', 'Please keep your dates and prices up to date to start the bookings.'],
            $subject instanceof HouseListing => ['property for rent', self::showing($subject)],
            $subject instanceof VehicleListing => ['vehicle for rent', self::showing($subject)],
            $subject instanceof RentalItem => ['post', 'Customers can see it now. Please answer their calls and messages quickly.'],
            $subject instanceof FieldWorker => ['rider account', 'Please go online in the app to start getting deliveries.'],
            default => ['service provider account', 'Please add your services to start getting jobs.'],
        };
    }

    /** A listing with a fee is seen only once that is paid: never say "customers see it" before. */
    private static function showing(HouseListing|VehicleListing $listing): string
    {
        return ListingFeeService::required($listing) && ! ListingFeeService::hasValidPeriod($listing)
            ? 'Please pay the listing fee to show it to customers.'
            : 'Customers can see it now. Please keep the price and dates up to date.';
    }

    /** Where the message leads: a rental owner to their rentals, everyone else to Go live. */
    private static function link(Model $subject): string
    {
        return match (true) {
            $subject instanceof Hall, $subject instanceof HouseListing, $subject instanceof VehicleListing => route('venue.dashboard'),
            $subject instanceof RentalItem => route('customer.rent-items'),
            default => route('partner.join'),
        };
    }

    private static function owner(Model $subject): ?\App\Models\User
    {
        return $subject instanceof Provider || $subject instanceof FieldWorker || $subject instanceof RentalItem ? $subject->user : $subject->provider?->user;
    }

    public static function isApproved(Model $subject): bool
    {
        return match (true) {
            $subject instanceof Provider, $subject instanceof FieldWorker => $subject->kyc_status === 'approved',
            $subject instanceof Hall, $subject instanceof HouseListing, $subject instanceof VehicleListing, $subject instanceof RentalItem => $subject->status === 'approved',
            default => $subject->approval_status === 'approved',
        };
    }

    /**
     * A provider's page is also the page of a shop or hotel owner. Someone who gives services hears about their services;
     * an owner hears about the business, and only once that is approved too (null = nothing to say yet).
     */
    public static function subjectFor(Provider $provider): ?Model
    {
        if (! empty($provider->skills)) {
            return $provider;
        }
        $businesses = collect([Store::class, Accommodation::class, EventOrganiser::class, Hall::class, VehicleListing::class, HouseListing::class])
            ->flatMap(fn ($class) => $class::where('provider_id', $provider->id)->latest('id')->get());

        return $businesses->isNotEmpty()
            ? $businesses->first(fn ($b) => self::isApproved($b))
            : (Provider::whereKey($provider->id)->serviceProfessionals()->exists() ? $provider : null);
    }

    /** A thing given for rent or sold, not a business or a person: the message is about the thing. */
    private static function isListing(Model $subject): bool
    {
        return $subject instanceof HouseListing || $subject instanceof VehicleListing || $subject instanceof RentalItem;
    }

    private static function nameOf(Model $subject): string
    {
        return trim((string) ($subject instanceof Provider || $subject instanceof FieldWorker ? self::owner($subject)?->name : $subject->name));
    }

    /**
     * The heading of the alert says WHAT is approved, by name (owner 2026-12-30: "your property is approved, your laptop
     * is approved, your vehicle is approved for rent"): "Your 2 BHK flat is approved for rent", "Your shop "Flower Bokey"
     * is approved". Listing titles are made as "<thing> for rent in <area>", so the thing is what comes before.
     */
    public static function title(Model $subject): string
    {
        if (self::isListing($subject)) {
            $sale = $subject instanceof RentalItem && $subject->isSale();
            $thing = $subject instanceof RentalItem ? (string) $subject->name : (string) preg_replace('/ for rent( in .*)?$/iu', '', (string) $subject->title);
            // "Flat" was capitalised only because it began the title; a make ("Maruti") keeps its capital.
            $thing = $subject instanceof HouseListing || ($subject instanceof VehicleListing && ! $subject->make && ! $subject->model) ? Str::lcfirst($thing) : $thing;

            return 'Your '.(Str::limit(trim($thing), 60) ?: 'listing').' is approved for '.($sale ? 'sale' : 'rent');
        }
        $name = self::nameOf($subject);

        return 'Your '.self::words($subject)[0].($name !== '' ? ' "'.Str::limit($name, 60).'"' : '').' is approved';
    }

    /** One line, used by the app alert and the email. */
    public static function line(Model $subject): string
    {
        [$what, $next] = self::words($subject);
        if (self::isListing($subject)) {
            return 'Congrats! "'.trim((string) $subject->title).'" has been approved. '.$next;
        }
        $name = self::nameOf($subject);

        return 'Congrats'.($name !== '' ? ' "'.$name.'"' : '').'! Your '.$what.' has been approved. '.$next;
    }

    public static function text(Model $subject): string
    {
        // The QR line comes first: WhatsApp shows the picture of the first link.
        return '🎉 '.self::line($subject).self::identityLine($subject)."\n\nOpen here: ".self::link($subject)
            ."\n\nThanks.\n".Setting::get('branding.platform_name', '1CallFix');
    }

    /** Owner 2026-12-30: their own QR goes with the good news; a person without an approved face photo is asked for it. */
    private static function identityLine(Model $subject): string
    {
        $qr = app(IdentityQr::class);
        if ($url = $qr->link($subject)) {
            return "\n\n🪪 Your ".($qr->verified($subject) ? 'verified ' : '')."1CallFix ID with QR code. Save it and show it to your customers:\n".$url;
        }

        return $qr->needsPhoto($subject) ? "\n\n📷 Add your face photo in the app to get your 1CallFix ID card with QR code." : '';
    }

    /** WhatsApp to the registered mobile with the message typed; null when not approved or the number is unusable. */
    public static function whatsappUrl(Model $subject): ?string
    {
        return self::isApproved($subject)
            ? ProviderContactMessage::whatsappUrl(self::owner($subject)?->phone, self::text($subject))
            : null;
    }

    /** The app / email alert the owner gets by itself when their business is approved. Never blocks the approval. */
    public static function notifyBusiness(Model $business): void
    {
        rescue(fn () => self::owner($business)?->notify(new KycNotification('business_approved',
            ChannelResolver::resolve(array_filter(['franchise_id' => $business->franchise_id])), ['title' => self::title($business), 'line' => self::line($business)] + (($link = self::link($business)) === route('partner.join') ? [] : ['link' => $link]))));
    }
}
