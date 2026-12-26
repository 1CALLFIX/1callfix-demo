<?php

namespace Tests\Feature\Deeni;

use App\Actions\CompleteBookingAction;
use App\Actions\CreateBookingAction;
use App\Actions\CreateBookingBundleAction;
use App\Livewire\Bookings\Show as AdminShow;
use App\Livewire\Customer\Booking\Wizard;
use App\Livewire\Customer\Catalog\ServiceShow;
use App\Livewire\Provider\Jobs\Show as JobShow;
use App\Models\Booking;
use App\Models\DispatchAttempt;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Models\ServiceOptionGroup;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\CustomerWeb\Support\CatalogFixtures;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/**
 * Deeni pilot (owner 2026-12-26): "Learn Quran" is tried out as an ordinary service with a free trial class. A service
 * whose own price is ₹0 has nothing to pay, so it is booked at once; what the family tapped and wrote reaches the teacher.
 */
class FreeTrialBookingTest extends TestCase
{
    use BookingFixtureHelpers;
    use CatalogFixtures;
    use RbacTestHelpers;
    use RefreshDatabase;

    private function world(float $price = 0): array
    {
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        $men = $this->makeCategory(['module' => 'service', 'name' => 'Deeni Services']);
        $ladies = $this->makeCategory(['module' => 'service', 'name' => 'Quran Lady Teacher']);
        $service = $this->makeService($ladies, ['base_price' => $price, 'price_type' => 'fixed', 'external_id' => Service::where('external_id', 'deeni-pilot-quran-lady')->exists() ? 'deeni-pilot-quran-man' : 'deeni-pilot-quran-lady']);
        $group = ServiceOptionGroup::create(['service_id' => $service->id, 'name' => 'Who will learn?', 'is_required' => true, 'allow_multiple' => false, 'sort_order' => 1]);
        $child = ServiceOption::create(['service_option_group_id' => $group->id, 'name' => 'Child, 5 to 8 years', 'price_delta' => 0, 'sort_order' => 1, 'is_active' => true]);
        $woman = ServiceOption::create(['service_option_group_id' => $group->id, 'name' => 'Woman', 'price_delta' => 0, 'sort_order' => 2, 'is_active' => true]);
        $customer = $this->makeCustomer();
        $address = $this->makeAddress($customer, $franchise, $zone);
        $lady = $this->makeProviderIn($franchise, $zone);
        $lady->update(['skills' => [$ladies->id]]);
        $man = $this->makeProviderIn($franchise, $zone);
        $man->update(['skills' => [$men->id]]);

        return compact('franchise', 'zone', 'service', 'group', 'child', 'woman', 'customer', 'address', 'lady', 'man');
    }

    private function book(array $w, array $more = []): Booking
    {
        return app(CreateBookingAction::class)->execute($more + [
            'franchise_id' => $w['franchise']->id, 'zone_id' => $w['zone']->id, 'customer_id' => $w['customer']->id,
            'service_id' => $w['service']->id, 'address_id' => $w['address']->id,
            'scheduled_at' => now()->addDay(), 'payment_method' => 'online',
        ])->fresh();
    }

