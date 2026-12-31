<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Franchise page (owner 2026-12-31): a starting price by town size ("small town from ₹2 lakh, district from ₹5 lakh, the
 * final cost depends on the businesses you choose") instead of the three plans, and a checked earnings example of four
 * businesses, or two as a small start. The live page is saved content, which wins over the new defaults, so this swaps
 * each part ONLY where it is still word for word what was live that day. Anything the Super Admin edited since is left
 * alone. An emptied "fee for ALL" hides the business picker, an emptied total hides the "on your own vs us" line: both
 * need a price for extra businesses, which the owner left open. down() swaps the same parts back.
 */
return new class extends Migration
{
    private const KEY = 'franchise_page.content';

    private const COST_Q = 'How much does a franchise cost?';

    /** key => [live on 2026-12-31, new]. */
    private const SWAP = [
        'plans_intro' => [
            'Run every business in your city, or start with the ones you know best and add more later.',
            'The final cost depends on the businesses you choose. Tell us your town and we send you the full price list on WhatsApp.',
        ],
        'plans' => [
            [
                ['name' => 'All-in-One City Franchise', 'was' => '₹20 Lakhs', 'price' => '₹9.5 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Every business on the app in your city'],
                ['name' => 'Two-Business Franchise', 'was' => '₹10 Lakhs', 'price' => '₹5 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Choose any 2 businesses'],
                ['name' => 'Add a business later', 'was' => '₹2–3 Lakhs', 'price' => '₹1 Lakh each', 'royalty' => '', 'validity' => '', 'text' => 'Add more businesses whenever you are ready'],
            ],
            [
                ['name' => 'Small town', 'was' => '', 'price' => 'From ₹2 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Start with any 2 businesses'],
                ['name' => 'District or district headquarters', 'was' => '', 'price' => 'From ₹5 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Start with any 2 businesses'],
            ],
        ],
        'fee_all' => ['950000', ''],
        'alone_total' => ['₹30–59 Lakhs', ''],
        'rev_intro' => [
            'Eight ways to earn from one app. Tap a button to see a slower or faster start.',
            'An example month in a district. Tap the buttons to compare.',
        ],
        'rev_note' => [
            'An example to help you plan, not a promise of income. Orders, order values and commission are our working assumptions for a mid-size city; your real results depend on demand, partners and your team. The royalty is a percentage of the total income your franchise earns (the commission above), not of order values. Your share and territory are written in your franchise agreement.',
            'An example to help you plan, not a promise of income. Orders, order values and commission are our working assumptions for a district. A small town gets fewer orders and earns less; other businesses can earn less too. The royalty is a percentage of the total income your franchise earns (the commission above), not of order values. Your share is written in your franchise agreement.',
        ],
        'streams' => [
            [
                ['icon' => 'bolt', 'name' => 'Home services', 'orders' => '100', 'value' => '1000', 'pct' => '25', 'extra' => ''],
                ['icon' => 'sparkles', 'name' => 'Food delivery', 'orders' => '500', 'value' => '1000', 'pct' => '10', 'extra' => '15'],
                ['icon' => 'squares', 'name' => 'Shopping', 'orders' => '300', 'value' => '1000', 'pct' => '10', 'extra' => '10'],
                ['icon' => 'map-pin', 'name' => 'Local parcel', 'orders' => '200', 'value' => '50', 'pct' => '30', 'extra' => ''],
                ['icon' => 'building', 'name' => 'Hotel booking', 'orders' => '100', 'value' => '2000', 'pct' => '15', 'extra' => ''],
                ['icon' => 'star', 'name' => 'Function halls', 'orders' => '10', 'value' => '50000', 'pct' => '10', 'extra' => ''],
                ['icon' => 'clock', 'name' => 'Property rentals', 'orders' => '8', 'value' => '10000', 'pct' => '10', 'extra' => ''],
                ['icon' => 'chart-bar', 'name' => 'Events & tickets', 'orders' => '500', 'value' => '500', 'pct' => '10', 'extra' => ''],
            ],
            [
                ['icon' => 'sparkles', 'name' => 'Food delivery', 'orders' => '500', 'value' => '460', 'pct' => '10', 'extra' => '15'],
                ['icon' => 'star', 'name' => 'Function halls', 'orders' => '10', 'value' => '50000', 'pct' => '10', 'extra' => ''],
                ['icon' => 'squares', 'name' => 'Shopping', 'orders' => '300', 'value' => '1000', 'pct' => '10', 'extra' => '10'],
                ['icon' => 'building', 'name' => 'Hotel booking', 'orders' => '100', 'value' => '2000', 'pct' => '15', 'extra' => ''],
            ],
        ],
    ];

    private const COST_A = [
        'It depends on the territory or city. We share the investment and fees in writing on your call with our team, before you commit to anything.',
        'A small town starts from ₹2 lakh, a district or district headquarters from ₹5 lakh. The final cost depends on the businesses you choose. You get the full price in writing before you commit to anything.',
    ];

    public function up(): void
    {
        $this->swap(0, 1);
    }

    public function down(): void
    {
        $this->swap(1, 0);
    }

    private function swap(int $from, int $to): void
    {
        $row = DB::table('settings')->where('scope_type', 'global')->whereNull('scope_id')->where('key', self::KEY)->first();
        $content = $row ? json_decode((string) $row->value, true) : null;
        if (! is_array($content)) {
            return; // never saved: the defaults in the code apply on their own
        }

        foreach (self::SWAP as $key => $words) {
            // == on purpose: the same rows, whatever order their fields were saved in.
            if (array_key_exists($key, $content) && $content[$key] == $words[$from]) {
                $content[$key] = $words[$to];
            }
        }
        foreach (is_array($content['faq'] ?? null) ? $content['faq'] : [] as $i => $f) {
            if (($f['q'] ?? null) === self::COST_Q && ($f['a'] ?? null) === self::COST_A[$from]) {
                $content['faq'][$i]['a'] = self::COST_A[$to];
            }
        }

        DB::table('settings')->where('id', $row->id)->update(['value' => json_encode($content, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        cache()->forget('setting:global::'.self::KEY);
    }
};
