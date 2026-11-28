<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner 2026-11-29 security check: http://1callfix.com/login answered on plain http. On the live site every http
 * request now goes to https (301, query kept); local and test runs are untouched.
 */
class ForceHttpsTest extends TestCase
{
    use RefreshDatabase;

    private function live(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://1callfix.com']);
    }

    public function test_http_goes_to_https_on_the_live_site_with_the_query_kept(): void
    {
        $this->live();

        $this->get('http://1callfix.com/login?utm_source=sms')
            ->assertStatus(301)
            ->assertRedirect('https://1callfix.com/login?utm_source=sms');

        $this->get('http://www.1callfix.com/nellore')->assertStatus(301)->assertRedirect('https://www.1callfix.com/nellore');
    }

    public function test_a_form_sent_over_http_is_refused_not_resent(): void
    {
        $this->live();

        $this->post('http://1callfix.com/language/te')->assertForbidden();
    }

    public function test_https_is_served_and_local_http_is_untouched(): void
    {
        $this->live();
        $this->get('https://1callfix.com/login')->assertOk();

        $this->app['env'] = 'local';
        config(['app.url' => 'http://127.0.0.1:8000']);
        $this->get('http://127.0.0.1:8000/login')->assertOk();
    }
}
