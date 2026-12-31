<?php

namespace Tests\Feature\CustomerWeb;

use App\Livewire\Customer\LocationPicker;
use App\Models\Franchise;
use App\Models\Setting;
use App\Models\Zone;
use App\Support\InfoPages\FranchisePage;
use App\Support\InfoPages\FranchisePageTelugu;
use App\Support\SiteText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Support\LiveCity;
use Tests\TestCase;

/**
 * Owner 2026-11-28 (a franchise enquiry from Bhilwara): the /franchise page shows every business live on the app,
 * Second-hand too ("8 businesses are live but ... its showing 7"); in Telugu its words are Telugu ("franchise page many
 * words are in english only"); and it never opens "Where do you need service?" on its own for a visitor from a city we
 * do not serve.
 */
class FranchisePageTeluguAndBusinessesTest extends TestCase
{
    use RefreshDatabase;
    use LiveCity;

    private function secondHandOn($city): void
    {
        $franchise = Franchise::where('city_id', $city->id)->firstOrFail();
        $zone = Zone::where('franchise_id', $franchise->id)->firstOrFail();
        Setting::set('secondhand.enabled', '1', 'zone', $zone->id);
    }

    private function telugu()
    {
        Setting::set(SiteText::TELUGU_ENABLED, '1');

        return $this->withCookie(SiteText::COOKIE, 'te');
    }

    public function test_second_hand_is_on_the_franchise_page_once_it_is_live(): void
    {
        $city = $this->liveCity('Nellore');
        $without = array_column(FranchisePage::liveBusinesses(), 'slug');
        $this->assertNotContains('secondhand', $without, 'switched off: not shown');

        $this->secondHandOn($city);
        $with = FranchisePage::liveBusinesses();
        $this->assertContains('secondhand', array_column($with, 'slug'));
        $this->assertSame(count($without) + 1, count($with));

        $html = $this->get('/franchise')->assertOk()
            ->assertSeeHtml('data-franchise-business="secondhand"')
            ->assertSee('People near you buy and sell used things')
            ->getContent();
        // The comparison row lists the live businesses, so it never goes out of date.
        $this->assertStringContainsString('Every business live on the app: '.FranchisePage::businessList($with), html_entity_decode($html, ENT_QUOTES));
        $this->assertStringNotContainsString(':businesses', $html);
        $this->assertContains(['value' => (string) count($with), 'label' => 'businesses live on one app'], FranchisePage::liveStats());
    }

    public function test_the_franchise_page_is_in_telugu_for_a_telugu_visitor(): void
    {
        $this->liveCity('Nellore');

        $this->telugu()->get('/franchise')->assertOk()
            ->assertSee('మీ నగరానికి 1CallFix ను తీసుకురండి')
            ->assertSee('ఫ్రాంచైజీ కోసం అప్లై చేయండి')
            ->assertSee('1CallFix ఫ్రాంచైజీ ఎందుకు')
            ->assertSee('జిల్లా లేదా జిల్లా కేంద్రం')
            ->assertSee('₹2 లక్షల నుండి')
            ->assertSee('ఎవరు అప్లై చేయవచ్చు?')
            ->assertDontSee('Bring 1CallFix to your city')
            ->assertDontSee('Why a 1CallFix franchise');

        // English visitors are unchanged.
        $this->withCookie(SiteText::COOKIE, 'en')->get('/franchise')->assertOk()
            ->assertSee('Bring 1CallFix to your city')->assertDontSee('మీ నగరానికి 1CallFix ను తీసుకురండి');
    }

    public function test_the_owners_live_wording_is_in_telugu_and_a_rewritten_line_stays_english(): void
    {
        $saved = FranchisePage::raw();
        $saved['earn_text'] = 'You earn a share of every completed booking and orders in your territory or city. Your share, fees and territory are written in your franchise agreement, and your earnings show live in your own Franchise Earnings report.';
        $saved['hero_subtitle'] = 'A brand new line nobody has translated yet.';
        Setting::set(FranchisePage::CONTENT, json_encode($saved));

        app()->setLocale('te');
        $c = FranchisePage::content();
        $this->assertSame(FranchisePageTelugu::MAP[$saved['earn_text']], $c['earn_text']);
        $this->assertSame('A brand new line nobody has translated yet.', $c['hero_subtitle'], 'never a stale translation');
        $this->assertSame('500000', $c['fee_two'], 'fees are never touched');

        // The admin screen always edits the English words.
        $this->assertSame('Bring 1CallFix to your city', FranchisePage::raw()['hero_title']);
        app()->setLocale('en');
    }

    public function test_every_shipped_franchise_line_has_its_telugu(): void
    {
        $missing = [];
        $defaults = FranchisePage::defaults();
        array_walk_recursive($defaults, function ($v, $k) use (&$missing) {
            if (is_string($v) && preg_match('/[a-z]{2}/', $v) && ! in_array($k, ['icon', 'alone_vs'], true) && ! isset(FranchisePageTelugu::MAP[$v])) {
                $missing[] = $v;
            }
        });

        $this->assertSame([], $missing);
    }

    public function test_no_location_popup_on_its_own_on_the_franchise_and_partner_pages(): void
    {
        $this->liveCity('Nellore');

        $this->get('/franchise')->assertOk()->assertSeeHtml('data-auto-locate=""');
        $this->get('/partners')->assertOk()->assertDontSeeHtml('data-auto-locate', 'the partner page has no location box at all');
        $this->get('/')->assertOk()->assertSeeHtml('data-auto-locate="1"');
        $this->assertSame(['customer.franchise', 'customer.partners'], LocationPicker::NO_AUTO_LOCATE);
    }
}
