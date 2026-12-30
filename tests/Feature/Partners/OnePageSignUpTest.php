<?php

namespace Tests\Feature\Partners;

use App\Livewire\Provider\Auth\Register;
use App\Models\AdminInboxItem;
use App\Models\EventOrganiser;
use App\Models\Franchise;
use App\Models\PartnerLead;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\Customer\CustomerLocationContext;
use App\Services\ModuleActivationService;
use App\Support\Modules;
use App\Support\PartnerPage\PartnerPageSettings as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Support\LiveCity;
use Tests\Feature\Support\RebuiltAuthHelpers;
use Tests\TestCase;

/**
 * Owner 2026-12-30, "we already have the sign-up form right? then again why": an "+ Add your ..." button opens the one
 * sign-up page, without the short form on /partners first. The team still gets the lead once the mobile is proven.
 */
class OnePageSignUpTest extends TestCase
{
    use LiveCity;
    use RebuiltAuthHelpers;
    use RefreshDatabase;

    private Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bindFakeFirebase();
        $this->liveCity('Nellore');
        $this->zone = Zone::firstOrFail();
        app(ModuleActivationService::class)->setActive(Modules::EVENTS, 'franchise', Franchise::firstOrFail()->id, true);
        app(CustomerLocationContext::class)->setZone($this->zone->id);
        User::create(['uuid' => (string) Str::uuid(), 'name' => 'Boss', 'phone' => '9000000001', 'role' => 'super_admin', 'status' => 'active']);
    }

    private function open(array $query = ['as' => 'events'])
    {
        return Livewire::withQueryParams($query)->test(Register::class);
    }

    private function prove($page, string $phone)
    {
        return $page->set('phone', $phone)->call('requestPhoneCode')->call('phoneTokenReceived', $this->firebase->issuePhoneToken($this->e164($phone)))->assertSet('step', 'details');
    }

    public function test_the_lead_is_saved_when_the_mobile_is_proven_and_never_before(): void
    {
        $phone = $this->randomPhone();
        $page = $this->open()->assertSet('direct', true)->assertSee('Sell your event tickets')->assertSee(P::text('form.consent_text'))->assertSee('See every way to join');
        $page->set('phone', $phone)->call('requestPhoneCode');
        $this->assertSame(0, PartnerLead::count());

        $this->prove($page, $phone);
        $lead = PartnerLead::sole();
        $this->assertSame(['Name not given yet', $phone, 'Nellore', 'events', 'handed_off', P::text('form.consent_text'), 'add_button'],
            [$lead->name, $lead->phone, $lead->city, $lead->role, $lead->status, $lead->consent_text, $lead->source]);
        $this->assertSame(1, AdminInboxItem::where('kind', 'partner_lead')->count());

        $page->set('name', 'Asha Rao'); // typed, then left halfway: the team knows whom to call
        $this->assertSame('Asha Rao', $lead->fresh()->name);
    }

    public function test_finishing_makes_the_partner_and_marks_the_lead_done(): void
    {
        $phone = $this->randomPhone();
        $this->prove($this->open(), $phone)->set('name', 'Asha Rao')->set('storeName', 'Asha Events')->set('address', 'Beach Road, Nellore')
            ->set('password', 'longenough1')->set('password_confirmation', 'longenough1')->set('terms', true)
            ->call('submitApplication')->assertHasNoErrors()->assertSet('submitted', true);

        $this->assertSame('Asha Events', EventOrganiser::sole()->name);
        $this->assertSame([PartnerLead::STATUS_CONVERTED, 'Asha Rao'], [PartnerLead::sole()->status, PartnerLead::sole()->name]);
    }

    public function test_a_signed_in_customer_uses_the_same_page_and_coming_back_makes_no_second_lead_or_alert(): void
    {
        $user = User::create(['uuid' => (string) Str::uuid(), 'name' => 'Asha', 'phone' => $this->randomPhone(), 'role' => 'customer', 'status' => 'active', 'phone_verified_at' => now()]);
        $this->actingAs($user);
        foreach ([1, 2] as $visit) {
            $this->prove($this->open()->assertSet('phone', $user->phone), $user->phone);
        }
        $this->assertSame('Asha', PartnerLead::sole()->name);
        $this->assertSame(1, AdminInboxItem::where('kind', 'partner_lead')->count());
    }

    public function test_changing_the_number_never_puts_a_name_on_the_first_lead(): void
    {
        [$first, $second] = [$this->randomPhone(), $this->randomPhone()];
        $page = $this->prove($this->open(), $first)->call('changePhone')->set('name', 'Someone Else');
        $this->assertSame('Name not given yet', PartnerLead::sole()->name);
        $this->prove($page, $second);
        $this->assertSame('Someone Else', PartnerLead::where('phone', $second)->sole()->name);
        $this->assertSame('Name not given yet', PartnerLead::where('phone', $first)->sole()->name);
    }

    public function test_a_kind_that_is_closed_or_unknown_never_opens_that_sign_up(): void
    {
        app(ModuleActivationService::class)->setActive(Modules::EVENTS, 'franchise', Franchise::firstOrFail()->id, false);
        Setting::set('event.recruiting_organisers', '0');
        $this->open()->assertRedirect(route('customer.partners', ['role' => 'events']));
        foreach (['super_admin', 'franchise', '<script>', ''] as $bad) {
            $this->open(['as' => $bad])->assertNoRedirect()->assertSet('partnerRole', 'service')->assertSet('direct', false);
        }
    }

    public function test_the_plain_sign_up_page_saves_no_lead_and_shows_no_extra_words(): void
    {
        $this->prove($this->open([])->assertSet('direct', false)->assertDontSee('data-testid="lead-consent"', false), $this->randomPhone());
        $this->assertSame(0, PartnerLead::count());
    }

    public function test_a_lead_from_another_kind_is_not_mixed_in(): void
    {
        $lead = PartnerLead::capture(['name' => 'Ramesh', 'phone' => $this->randomPhone(), 'city' => 'Nellore', 'role' => 'service', 'status' => 'handed_off', 'consent_text' => 'x', 'acquisition' => null, 'source' => 'partner_page']);
        $this->withSession(['partner_lead' => ['id' => $lead->id, 'role' => 'service', 'city' => 'nellore']]);
        $this->open()->assertSet('partnerRole', 'events')->assertSet('leadId', null)->assertSet('name', '')->assertSet('phone', '');
        $this->open(['as' => 'service'])->assertSet('direct', false)->assertSet('leadId', $lead->id)->assertSet('name', 'Ramesh');
    }
}
