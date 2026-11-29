<?php

namespace Tests\Feature\Security;

use App\Livewire\Auth\Login;
use App\Models\User;
use App\Notifications\AdminLoginCodeNotification;
use App\Notifications\Channels\SmsChannel;
use App\Services\Security\AdminTwoStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner 2026-11-29 security check, then "Login otp same code on mobile & email": the admin panel needs the right
 * password AND a one-time code sent to the admin's email and mobile (one code). Without the code nobody gets in.
 */
class AdminTwoStepTest extends TestCase
{
    use RefreshDatabase;

    private ?string $lastCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.admin_two_step' => true]);
        Notification::fake();
    }

    private function admin(string $email = 'owner@1callfix.com', string $phone = '9876543210'): User
    {
        return User::create([
            'uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => $email, 'phone' => $phone,
            'role' => 'super_admin', 'status' => 'active', 'password' => Hash::make('right-password'),
        ]);
    }

    /** The code in the last notification, and where it went. */
    private function sent(): array
    {
        $got = null;
        Notification::assertSentOnDemand(AdminLoginCodeNotification::class, function ($n, $channels, AnonymousNotifiable $to) use (&$got) {
            $got = ['code' => $n->code, 'channels' => $channels, 'mail' => (array) ($to->routes['mail'] ?? []), 'sms' => $to->routes['sms'] ?? null];

            return true;
        });

        return $got;
    }

    private function passwordStep(User $user)
    {
        return Livewire::test(Login::class)->set('email', $user->email)->set('password', 'right-password')->call('submit');
    }

    public function test_the_right_password_alone_does_not_sign_an_admin_in(): void
    {
        $user = $this->admin();

        $this->passwordStep($user)->assertSet('step', 'code')->assertSee('o***@1callfix.com')->assertSeeHtml('data-testid="admin-code-step"');
        $this->assertFalse(Auth::check(), 'not signed in before the code');

        $sent = $this->sent();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $sent['code']);
        $this->assertSame(['owner@1callfix.com'], $sent['mail']);
    }

    public function test_the_right_code_signs_in_and_opens_the_panel(): void
    {
        $user = $this->admin();
        $c = $this->passwordStep($user);

        $c->set('code', $this->sent()['code'])->call('verifyCode')->assertRedirect(route('admin.dashboard'));
        $this->assertTrue(Auth::check());
        $this->assertTrue(AdminTwoStep::passed($user));
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_a_wrong_code_does_not_sign_in_and_five_wrong_codes_start_over(): void
    {
        $user = $this->admin();
        $c = $this->passwordStep($user);
        $right = $this->sent()['code'];
        $wrong = $right === '111111' ? '222222' : '111111';

        $c->set('code', $wrong)->call('verifyCode')->assertSet('step', 'code')->assertSee('That code is not right');
        $this->assertFalse(Auth::check());

        for ($i = 0; $i < 4; $i++) {
            $c->set('code', $wrong)->call('verifyCode');
        }
        $c->assertSet('step', 'password')->assertSee('Too many wrong codes');
        // Even the right code is no good now: the old code is locked.
        $this->assertFalse(AdminTwoStep::verify($user, $right)['ok']);
    }

    public function test_one_code_goes_to_email_and_mobile_once_sms_is_live(): void
    {
        config(['services.sms.driver' => 'msg91']);
        $user = $this->admin();
        $this->passwordStep($user)->assertSee('3210');

        $sent = $this->sent();
        $this->assertSame(['mail', SmsChannel::class], $sent['channels'], 'one notification, one code, both channels');
        $this->assertSame('9876543210', $sent['sms']);
        $this->assertSame(['owner@1callfix.com'], $sent['mail']);
    }

    public function test_the_code_is_never_written_to_the_log_while_sms_is_not_set_up(): void
    {
        config(['services.sms.driver' => 'log']);
        $this->passwordStep($this->admin());

        $this->assertSame(['mail'], $this->sent()['channels'], 'the log SMS driver would print the code into laravel.log');
    }

    public function test_signed_in_elsewhere_still_needs_the_code_for_the_admin_panel(): void
    {
        $user = $this->admin();

        // Signed in through the customer pages (shared accounts): the panel sends them to the code step first.
        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        Livewire::actingAs($user)->test(Login::class)->assertSet('step', 'code');
        $this->assertNotNull($this->sent()['code']);
    }

    public function test_a_test_login_gets_its_code_at_the_super_admins_email(): void
    {
        $this->admin('owner@1callfix.com');
        $test = User::create([
            'uuid' => (string) Str::uuid(), 'name' => 'Test support', 'email' => 'test.support@1callfix.test', 'phone' => '9000000001',
            'role' => 'super_admin', 'status' => 'active', 'password' => Hash::make('right-password'),
        ]);

        $this->passwordStep($test)->assertSet('step', 'code');
        $sent = $this->sent();
        $this->assertSame(['owner@1callfix.com'], $sent['mail']);
        $this->assertNull($sent['sms']);
    }

    public function test_the_break_glass_switch_signs_in_with_the_password_alone(): void
    {
        config(['auth.admin_two_step' => false]);
        $user = $this->admin();

        $this->passwordStep($user)->assertRedirect(route('admin.dashboard'));
        Notification::assertNothingSent();
        $this->get(route('admin.dashboard'))->assertOk();
    }
}
