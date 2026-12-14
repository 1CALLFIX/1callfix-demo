<?php

namespace Tests\Feature\Security;

use App\Livewire\Account\MyAccount;
use App\Livewire\Auth\Login;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Security\AdminTwoStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * Owner 2026-12-14 (the mail key stopped working and the owner was locked out): Super Admin switches the sign-in code on
 * or off, and the server PC can always print a code, so broken email never locks the admin panel.
 */
class AdminSignInControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.admin_two_step' => true]);
    }

    private function user(string $role = 'super_admin', string $email = 'owner@1callfix.com'): User
    {
        return User::create([
            'uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => $email, 'phone' => '9'.fake()->unique()->numerify('#########'),
            'role' => $role, 'status' => 'active', 'password' => Hash::make('right-password'),
        ]);
    }

    private function signIn(User $user)
    {
        return Livewire::test(Login::class)->set('email', $user->email)->set('password', 'right-password')->call('submit');
    }

    private function breakMail(): void
    {
        Event::listen(\Illuminate\Mail\Events\MessageSending::class, fn () => throw new TransportException('535 5.7.8 Authentication Failed'));
    }

    public function test_the_server_prints_a_code_that_signs_in_when_email_is_broken(): void
    {
        $user = $this->user();
        $this->breakMail();
        $page = $this->signIn($user)->assertSet('step', 'code')->assertSee('could not email the code')->assertDontSee('535')->assertDontSee('We sent a 6-digit code');
        $this->assertFalse(Auth::check());

        $this->travel(31)->seconds();
        $this->assertSame(0, Artisan::call('admin:sign-in-code', ['email' => 'OWNER@1callfix.com']));
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', Artisan::output(), $m));
        $page->set('code', $m[1])->call('verifyCode')->assertRedirect(route('admin.dashboard'));
        $this->assertTrue(Auth::check());
        $this->assertTrue(ActivityLog::where('description', 'like', '%sign-in code printed on the server%')->exists());
        $this->assertFalse(ActivityLog::where('properties', 'like', "%{$m[1]}%")->exists(), 'the code is never logged');
    }

    public function test_the_server_code_works_without_waiting_for_the_resend_time(): void
    {
        Notification::fake();
        $user = $this->user();
        $page = $this->signIn($user);
        $this->assertSame(0, Artisan::call('admin:sign-in-code', ['email' => $user->email]));
        preg_match('/\b(\d{6})\b/', Artisan::output(), $m);
        $page->set('code', $m[1])->call('verifyCode')->assertRedirect(route('admin.dashboard'));
    }

    public function test_the_server_gives_no_code_for_someone_who_is_not_an_active_admin(): void
    {
        $this->user('customer', 'buyer@example.com');
        $this->user('super_admin', 'old@1callfix.com')->update(['status' => 'suspended']);
        foreach (['buyer@example.com', 'old@1callfix.com', 'nobody@example.com'] as $email) {
            $this->assertSame(1, Artisan::call('admin:sign-in-code', ['email' => $email]), $email);
            $this->assertDoesNotMatchRegularExpression('/\b\d{6}\b/', Artisan::output());
        }
    }

    public function test_a_super_admin_switches_the_code_off_and_on_with_their_password(): void
    {
        Notification::fake();
        $user = $this->user();
        $this->actingAs($user);
        AdminTwoStep::markPassed($user);
        $page = Livewire::test(MyAccount::class)->assertSee('Sign-in code');

        $page->set('codePassword', 'wrong')->call('switchSignInCode', false)->assertHasErrors('codePassword');
        $this->assertTrue(AdminTwoStep::enabled());

        $page->set('codePassword', 'right-password')->call('switchSignInCode', false)->assertHasNoErrors()->assertSet('codePassword', '');
        $this->assertFalse(AdminTwoStep::enabled());
        $this->assertTrue(ActivityLog::where('description', 'Setting '.AdminTwoStep::SWITCH.' changed')->where('causer_id', $user->id)->exists());
        $this->get(route('admin.account'))->assertSee('The admin sign-in code is OFF');

        Auth::logout();
        $this->signIn($user)->assertRedirect(route('admin.dashboard'));

        // On again: the person who switched it stays in.
        Livewire::test(MyAccount::class)->set('codePassword', 'right-password')->call('switchSignInCode', true)->assertHasNoErrors();
        $this->assertTrue(AdminTwoStep::enabled());
        $this->get(route('admin.account'))->assertOk()->assertDontSee('The admin sign-in code is OFF');
    }

    public function test_only_a_super_admin_can_switch_it(): void
    {
        $staff = $this->user('customer', 'staff@1callfix.com');
        Livewire::actingAs($staff)->test(MyAccount::class)->assertDontSee('Sign-in code')
            ->set('codePassword', 'right-password')->call('switchSignInCode', false)->assertForbidden();
        $this->assertTrue(AdminTwoStep::enabled());
    }

    public function test_it_is_on_unless_switched_off(): void
    {
        $this->assertTrue(AdminTwoStep::enabled());
        Setting::set(AdminTwoStep::SWITCH, 'anything');
        $this->assertTrue(AdminTwoStep::enabled());
    }

    public function test_the_wait_message_has_whole_seconds(): void
    {
        Notification::fake();
        $user = $this->user();
        $error = $this->signIn($user)->call('resendCode')->get('error');
        $this->assertMatchesRegularExpression('/wait \d+ more second/', $error);
    }
}
