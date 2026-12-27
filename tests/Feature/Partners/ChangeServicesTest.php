<?php

namespace Tests\Feature\Partners;

use App\Livewire\Partners\ChangeServices;
use App\Models\ActivityLog;
use App\Models\Franchise;
use App\Models\Provider;
use App\Models\ServiceCategory;
use App\Models\Zone;
use App\Support\HomeTrades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\Feature\Support\BookingFixtureHelpers;
use Tests\TestCase;

/** Admin → Users & Partners → Change services (owner 2026-12-27). */
class ChangeServicesTest extends TestCase
{
    use BookingFixtureHelpers;
    use RbacTestHelpers;
    use RefreshDatabase;

    private Franchise $franchise;

    private Zone $zone;

    private int $electrical;

    private int $plumbing;

    private int $ac;

    protected function setUp(): void
    {
        parent::setUp();
        [, , $this->franchise, $this->zone] = $this->makeFranchiseTree();
        $this->electrical = $this->category('Electrical');
        $this->plumbing = $this->category('Plumbing');
        $this->ac = $this->category('AC Repair');
        HomeTrades::remember([$this->electrical, $this->plumbing]);
    }

    private function category(string $name, string $module = 'service'): int
    {
        return ServiceCategory::create(['module' => $module, 'name' => $name, 'is_active' => true])->id;
    }

    private function partner(string $name, ?array $skills, ?Franchise $franchise = null, ?Zone $zone = null): Provider
    {
        $p = $this->makeProviderIn($franchise ?? $this->franchise, $zone ?? $this->zone);
        $p->user->update(['name' => $name]);
        $p->update(['skills' => $skills]);

        return $p;
    }

    public function test_super_admin_sees_home_partners_and_changes_their_trades(): void
    {
        $ravi = $this->partner('Ravi Home', [$this->electrical, $this->plumbing]);
        $this->partner('Old Text Ids', [(string) $this->electrical]);
        $this->partner('Only Ac', [$this->ac]);
        $this->partner('Nothing Yet', null);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->get(route('admin.partner-services'))->assertOk()->assertSee('Change services')->assertSee('Ravi Home');

        $screen = Livewire::actingAs($admin)->test(ChangeServices::class)
            ->assertSee('Ravi Home')->assertSee('Old Text Ids')->assertDontSee('Only Ac')->assertDontSee('Nothing Yet')
            ->set('picked.'.$ravi->id, [(string) $this->plumbing])->call('save', $ravi->id)
            ->assertHasNoErrors()->assertSee('Saved');
        $this->assertSame([$this->plumbing], $ravi->refresh()->skills);

        $log = ActivityLog::where('description', 'Partner services changed')->sole();
        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame(['Plumbing'], $log->properties['after']);
        $this->assertEqualsCanonicalizing(['Electrical', 'Plumbing'], $log->properties['before']);

        // Saving with no change writes no second log line.
        $screen->call('save', $ravi->id);
        $this->assertSame(1, ActivityLog::where('description', 'Partner services changed')->count());

        $screen->call('showOnly', 'all')->assertSee('Only Ac')->assertDontSee('Nothing Yet')
            ->call('showOnly', 'none')->assertSee('Nothing Yet')->assertDontSee('Only Ac')
            ->call('showOnly', 'home')->set('search', 'ravi')->assertSee('Ravi Home')->assertDontSee('Old Text Ids');
    }

    public function test_at_least_one_service_stays_ticked_and_other_modules_are_kept(): void
    {
        $shop = $this->category('Groceries', 'grocery');
        $p = $this->partner('Ravi Home', [$this->electrical, $shop]);
        $screen = Livewire::actingAs($this->makeSuperAdmin())->test(ChangeServices::class);

        $screen->set('picked.'.$p->id, [(string) $shop])->call('save', $p->id)->assertHasErrors('picked.'.$p->id);
        $this->assertSame([$this->electrical, $shop], $p->refresh()->skills);

        $screen->set('picked.'.$p->id, [(string) $this->plumbing, '999999'])->call('save', $p->id)->assertHasNoErrors();
        $this->assertEqualsCanonicalizing([$this->plumbing, $shop], $p->refresh()->skills);
    }

    public function test_franchise_staff_only_reach_their_own_partners_and_others_none(): void
    {
        [, , $otherFranchise, $otherZone] = $this->makeFranchiseTree();
        $mine = $this->partner('Mine Here', [$this->electrical]);
        $theirs = $this->partner('Theirs There', [$this->electrical], $otherFranchise, $otherZone);
        $staff = $this->makeUserWithPermission('providers.review_kyc', 'franchise', $this->franchise->id);

        $screen = Livewire::actingAs($staff)->test(ChangeServices::class)->assertSee('Mine Here')->assertDontSee('Theirs There');
        $screen->set('picked.'.$theirs->id, [(string) $this->plumbing])->call('save', $theirs->id)->assertStatus(404);
        $this->assertSame([$this->electrical], $theirs->refresh()->skills);

        Livewire::actingAs($staff)->test(ChangeServices::class)->set('picked.'.$mine->id, [(string) $this->plumbing])->call('save', $mine->id);
        $this->assertSame([$this->plumbing], $mine->refresh()->skills);

        Livewire::actingAs($this->makeUserWithPermission('providers.view', 'global'))->test(ChangeServices::class)->assertForbidden();
    }
}
