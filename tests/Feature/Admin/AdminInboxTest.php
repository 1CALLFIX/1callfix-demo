<?php

namespace Tests\Feature\Admin;

use App\Livewire\Inbox\Index as InboxIndex;
use App\Livewire\Partner\ApplyForm;
use App\Models\AdminInboxItem;
use App\Models\JobApplication;
use App\Models\PartnerLead;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminOpsAlertNotification;
use App\Services\AdminInbox;
use App\Services\AdminOpsAlertService;
use App\Services\Kyc\KycSupportRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\Feature\Support\RebuiltAuthHelpers;
use Tests\TestCase;

/**
 * Owner 2026-11-30: "booked for a franchise in agra but i haven't found the response anywhere ... every notification
 * should be shown there". Every incoming request and critical alert lands in Admin → Messages & Alerts → Inbox for
 * each admin allowed to open its page; the menu shows red counts; a franchise enquiry also emails the Super Admins.
 */
class AdminInboxTest extends TestCase
{
    use BookingFixtureHelpers;
    use RbacTestHelpers;
    use RebuiltAuthHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bindFakeFirebase();
        RateLimiter::clear('x');
    }

    private function superAdmin(): User
    {
        $admin = $this->makeSuperAdmin();
        $admin->forceFill(['email' => 'boss'.$admin->id.'@1callfix.test'])->save();

        return $admin;
    }

    private function applyAsFranchiseOwner(string $city = 'Agra'): void
    {
        Livewire::test(ApplyForm::class)->set('role', 'franchise')->set('name', 'Testing')->set('phone', $this->randomPhone())
            ->set('cityChoice', ApplyForm::OTHER_CITY)->set('city', $city)->set('consent', true)
            ->call('submit')->assertHasNoErrors();
    }

    public function test_a_franchise_enquiry_reaches_the_inbox_of_lead_managers_and_emails_the_super_admins(): void
    {
        Notification::fake();
        $boss = $this->superAdmin();
        $leadsTeam = $this->makeUserWithPermission('partner_page.manage', 'global');
        $someoneElse = $this->makeUserWithPermission('dashboard.view', 'global');

        $this->applyAsFranchiseOwner('Agra');

        foreach ([$boss, $leadsTeam] as $admin) {
            $item = AdminInboxItem::where('user_id', $admin->id)->sole();
            $this->assertSame('franchise_enquiry', $item->kind);
            $this->assertSame('New franchise enquiry: Testing (Agra)', $item->title);
            $this->assertSame('/admin/partner-leads', $item->url);
            $this->assertSame('Agra', $item->city);
        }
        $this->assertSame(0, AdminInboxItem::where('user_id', $someoneElse->id)->count(), 'Only people who can open Partner leads.');

        Notification::assertSentTo($boss, AdminOpsAlertNotification::class, fn ($n, $channels) => in_array('mail', $channels, true)
            && $n->toPush($boss)['title'] === 'New franchise enquiry' && str_contains($n->toPush($boss)['body'], 'Agra'));
        Notification::assertNotSentTo($leadsTeam, AdminOpsAlertNotification::class);
    }

    public function test_the_franchise_email_can_be_switched_off_but_the_inbox_item_stays(): void
    {
        Notification::fake();
        $boss = $this->superAdmin();
        Setting::set(AdminOpsAlertService::emailSettingKey('franchise_enquiry'), '0');

        $this->applyAsFranchiseOwner();

        Notification::assertNotSentTo($boss, AdminOpsAlertNotification::class);
        $this->assertSame(1, AdminInboxItem::where('user_id', $boss->id)->where('kind', 'franchise_enquiry')->count());
    }

    public function test_a_service_lead_is_a_partner_lead_with_no_email(): void
    {
        Notification::fake();
        $boss = $this->superAdmin();

        Livewire::test(ApplyForm::class)->set('role', 'service')->set('name', 'Ramesh')->set('phone', $this->randomPhone())
            ->set('cityChoice', ApplyForm::OTHER_CITY)->set('city', 'Ongole')->set('consent', true)->call('submit')->assertHasNoErrors();

        $this->assertSame('partner_lead', AdminInboxItem::where('user_id', $boss->id)->sole()->kind);
        Notification::assertNotSentTo($boss, AdminOpsAlertNotification::class);
    }

    public function test_the_menu_shows_red_counts_and_opening_the_page_clears_them(): void
    {
        Notification::fake();
        $boss = $this->superAdmin();
        $this->applyAsFranchiseOwner();
        $this->applyAsFranchiseOwner('Bhilwara');

        $this->actingAs($boss)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-nav-badge="admin.partner-leads.index"', false)
            ->assertSee('data-nav-badge="admin.inbox"', false)
            ->assertSee('data-group-badge="communication"', false)
            ->assertSee('Partner leads — 2 new', false);

        $this->actingAs($boss)->get(route('admin.partner-leads.index'))->assertOk();

        $this->assertSame(0, AdminInboxItem::where('user_id', $boss->id)->unread()->count(), 'Opening Partner leads is seeing them.');
        $this->actingAs($boss)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('data-nav-badge="admin.partner-leads.index"', false)
            ->assertDontSee('data-group-badge="communication"', false);
    }

    public function test_every_admin_has_an_inbox_and_the_old_notification_center_is_renamed(): void
    {
        $admin = $this->makeUserWithPermission('dashboard.view', 'global');
        $this->grantPermission($admin, 'notification.view');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(route('admin.inbox'), false)
            ->assertSee('Send notifications')
            ->assertDontSee('Notification Center');
        $this->actingAs($admin)->get(route('admin.inbox'))->assertOk()->assertSee('Nothing here yet');
    }

    public function test_the_inbox_shows_only_my_items_and_open_marks_read_and_goes_to_the_page(): void
    {
        Notification::fake();
        $boss = $this->superAdmin();
        $other = $this->superAdmin();
        $this->applyAsFranchiseOwner();
        $mine = AdminInboxItem::where('user_id', $boss->id)->sole();
        $theirs = AdminInboxItem::where('user_id', $other->id)->sole();
        $theirs->update(['title' => 'Someone else’s item']);

        Livewire::actingAs($boss)->test(InboxIndex::class)
            ->assertSee('New franchise enquiry: Testing (Agra)')
            ->assertDontSee('Someone else’s item')
            ->call('open', $mine->id)->assertRedirect('/admin/partner-leads');
        $this->assertNotNull($mine->fresh()->read_at);

        Livewire::actingAs($boss)->test(InboxIndex::class)->call('open', $theirs->id)->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at, 'Never touches another admin’s item.');

        Livewire::actingAs($other)->test(InboxIndex::class)->call('markAllRead');
        $this->assertNotNull($theirs->fresh()->read_at);
    }

    public function test_the_kind_chips_filter_the_list(): void
    {
        $boss = $this->superAdmin();
        $inbox = app(AdminInbox::class);
        $inbox->deliver('job_application', 'Job one', null, 'admin.careers.applications', [], null, null, fn () => true);
        $inbox->deliver('kyc_support', 'KYC one', null, 'admin.kyc.support-requests.index', [], null, null, fn () => true);

        Livewire::actingAs($boss)->test(InboxIndex::class)->assertSee('Job one')->assertSee('KYC one')
            ->set('kind', 'kyc_support')->assertSee('KYC one')->assertDontSee('Job one');
    }

    public function test_help_me_join_job_applications_and_kyc_requests_reach_the_right_admins(): void
    {
        $boss = $this->superAdmin();
        $careers = $this->makeUserWithPermission('careers.manage', 'global');
        [, , $franchise, $zone] = $this->makeFranchiseTree();
        [, , $otherFranchise] = $this->makeFranchiseTree();
        $decider = $this->makeUserWithPermission('kyc.support_requests.decide', 'franchise', $franchise->id);
        $elsewhere = $this->makeUserWithPermission('kyc.support_requests.decide', 'franchise', $otherFranchise->id);

        $lead = PartnerLead::capture(['name' => 'Asha', 'phone' => '9000000001', 'city' => 'Nellore', 'role' => 'service', 'status' => PartnerLead::STATUS_NEW,
            'consent_text' => 'x', 'acquisition' => null, 'source' => 'help_me_join']);
        app(AdminInbox::class)->partnerLead($lead);
        $this->assertSame('Asha asked for a call', AdminInboxItem::where('user_id', $boss->id)->where('kind', 'callback_request')->sole()->title);

        [$application] = JobApplication::capture(['job_opening_id' => null, 'name' => 'Ravi', 'phone' => '9000000002', 'email' => null, 'city' => 'Nellore',
            'experience' => array_key_first(JobApplication::EXPERIENCE), 'current_work' => null, 'two_wheeler' => null, 'cv_path' => null, 'message' => null,
            'consent_text' => 'x', 'acquisition' => null]);
        app(AdminInbox::class)->jobApplication($application);
        $this->assertSame('New job application: Ravi', AdminInboxItem::where('user_id', $careers->id)->sole()->title);

        $provider = $this->makeProviderIn($franchise, $zone);
        app(KycSupportRequestService::class)->create($provider, $franchise, $boss, 'Docs lost in transit.');
        $this->assertSame(1, AdminInboxItem::where('user_id', $decider->id)->where('kind', 'kyc_support')->count());
        $this->assertSame(0, AdminInboxItem::where('user_id', $elsewhere->id)->count(), 'Another franchise’s decider is not told.');
    }

    public function test_critical_alerts_land_in_the_inbox_even_with_their_email_off(): void
    {
        $boss = $this->superAdmin();
        $restorer = $this->makeUserWithPermission('backups.restore', 'global');
        $other = $this->makeUserWithPermission('dashboard.view', 'global');
        Setting::set(AdminOpsAlertService::emailSettingKey('backup_failed'), '0');

        app(AdminOpsAlertService::class)->backupAlert('failing', ['No new hourly copy since 08:15.'], 'Drive is full.');

        foreach ([$boss, $restorer] as $admin) {
            $item = AdminInboxItem::where('user_id', $admin->id)->sole();
            $this->assertSame(['system_alert', 'Off-site backup is failing', '/admin/operations/backup-restore'], [$item->kind, $item->title, $item->url]);
        }
        $this->assertSame(0, AdminInboxItem::where('user_id', $other->id)->count());
    }

    public function test_a_broken_inbox_never_breaks_the_partner_form(): void
    {
        \Illuminate\Support\Facades\Schema::drop('admin_inbox');

        $this->applyAsFranchiseOwner();

        $this->assertSame(1, PartnerLead::count());
    }
}