    public function test_a_free_trial_is_booked_at_once_with_no_payment_and_offered_only_to_the_lady_teacher(): void
    {
        $w = $this->world();
        $booking = $this->book($w);

        $this->assertFalse($booking->isPaymentAttempt());
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('searching_provider', $booking->status);
        $this->assertSame([$w['lady']->id], DispatchAttempt::where('booking_id', $booking->id)->pluck('provider_id')->all());
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_before_accepting_the_teacher_sees_who_and_what_but_not_the_written_note(): void
    {
        $w = $this->world();
        $this->book($w, ['option_ids' => [$w['child']->id], 'customer_note' => 'House 12, call 98480']);

        Livewire::actingAs($w['lady']->user)->test(\App\Livewire\Provider\Jobs\Index::class)
            ->assertSee('Child, 5 to 8 years')->assertSee('Free visit')->assertDontSee('House 12');
    }

    public function test_a_priced_service_still_waits_for_its_payment(): void
    {
        $booking = $this->book($this->world(500));

        $this->assertTrue($booking->isPaymentAttempt());
        $this->assertSame(0, DispatchAttempt::count());
    }

    public function test_a_service_whose_price_was_forgotten_is_never_free(): void
    {
        $w = $this->world();
        $w['service']->update(['external_id' => null]);

        $this->assertTrue($this->book($w)->isPaymentAttempt());
        $this->assertSame(0, DispatchAttempt::count());
    }

    public function test_one_open_free_booking_of_a_service_at_a_time(): void
    {
        $w = $this->world();
        $first = $this->book($w);
        try {
            $this->book($w, ['scheduled_at' => now()->addDays(3)]);
            $this->fail('A second open free booking must be refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already have a free booking', $e->getMessage());
        }
        $first->update(['status' => 'completed']);
        $this->assertSame('searching_provider', $this->book($w)->status);
    }

    public function test_the_form_asks_for_no_payment_and_the_teacher_and_staff_see_the_answers_and_the_note(): void
    {
        $w = $this->world();
        Livewire::actingAs($w['customer'])->test(Wizard::class, ['service' => $w['service']])
            ->call('selectOption', $w['group']->id, $w['woman']->id)
            ->set('customerNote', 'Please come after Asr')
            ->call('next')->call('next')
            ->set('scheduledAt', now('Asia/Kolkata')->addDay()->format('Y-m-d\TH:i'))
            ->call('next')
            ->assertSee('Nothing to pay')->assertDontSee('How would you like to pay?')
            ->call('placeBooking')->assertSet('error', '');

        $booking = Booking::firstOrFail();
        $this->assertFalse($booking->isPaymentAttempt());
        $this->assertSame([$w['woman']->id], $booking->options()->pluck('service_option_id')->all());

        $booking->update(['provider_id' => $w['lady']->id, 'status' => 'assigned']);
        Livewire::actingAs($w['lady']->user)->test(JobShow::class, ['booking' => $booking])
            ->assertSee('Who will learn?')->assertSee('Woman')->assertSee('Free visit')->assertDontSee('Child, 5 to 8 years')->assertSee('Please come after Asr');
        Livewire::actingAs($this->makeSuperAdmin())->test(AdminShow::class, ['bookingId' => $booking->id])
            ->assertSee('Who will learn?')->assertSee('Woman')->assertSee('Please come after Asr');
    }

    public function test_an_answer_of_another_service_is_ignored(): void
    {
        $w = $this->world();
        $other = $this->world();

        $this->assertSame(0, $this->book($w, ['option_ids' => [$other['child']->id]])->options()->count());
    }

    public function test_a_free_class_completes_with_nothing_owed(): void
    {
        $w = $this->world();
        $booking = $this->book($w);
        $booking->forceFill(['status' => 'in_progress', 'provider_id' => $w['lady']->id, 'completion_otp' => '1234'])->save();
        app(CompleteBookingAction::class)->execute($booking->id, $w['lady'], '1234');

        $this->assertSame('completed', $booking->fresh()->status);
        $this->assertSame(0.0, (float) $booking->fresh()->price_final);
        $this->assertSame(0.0, (float) WalletTransaction::sum('amount'));
    }

    public function test_the_service_page_says_free_and_a_free_service_never_goes_through_the_cart(): void
    {
        $w = $this->world();
        Livewire::test(ServiceShow::class, ['service' => $w['service']])->assertSee('Free')->assertDontSee('Add to cart');

        $this->expectExceptionMessage('book it on its own');
        app(CreateBookingBundleAction::class)->execute(['customer_id' => $w['customer']->id, 'payment_method' => 'online', 'request_fingerprint' => 'x', 'children' => [[
            'service_id' => $w['service']->id, 'franchise_id' => $w['franchise']->id, 'zone_id' => $w['zone']->id, 'address_id' => $w['address']->id, 'scheduled_at' => null, 'customer_note' => null,
        ]]]);
    }
}
