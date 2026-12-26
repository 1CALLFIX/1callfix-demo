<?php

namespace Tests\Feature\Deeni;

use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

class DeeniPilotCommandTest extends TestCase
{
    use BookingFixtureHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function category(string $key): ServiceCategory
    {
        return ServiceCategory::where('external_id', $key)->firstOrFail();
    }

    public function test_setup_makes_everything_switched_off_and_keeps_later_edits(): void
    {
        $this->artisan('deeni:pilot', ['action' => 'setup'])->assertSuccessful();
        $this->assertSame(3, Service::count());
        $this->assertSame(0, Service::where('is_active', true)->count() + ServiceCategory::where('is_active', true)->count());
        $this->assertSame(2, Service::where('external_id', 'deeni-pilot-quran-lady')->first()->optionGroups()->count());
        Storage::disk('public')->assertExists($this->category('deeni-pilot')->image);

        $this->category('deeni-pilot')->update(['name' => 'Staff name']);
        $this->artisan('deeni:pilot', ['action' => 'setup', '--khani' => '700'])->assertSuccessful();
        $this->assertSame(3, Service::count());
        $this->assertSame('Staff name', $this->category('deeni-pilot')->name);
        $this->assertSame(700.0, (float) Service::where('external_id', 'deeni-pilot-khani')->value('base_price'));
    }

    public function test_on_shows_only_what_has_a_teacher_and_a_price_and_off_hides_all(): void
    {
        $this->artisan('deeni:pilot', ['action' => 'on'])->assertFailed();
        $this->artisan('deeni:pilot', ['action' => 'setup'])->assertSuccessful();
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $this->makeProviderIn($franchise, $zone)->update(['skills' => [$this->category('deeni-pilot')->id]]);

        $this->artisan('deeni:pilot', ['action' => 'on'])->assertSuccessful();
        // A man teacher only, and khani has no price yet: no lady teacher page, no ₹0 khani.
        $this->assertSame(['deeni-pilot-quran-man'], Service::where('is_active', true)->pluck('external_id')->all());
        $this->assertFalse($this->category('deeni-pilot-lady')->is_active);

        $this->artisan('deeni:pilot', ['action' => 'setup', '--khani' => '500']);
        $this->artisan('deeni:pilot', ['action' => 'on']);
        $this->assertSame(2, Service::where('is_active', true)->count());

        $this->artisan('deeni:pilot', ['action' => 'off'])->assertSuccessful();
        $this->assertSame(0, Service::where('is_active', true)->count());
    }

    public function test_the_test_teachers_sign_in_have_only_their_own_category_and_are_switched_off_by_disable(): void
    {
        [, , $franchise] = $this->makeFranchiseTree();
        $this->artisan('deeni:pilot', ['action' => 'setup']);
        ServiceCategory::query()->update(['is_active' => true]);
        $this->artisan('test-accounts', ['action' => 'create', '--password' => 'a-long-test-pass', '--franchise' => $franchise->id])->assertSuccessful();

        $skills = fn (string $key) => Provider::whereHas('user', fn ($q) => $q->where('email', "test.{$key}@1callfix.test"))->firstOrFail()->skills;
        $this->assertSame([$this->category('deeni-pilot-lady')->id], $skills('ladyteacher'));
        $this->assertSame([$this->category('deeni-pilot')->id], $skills('manteacher'));
        $this->assertSame([], $skills('provider'));
        $this->assertTrue(Auth::validate(['email' => 'test.ladyteacher@1callfix.test', 'password' => 'a-long-test-pass']));

        $this->artisan('test-accounts', ['action' => 'disable'])->assertSuccessful();
        foreach (['ladyteacher', 'manteacher'] as $key) {
            $this->assertNotSame('active', User::withoutGlobalScopes()->where('email', "test.{$key}@1callfix.test")->value('status'));
        }
    }
}
