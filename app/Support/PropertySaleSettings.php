<?php

namespace App\Support;

/**
 * Property for sale (owner 2026-12-12): every number a Super Admin can change, on Admin → Property for sale → Settings,
 * following the cascade zone → franchise → city → country → global.
 *
 * Fixed rules (not settings): only people with a verified mobile number post; an agent always carries the Agent badge
 * and needs the owner's yes; the team looks at every post before customers see it, and only a papers check gives the
 * Verified badge (with free posting off, no post shows without that check); papers, survey numbers and the
 * owner's own number are never public; no sale money runs through us; the check fee is a charge, so no coupon, discount
 * or referral balance ever reduces it.
 */
class PropertySaleSettings extends MarketplaceSettings
{
    public const REGISTRY = [
        'propsale.enabled' => [
            'group' => 'Property for sale · Switch', 'label' => 'Property for sale (land, plots, houses, flats)', 'type' => 'switch', 'default' => '0',
            'help' => 'Off by default: turn on zone by zone. Owners and agents post; your team checks the ownership papers before customers see a post. Contact only: no sale money runs through us.',
        ],
        'propsale.free_posting' => [
            'group' => 'Property for sale · Switch', 'label' => 'Free posting without a papers check', 'type' => 'switch', 'default' => '0',
            'help' => 'On: a post is free and goes up after your team looks at it, marked "Papers not checked yet". Who wants the ✓ Verified badge adds the papers and pays the check fee (0 = the badge is free too). Off: every post needs the papers check first. Free posts already up stay until they run out.',
        ],
        'propsale.banned' => [
            'group' => 'Property for sale · Switch', 'label' => 'Words that cannot be in a post', 'type' => 'text', 'default' => null,
            'help' => 'One word or phrase per line. A post whose description or landmark has one of these is refused with a polite message. Empty = none.',
        ],
        // ── the papers check fee: a charge, paid online (Razorpay) or from the wallet; HQ holds the money ──
        'propsale.owner_check_fee' => [
            'group' => 'Property for sale · Papers check fee', 'label' => 'Owner pays for the check', 'type' => 'int', 'unit' => '₹', 'min' => 0, 'max' => 100000,
            'default' => '199', 'help' => 'Paid once per post; sending again after "Needs changes" is free. Not returned when the papers do not match. 0 = the check is free (it still happens).',
        ],
        'propsale.owner_check_normal_fee' => [
            'group' => 'Property for sale · Papers check fee', 'label' => 'Owner: normal price (shown crossed out)', 'type' => 'int', 'unit' => '₹', 'min' => 0, 'max' => 100000,
            'default' => '299', 'help' => 'Only during a real launch offer: shown crossed out next to the price. 0 = no crossed-out price.',
        ],
        'propsale.agent_check_fee' => [
            'group' => 'Property for sale · Papers check fee', 'label' => 'Agent pays for the check', 'type' => 'int', 'unit' => '₹', 'min' => 0, 'max' => 100000,
            'default' => '499', 'help' => 'Agents earn from the sale, and their posts also need the owner\'s yes checked.',
        ],
        'propsale.franchise_share_percent' => [
            'group' => 'Property for sale · Papers check fee', 'label' => 'Franchise share of the check fee', 'type' => 'int', 'unit' => '%', 'min' => 0, 'max' => 100,
            'default' => '50', 'help' => 'Worked out when the fee is paid and shown on the Property for sale queue. HQ holds the money; the franchise never handles it.',
        ],
        // ── limits ──
        'propsale.check_valid_days' => [
            'group' => 'Property for sale · Limits', 'label' => 'A papers check is good for', 'type' => 'int', 'unit' => 'days', 'min' => 30, 'max' => 1095,
            'default' => '365', 'help' => 'Then the post is hidden until the papers are checked again (a new fee).',
        ],
        'propsale.listing_days' => [
            'group' => 'Property for sale · Limits', 'label' => 'A post stays up for', 'type' => 'int', 'unit' => 'days', 'min' => 7, 'max' => 365,
            'default' => '90', 'help' => 'Then it is hidden until the person renews it. Renewing is free while the papers check is good.',
        ],
        'propsale.max_live_owner' => [
            'group' => 'Property for sale · Limits', 'label' => 'Posts an owner can have up at a time', 'type' => 'int', 'unit' => 'posts', 'min' => 1, 'max' => 100,
            'default' => '3', 'help' => 'A real owner rarely sells more. Many "owner" posts from one person is a sign of an agent.',
        ],
        'propsale.max_live_agent' => [
            'group' => 'Property for sale · Limits', 'label' => 'Posts an agent can have up at a time', 'type' => 'int', 'unit' => 'posts', 'min' => 1, 'max' => 500,
            'default' => '25', 'help' => 'Each one is paid for and needs its owner\'s yes.',
        ],
        'propsale.min_price' => [
            'group' => 'Property for sale · Limits', 'label' => 'Lowest price a person can enter', 'type' => 'int', 'unit' => '₹', 'min' => 0, 'max' => 100000000,
            'default' => '50000', 'help' => 'Stops typing mistakes.',
        ],
        'propsale.max_price' => [
            'group' => 'Property for sale · Limits', 'label' => 'Highest price a person can enter', 'type' => 'int', 'unit' => '₹', 'min' => 100000, 'max' => 10000000000,
            'default' => '500000000', 'help' => 'Stops typing mistakes.',
        ],
        'propsale.min_photos' => [
            'group' => 'Property for sale · Limits', 'label' => 'Photos needed (the main photo counts)', 'type' => 'int', 'unit' => 'photos', 'min' => 1, 'max' => 10,
            'default' => '3', 'help' => 'Buyers need to see the place.',
        ],
        'propsale.phone_views_per_day' => [
            'group' => 'Property for sale · Limits', 'label' => 'Numbers a customer can see per day', 'type' => 'int', 'unit' => 'posts', 'min' => 1, 'max' => 100,
            'default' => '10', 'help' => 'Stops agents collecting owners\' numbers.',
        ],
        'propsale.reports_to_hide' => [
            'group' => 'Property for sale · Limits', 'label' => 'Reports that hide a post until the team checks it', 'type' => 'int', 'unit' => 'reports', 'min' => 1, 'max' => 20,
            'default' => '3', 'help' => 'Each person can report a post once.',
        ],
    ];
}
