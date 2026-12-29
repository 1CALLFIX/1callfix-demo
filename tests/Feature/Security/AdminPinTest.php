<?php

namespace Tests\Feature\Security;

use App\Livewire\Account\MyAccount;
use App\Livewire\Auth\Login;
use App\Models\User;
use App\Notifications\AdminLoginCodeNotification;
use App\Services\Security\AdminPins;
use App\Services\Security\AdminTwoStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * Owner 2026-12-29: the emailed sign-in code never came on the field, and he does not want a code to generate every
 * time: a 4-digit secret PIN after the password.
 */
class AdminPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.admin_two_step' => true]);
    }

    private function user(string $email = 'owner@1callfix.com', ?string $pin = '7294'): User
    {
        $user = User::create([
            'uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => $email, 'phone' => '98'.fake()->unique()->numerify('########'),
            'role' => 'super_admin', 'status' => 'active', 'password' => Hash::make('right-password'),
        ]);
        if ($pin !== null) {
            AdminPins::set($user, $pin);
        }

        return $user;
    }

    private function breakMail(): void
    {
        Event::listen(\Illuminate\Mail\Events\MessageSending::class, fn () => throw new TransportException('535 5.7.8 Authentication Failed'));
    }

    private function signIn(User $user)
    {
        return Livewire::test(Login::class)->set('email', $user->email)->set('password', 'right-password')->call('submit');
    }

    private function serverCode(User $user): string
    {
        Artisan::call('admin:sign-in-code', ['email' => $user->email]);
        preg_match('/\b(\d{6})\b/', Artisan::output(), $m);

        return $m[1];
    }

    public function test_password_and_pin_sign_in_while_email_is_broken(): void
    {
        $user = $this->user();
        $this->breakMail();

        $page = $this->signIn($user)->assertSet('step', 'code')->assertSet('error', '')->assertSee('Enter your PIN');
        $this->assertFalse(Auth::check(), 'the password alone does not sign in');

        $page->set('code', '7294')->call('verifyCode')->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_pin_without_the_password_does_nothing(): void
    {
        $user = $this->user();
        Livewire::test(Login::class)->set('email', $user->email)->set('password', 'wrong')->call('submit')->assertSet('step', 'password')
            ->set('code', '7294')->call('verifyCode')->assertNoRedirect();
        $this->assertFalse(Auth::check());
    }

    public function test_no_email_goes_out_unless_asked_and_the_emailed_code_still_works(): void
    {
        Notification::fake();
        $user = $this->user();
        $page = $this->signIn($user);
        Notification::assertNothingSent();

        $page->call('resendCode')->assertSee('Enter your sign-in code');
        $code = '';
        Notification::assertSentOnDemand(AdminLoginCodeNotification::class, function ($n) use (&$code) {
            preg_match('/\b(\d{6})\b/', json_encode($n->toMail(new \stdClass)->toArray()).json_encode((array) $n), $m);
            $code = $m[1] ?? '';

            return true;
        });
        $page->set('code', $code)->call('verifyCode')->assertRedirect(route('admin.dashboard'));
    }

    public function test_five_wrong_pins_wait_fifteen_minutes_whatever_is_tried(): void
    {
        $user = $this->user();
        $page = $this->signIn($user);
        for ($i = 0; $i < 5; $i++) {
            $page->set('code', '1111')->call('verifyCode');
        }
        $page->assertSee('Too many wrong PINs');

        Cache::flush();
        $this->signIn($user)->set('code', '7294')->call('verifyCode')->assertNoRedirect();
        $this->assertFalse(Auth::check(), 'a new password step or a cache clear gives no more guesses');

        $this->travel(16)->minutes();
        $this->signIn($user)->set('code', '7294')->call('verifyCode')->assertRedirect(route('admin.dashboard'));
    }

    public function test_ten_wrong_pins_stop_the_pin_until_a_stronger_code_is_used(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 10; $i++) {
            AdminPins::check($user, '1111');
            $this->travel(16)->minutes();
        }
        $this->travel(2)->days();
        $page = $this->signIn($user)->set('code', '7294')->call('verifyCode')->assertNoRedirect()->assertSee('switched off after 10 wrong tries');

        $page->set('code', $this->serverCode($user))->call('verifyCode')->assertRedirect(route('admin.dashboard'));
        $this->assertSame('ok', AdminPins::check($user, '7294'));
    }

    public function test_one_persons_pin_never_opens_another_account(): void
    {
        $this->user();
        $other = $this->user('second@1callfix.com', '8305');
        $this->assertFalse(AdminTwoStep::verify($other, '7294')['ok']);
        $none = $this->user('third@1callfix.com', null);
        $this->assertFalse(AdminTwoStep::verify($none, '7294')['ok']);
    }

    public function test_choosing_a_pin_needs_the_password_and_refuses_easy_ones(): void
    {
        $user = $this->user(pin: null);
        $page = Livewire::actingAs($user)->test(MyAccount::class)->assertSee('Secret PIN');
        $try = fn (string $pin, string $again, string $password) => $page->set('newPin', $pin)->set('newPinConfirmation', $again)->set('pinPassword', $password)->call('savePin');

        foreach (['123', '12a4', '1234', '4321', '0000', '1212', '1990', substr($user->phone, -4), substr($user->phone, 0, 4)] as $bad) {
            $try($bad, $bad, 'right-password')->assertHasErrors('newPin');
        }
        $try('7294', '7295', 'right-password')->assertHasErrors('newPinConfirmation');
        $try('7294', '7294', 'wrong')->assertHasErrors('pinPassword');
        $this->assertFalse(AdminPins::isSet($user));

        $user->forceFill(['phone' => '9800000001'])->save();
        $try('7294', '7294', 'right-password')->assertHasNoErrors()->assertSet('newPin', '');
        $this->assertSame('ok', AdminPins::check($user, '7294'));

        $try('8305', '8305', 'right-password')->assertHasNoErrors();
        $this->assertSame('wrong', AdminPins::check($user, '7294'), 'the old PIN stops working');

        $page->set('pinPassword', 'wrong')->call('removePin')->assertHasErrors('pinPassword');
        $page->set('pinPassword', 'right-password')->call('removePin');
        $this->assertFalse(AdminPins::isSet($user));
    }

    public function test_the_pin_is_not_readable_in_the_database_or_the_activity_log(): void
    {
        $user = $this->user(pin: null);
        $user->forceFill(['phone' => '9800000001'])->save();
        Livewire::actingAs($user)->test(MyAccount::class)->set('newPin', '7294')->set('newPinConfirmation', '7294')->set('pinPassword', 'right-password')->call('savePin')->assertHasNoErrors();

        $stored = DB::table('admin_pins')->value('pin');
        $this->assertNotSame('7294', $stored);
        $this->assertFalse(Hash::check('7294', $stored), 'a copy of the database alone is not enough to test guesses');
        $log = DB::table('activity_log')->get()->toJson();
        $this->assertStringContainsString('Admin PIN set', $log);
        $this->assertStringNotContainsString('"7294"', $log);
    }

    public function test_a_test_login_cannot_choose_a_pin(): void
    {
        $test = $this->user('test.support@1callfix.test', null);
        Livewire::actingAs($test)->test(MyAccount::class)->assertDontSee('Secret PIN')->call('savePin')->assertForbidden();
    }

    public function test_when_email_fails_the_page_says_what_to_do_in_plain_words(): void
    {
        $this->breakMail();
        $this->signIn($this->user(pin: null))->assertSee('could not email the code')->assertSee('4-digit PIN')->assertDontSee('535');
    }
}
