<?php

namespace Tests\Feature\CustomerWeb;

use App\Models\PlanEntitlement;
use App\Models\Setting;
use App\Support\SiteText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Support\PrimeSilverFixtures;
use Tests\TestCase;

/**
 * Owner 2026-11-29: "on membership we can only see ₹3000 of value but the appliance service ₹500 ... electrical/
 * plumbing/carpenter ₹500 ... and 5 no visiting charges 5x₹199 is also not considered, these should be highlighted".
 * The membership page leads with what the whole plan is worth, every benefit with its value, against the price; the
 * homepage chip uses the same total. The free visits count at the regular visit charge while a launch price is live.
 */
class MembershipValueBannerTest extends TestCase
{
    use PrimeSilverFixtures;
    use RefreshDatabase;

    private function launchPrice(): void
    {
        Setting::set('cancellation.visit_fee_type', 'flat');
        Setting::set('cancellation.visit_fee_value', '149');
        Setting::set('cancellation.visit_fee_regular', '199');
    }

    public function test_the_page_shows_every_benefit_with_its_value_the_total_and_the_saving(): void
    {
        $this->launchPrice();
        $plan = $this->seedPrimeSilver();

        $html = $this->get(route('customer.membership.show', $plan))->assertOk()->getContent();

        // ₹1,500 × 2 + ₹500 + ₹500 + 5 × ₹199 = ₹4,995; ₹4,995 − ₹1,999 = ₹2,996.
        $this->assertStringContainsString('data-membership-value', $html);
        $this->assertStringContainsString('Worth up to ₹4,995', $html, 'The free visits only count when a visit is cancelled, so "up to".');
        $this->assertStringContainsString('You pay only ₹1,999', $html);
        $this->assertStringContainsString('You save ₹2,996', $html);
        $this->assertSame(5, substr_count($html, 'data-value-line'), 'One line per benefit, priority included.');
        $this->assertStringContainsString('5 × ₹199', $html);
        $plain = preg_replace('/<!--.*?-->/s', '', $html); // Livewire's block markers
        $this->assertStringContainsString('2 × Premium AC Jet Pump Service', $plain);
        $this->assertStringContainsString('>5 Free Cancellations', $plain);
        $this->assertStringNotContainsString('5 × 5 Free', $plain, 'Walk-through 2026-11-29: the name already starts with 5.');
        $this->assertStringContainsString('₹149 now, launch offer', $html);
        $this->assertStringContainsString('₹995', $html);
        $this->assertSame(2, substr_count($html, '₹500 value'), 'Appliance and Home Service Credit each show ₹500.');
        $this->assertStringContainsString('₹3,000 value', $html);
        $this->assertStringContainsString('The free-visit value counts when a visit is cancelled and no work is done.', $html);
    }

    public function test_without_a_launch_price_the_free_visits_count_at_the_live_charge(): void
    {
        Setting::set('cancellation.visit_fee_type', 'flat');
        Setting::set('cancellation.visit_fee_value', '199');
        $plan = $this->seedPrimeSilver();

        $html = $this->get(route('customer.membership.show', $plan))->assertOk()->getContent();

        $this->assertStringContainsString('Worth up to ₹4,995', $html);
        $this->assertStringNotContainsString('launch offer', $html);
    }

    public function test_the_homepage_chip_uses_the_same_total(): void
    {
        $this->launchPrice();
        $this->seedPrimeSilver();

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Benefits worth up to ₹4,995', $html);
    }

    public function test_the_banner_is_telugu_for_a_telugu_visitor(): void
    {
        $this->launchPrice();
        $plan = $this->seedPrimeSilver();
        Setting::set(SiteText::TELUGU_ENABLED, '1');

        $html = $this->withCookie(SiteText::COOKIE, 'te')->get(route('customer.membership.show', $plan))->assertOk()->getContent();

        $this->assertStringContainsString('₹4,995 వరకు విలువ', $html);
        $this->assertStringContainsString('మీకు ₹2,996 ఆదా', $html);
    }

    public function test_the_migration_gives_the_live_plan_its_500_values_and_keeps_an_admin_value(): void
    {
        $plan = $this->seedPrimeSilver();
        $appliance = $plan->entitlements->firstWhere('label', 'Appliance General Service');
        $credit = $plan->entitlements->firstWhere('label', 'Home Service Credit');
        // As on live before this release: no value on either; an admin typed ₹399 on the credit.
        DB::table('plan_entitlements')->where('id', $appliance->id)->update(['monetary_value' => null]);
        DB::table('plan_entitlements')->where('id', $credit->id)->update(['monetary_value' => 399]);

        $migration = require database_path('migrations/2026_11_29_100000_prime_silver_service_values.php');
        $migration->up();

        $this->assertSame('500.00', (string) PlanEntitlement::find($appliance->id)->monetary_value);
        $this->assertSame('399.00', (string) PlanEntitlement::find($credit->id)->monetary_value, 'An admin value is kept.');

        $migration->down();
        $this->assertNull(PlanEntitlement::find($appliance->id)->monetary_value);
        $this->assertSame('399.00', (string) PlanEntitlement::find($credit->id)->monetary_value);
    }
}
