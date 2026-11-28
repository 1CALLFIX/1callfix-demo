<?php

namespace Tests\Feature\CustomerWeb;

use App\Models\Setting;
use App\Support\SiteText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Support\LiveCity;
use Tests\TestCase;

/**
 * Telugu Batch 1 (owner 2026-11-29: "many pages are not converting to telugu and only a few pages are converting"):
 * the fixed words on the services list, offers, How it works, Help and Sign in pages are Telugu for a Telugu visitor.
 * The footer stays English (owner: "Footer stays same").
 */
class TeluguBatchOneTest extends TestCase
{
    use RefreshDatabase;
    use LiveCity;

    private function telugu()
    {
        Setting::set(SiteText::TELUGU_ENABLED, '1');

        return $this->withCookie(SiteText::COOKIE, 'te');
    }

    public function test_the_services_and_offers_pages_are_telugu(): void
    {
        $this->liveCity('Nellore', withProvider: true);

        $this->telugu()->get('/services')->assertOk()
            ->assertSee('అన్ని సేవలు')->assertSee('సేవలు వెతకండి')->assertSee('అన్ని వర్గాలు')
            ->assertSee('ధర: తక్కువ నుండి ఎక్కువ')->assertSee('కొత్తవి ముందు')
            ->assertDontSee('Price: low to high')->assertDontSee('All categories');

        $this->telugu()->get('/offers')->assertOk()->assertSee('ఇప్పుడు ఆఫర్లు')->assertSee('ప్రస్తుతం ఆఫర్లు ఏవీ లేవు');
    }

    public function test_how_it_works_help_and_sign_in_are_telugu(): void
    {
        $this->telugu()->get('/how-it-works')->assertOk()
            ->assertSee('మీకు ఏం కావాలో చెప్పండి')->assertSee('మీ వన్-టైమ్ కోడ్‌ల గురించి')->assertDontSee('Tell us what you need');

        $this->telugu()->get('/help')->assertOk()->assertSee('సహాయ కేంద్రం')->assertSee('ఇంకా సహాయం కావాలా?');

        $this->telugu()->get('/login')->assertOk()
            ->assertSee('మొబైల్ నంబర్ లేదా ఇమెయిల్')->assertSee('పాస్‌వర్డ్ మర్చిపోయారా?')->assertSee('Google తో కొనసాగండి')
            ->assertDontSee('Forgot password?');
    }

    public function test_english_is_unchanged_and_the_footer_stays_english_in_telugu(): void
    {
        $this->get('/how-it-works')->assertOk()->assertSee('Tell us what you need')->assertSee('About your one-time codes');
        $this->get('/login')->assertOk()->assertSee('Forgot password?')->assertSee('Continue with Google');

        // Owner 2026-11-29: "Footer stays same".
        $this->telugu()->get('/help')->assertOk()->assertSee('Company')->assertSee('Join as a Partner');
    }

    public function test_every_batch_one_word_has_its_telugu(): void
    {
        foreach (SiteText::TEXTS as $key => [$group, , $en, $te]) {
            if (in_array($group, ['ui', 'how', 'help'], true)) {
                $this->assertNotSame('', trim($te), "{$key} has no Telugu");
                $this->assertNotSame($en, $te, "{$key} Telugu is still English");
            }
        }
    }
}
