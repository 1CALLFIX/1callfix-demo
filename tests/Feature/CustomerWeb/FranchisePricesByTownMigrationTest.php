<?php

namespace Tests\Feature\CustomerWeb;

use App\Models\Setting;
use App\Support\InfoPages\FranchisePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner 2026-12-31: starting prices by town size and a checked earnings example. The live page is saved content, which
 * wins over the new defaults, so a migration swaps it, only where it is still the wording that was live that day.
 */
class FranchisePricesByTownMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_31_100000_franchise_page_prices_by_town.php');
    }

    /** The parts of the live page on 2026-12-31 that this release changes. */
    private function live(): array
    {
        $row = fn ($icon, $name, $orders, $value, $pct, $extra = '') => compact('icon', 'name', 'orders', 'value', 'pct', 'extra');
        $faq = FranchisePage::defaults()['faq'];
        $faq[2]['a'] = 'It depends on the territory or city. We share the investment and fees in writing on your call with our team, before you commit to anything.';

        $c = array_replace(FranchisePage::defaults(), [
            'plans_intro' => 'Run every business in your city, or start with the ones you know best and add more later.',
            'plans' => [
                ['name' => 'All-in-One City Franchise', 'was' => '₹20 Lakhs', 'price' => '₹9.5 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Every business on the app in your city'],
                ['name' => 'Two-Business Franchise', 'was' => '₹10 Lakhs', 'price' => '₹5 Lakhs', 'royalty' => '8%', 'validity' => '3 years', 'text' => 'Choose any 2 businesses'],
                ['name' => 'Add a business later', 'was' => '₹2–3 Lakhs', 'price' => '₹1 Lakh each', 'royalty' => '', 'validity' => '', 'text' => 'Add more businesses whenever you are ready'],
            ],
            'fee_all' => '950000',
            'alone_total' => '₹30–59 Lakhs',
            'rev_intro' => 'Eight ways to earn from one app. Tap a button to see a slower or faster start.',
            'rev_note' => 'An example to help you plan, not a promise of income. Orders, order values and commission are our working assumptions for a mid-size city; your real results depend on demand, partners and your team. The royalty is a percentage of the total income your franchise earns (the commission above), not of order values. Your share and territory are written in your franchise agreement.',
            'streams' => [
                $row('bolt', 'Home services', '100', '1000', '25'),
                $row('sparkles', 'Food delivery', '500', '1000', '10', '15'),
                $row('squares', 'Shopping', '300', '1000', '10', '10'),
                $row('map-pin', 'Local parcel', '200', '50', '30'),
                $row('building', 'Hotel booking', '100', '2000', '15'),
                $row('star', 'Function halls', '10', '50000', '10'),
                $row('clock', 'Property rentals', '8', '10000', '10'),
                $row('chart-bar', 'Events & tickets', '500', '500', '10'),
            ],
            'faq' => $faq,
        ]);
        // Saved before these fields existed.
        unset($c['rev_small_rows'], $c['rev_pack_all'], $c['rev_pack_small']);

        return $c;
    }

    public function test_the_live_page_gets_the_new_prices_and_earnings_and_nothing_else_changes(): void
    {
        $live = $this->live();
        Setting::set(FranchisePage::CONTENT, json_encode($live));
        $this->assertStringContainsString('₹9.5 Lakhs', $this->get('/franchise')->getContent());

        $this->migration()->up();

        $this->assertSame(FranchisePage::defaults(), FranchisePage::raw(), 'the saved page now says exactly what the new page says');
        $html = $this->get('/franchise')->assertOk()->getContent();
        foreach (['From ₹2 Lakhs', 'From ₹5 Lakhs', '₹57,020'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('₹9.5 Lakhs', $html);

        $this->migration()->down();
        $this->assertSame($live, json_decode(Setting::get(FranchisePage::CONTENT), true), 'rolling back brings the old page back');
    }

    public function test_words_the_super_admin_wrote_stay(): void
    {
        $mine = $this->live();
        $mine['plans'][0]['price'] = '₹8 Lakhs';
        $mine['streams'][0]['orders'] = '120';
        $mine['faq'][2]['a'] = 'Ask us.';
        $mine['plans_intro'] = 'My own line';
        Setting::set(FranchisePage::CONTENT, json_encode($mine));

        $this->migration()->up();

        $p = FranchisePage::raw();
        $this->assertSame($mine['plans'], $p['plans']);
        $this->assertSame($mine['streams'], $p['streams']);
        $this->assertSame('Ask us.', $p['faq'][2]['a']);
        $this->assertSame('My own line', $p['plans_intro']);
    }

    public function test_a_page_never_saved_needs_nothing(): void
    {
        $this->migration()->up();
        $this->assertNull(Setting::get(FranchisePage::CONTENT));
    }
}
