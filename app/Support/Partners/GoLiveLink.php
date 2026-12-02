<?php

namespace App\Support\Partners;

use App\Models\Setting;
use App\Support\ProviderContactMessage;

/**
 * The one link a partner needs to upload their documents (owner 2026-12-02): it signs them in with their mobile
 * number (a code, no password) and lands on "Go live". Sent by WhatsApp from admin (Stores, Providers), by the field
 * associate after an assisted sign-up, and in the welcome message.
 */
final class GoLiveLink
{
    public static function url(): string
    {
        return route('customer.login', ['intended' => '/partner/join']);
    }

    /** "Your shop "Sri Balaji Stores" is signed up on 1CallFix. To go live, ...". $place: shop, restaurant, hotel, business. */
    public static function message(?string $businessName = null, string $place = 'business'): string
    {
        $platform = Setting::get('branding.platform_name', '1CallFix');
        $intro = $businessName ? "Your {$place} \"{$businessName}\" is signed up on {$platform}." : "You are signed up on {$platform}.";

        return $intro.' To go live, sign in with your mobile number (we send you a code) and upload your documents: '.self::url();
    }

    /** wa.me click-to-chat with the message typed, or null when the number cannot get WhatsApp. */
    public static function whatsappUrl(?string $phone, ?string $businessName = null, string $place = 'business'): ?string
    {
        return ProviderContactMessage::whatsappUrl($phone, self::message($businessName, $place));
    }
}
