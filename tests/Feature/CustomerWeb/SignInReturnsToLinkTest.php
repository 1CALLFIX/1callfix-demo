<?php

namespace Tests\Feature\CustomerWeb;

use App\Livewire\Customer\Auth\Login;
use App\Models\User;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Owner walk-through 2026-12-14: a signed-out person who opens a private link lands on it after signing in, not on the home page. */
class SignInReturnsToLinkTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    private function customer(): User
    {
        $user = $this->person('Lakshmi', '9000011111');
        $user->update(['password' => Hash::make('right-password')]);

        return $user;
    }

    private function signIn(User $user)
    {
        return Livewire::test(Login::class)->set('identifier', $user->phone)->set('password', 'right-password')->call('login');
    }

    public function test_the_property_owner_lands_on_the_agents_question(): void
    {
        $this->openPropertySale();
        $owner = $this->customer();
        $link = PropertySaleService::confirmLink($this->sale(null, ['posted_by' => 'agent', 'owner_confirmed_at' => null]));
        $this->get($link)->assertRedirect(route('customer.login'));
        $this->get(route('customer.login'))->assertOk()->assertSee('data-testid="login-property-owner"', false);

        $this->signIn($owner)->assertRedirect(parse_url($link, PHP_URL_PATH));
        $this->assertNull(session('url.intended'), 'used once');
    }

    public function test_the_property_line_shows_only_for_that_link(): void
    {
        $this->get('/account/sell-property')->assertRedirect(route('customer.login'));
        $this->get(route('customer.login'))->assertDontSee('data-testid="login-property-owner"', false);
        $this->signIn($this->customer())->assertRedirect('/account/sell-property');
    }

    public function test_staff_and_partner_pages_and_other_sites_are_never_followed(): void
    {
        $user = $this->customer();
        foreach (['/admin/dashboard', '/provider/jobs', '/seller', '/rider', 'https://evil.example/x'] as $url) {
            session(['url.intended' => str_starts_with($url, 'http') ? $url : url($url)]);
            $this->signIn($user)->assertRedirect(route('customer.home'));
            Auth::logout();
        }
    }
}
