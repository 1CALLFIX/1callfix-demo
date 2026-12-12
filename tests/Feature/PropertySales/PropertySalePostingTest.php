<?php

namespace Tests\Feature\PropertySales;

use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\User;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale (owner 2026-12-12): who may post, what an agent must give, and where the papers go. */
class PropertySalePostingTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    private PropertySaleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->openPropertySale();
        $this->service = app(PropertySaleService::class);
    }

    private function refuses(string $message, callable $action): void
    {
        try {
            $action();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Expected: {$message}");
    }

    private function posted(User $poster, array $extra = []): PropertySale
    {
        return $this->service->save($poster, null, $this->saleFields($extra))[0];
    }

    public function test_needs_verified_phone_and_switch_on(): void
    {
        $unverified = $this->person();
        $unverified->update(['phone_verified_at' => null]);
        $this->assertStringContainsString('verify your mobile number', PropertySaleService::cannotPostReason($unverified, $this->zoneScope(), 'owner'));
        $this->assertNull(PropertySaleService::cannotPostReason($this->person(), $this->zoneScope(), 'owner'));
        $this->assertSame([$this->zone->id], PropertySaleService::postingZones()->pluck('id')->all());

        Setting::set('propsale.enabled', '0', 'zone', $this->zone->id);
        $this->assertTrue(PropertySaleService::postingZones()->isEmpty());
        $this->refuses('not open in this area', fn () => $this->posted($this->person()));
    }

    public function test_owner_limit_is_three_and_agent_limit_is_twenty_five(): void
    {
        $owner = $this->person();
        foreach (range(1, 3) as $i) {
            $this->sale($owner);
        }
        $this->assertStringContainsString('3 posts', PropertySaleService::cannotPostReason($owner, $this->zoneScope(), 'owner'));
        $this->assertNull(PropertySaleService::cannotPostReason($owner, $this->zoneScope(), 'agent'), 'an honest agent may post more');

        foreach (range(1, 25) as $i) {
            $this->sale($owner, ['posted_by' => 'agent']);
        }
        $this->assertStringContainsString('25 posts', PropertySaleService::cannotPostReason($owner, $this->zoneScope(), 'agent'));
    }

    /** Review Focus 2. */
    public function test_agent_cannot_give_own_number_as_owner(): void
    {
        $agent = $this->person('Suresh', '9848012345');

        $this->refuses("The owner's mobile must be different from yours.", fn () => $this->posted($agent, ['posted_by' => 'agent', 'owner_name' => 'Lakshmi', 'owner_phone' => '+91 98480 12345']));
        $this->refuses("owner's name", fn () => $this->posted($agent, ['posted_by' => 'agent', 'owner_name' => '', 'owner_phone' => '9000011111']));
        $this->refuses("owner's 10-digit mobile", fn () => $this->posted($agent, ['posted_by' => 'agent', 'owner_name' => 'Lakshmi', 'owner_phone' => '123']));

        $sale = $this->posted($agent, ['posted_by' => 'agent', 'owner_name' => 'Lakshmi', 'owner_phone' => '+91 90000 11111']);
        $this->assertSame('9000011111', $sale->owner_phone);
        $this->assertSame(40, strlen((string) $sale->owner_confirm_token));
        $this->assertNull($sale->owner_confirmed_at);
    }

    public function test_an_owners_post_keeps_no_agent_details_and_the_choice_is_fixed(): void
    {
        $owner = $this->person();
        $sale = $this->posted($owner, ['owner_name' => 'Somebody', 'owner_phone' => '9000011111']);
        $this->assertNull($sale->owner_phone);
        $this->assertNull($sale->owner_confirm_token);

        [$sale] = $this->service->save($owner, $sale, $this->saleFields(['posted_by' => 'agent', 'owner_name' => 'X', 'owner_phone' => '9000011111']));
        $this->assertSame('owner', $sale->posted_by);
    }

    public function test_only_the_forms_own_fields_are_saved(): void
    {
        $sale = $this->posted($this->person(), ['status' => 'approved', 'is_active' => true, 'owner_confirmed_at' => now(), 'check_name_ok' => true, 'user_id' => $this->person()->id]);

        $this->assertSame('draft', $sale->status);
        $this->assertFalse($sale->is_active);
        $this->assertFalse($sale->check_name_ok);
        $this->assertNull($sale->owner_confirmed_at);
    }

    public function test_land_keeps_no_bedrooms_and_a_flat_keeps_no_layout_approval(): void
    {
        $land = $this->posted($this->person(), ['bedrooms' => 3, 'built_up_sqft' => 900]);
        $this->assertNull($land->bedrooms);
        $this->assertNull($land->built_up_sqft);

        $flat = $this->posted($this->person(), ['kind' => 'flat', 'area_value' => 1200, 'area_unit' => 'sq_ft', 'bedrooms' => 3, 'layout_approval' => 'dtcp']);
        $this->assertSame(3, $flat->bedrooms);
        $this->assertNull($flat->layout_approval);
        $this->assertSame('3 BHK flat for sale in '.$this->zone->name, $flat->title);
    }

    /** Review Focus 3. */
    public function test_agent_price_change_waits_for_owner(): void
    {
        $agent = $this->person();
        $sale = $this->sale($agent, ['posted_by' => 'agent']);

        [$sale, $again] = $this->service->save($agent, $sale, $this->fieldsOf($sale, ['price' => 4500000]));

        $this->assertFalse($again);
        $this->assertSame('approved', $sale->status);
        $this->assertEquals(4000000, $sale->price);
        $this->assertEquals(4500000, $sale->pending_price);
        $this->assertTrue($sale->isLive(), 'customers keep seeing the old price');
    }

    public function test_agent_changing_the_price_before_it_is_live_needs_the_owners_yes_again(): void
    {
        $agent = $this->person();
        $sale = $this->sale($agent, ['posted_by' => 'agent', 'status' => 'rejected', 'is_active' => false, 'check_expires_at' => null, 'checked_at' => null]);
        $this->assertTrue($sale->ownerConfirmed());

        [$same] = $this->service->save($agent, $sale, $this->fieldsOf($sale, ['about' => 'New words.']));
        $this->assertTrue($same->ownerConfirmed(), 'words alone do not need a new yes');

        [$sale] = $this->service->save($agent, $sale, $this->fieldsOf($sale, ['price' => 3000000]));
        $this->assertFalse($sale->ownerConfirmed());
    }

    public function test_owner_price_change_is_at_once(): void
    {
        $owner = $this->person();
        $sale = $this->sale($owner);

        [$sale, $again] = $this->service->save($owner, $sale, $this->fieldsOf($sale, ['price' => 4500000, 'negotiable' => false, 'about' => 'Two borewells.']));

        $this->assertFalse($again);
        $this->assertEquals(4500000, $sale->price);
        $this->assertFalse($sale->negotiable);
        $this->assertSame('Two borewells.', $sale->about);
        $this->assertTrue($sale->isLive());
        $this->refuses('price between', fn () => $this->service->save($owner, $sale, $this->fieldsOf($sale, ['price' => 10])));
    }

    public function test_any_other_change_to_a_live_post_is_checked_again_and_keeps_its_link(): void
    {
        $owner = $this->person();
        $sale = $this->sale($owner);
        $slug = $sale->slug;

        [$sale, $again] = $this->service->save($owner, $sale, $this->fieldsOf($sale, ['area_value' => 3]));

        $this->assertTrue($again);
        $this->assertSame('in_review', $sale->status);
        $this->assertFalse($sale->isLive());
        $this->assertSame($slug, $sale->slug);
        $this->assertStringStartsWith('3 acres', $sale->title);
        $this->refuses('We are checking', fn () => $this->service->save($owner, $sale, $this->fieldsOf($sale)));
    }

    public function test_changing_owner_phone_resets_confirmation(): void
    {
        $agent = $this->person();
        $sale = $this->sale($agent, ['posted_by' => 'agent', 'owner_user_id' => $this->person()->id]);
        $token = $sale->owner_confirm_token;

        [$sale, $again] = $this->service->save($agent, $sale, $this->fieldsOf($sale, ['owner_phone' => '9000022222']));

        $this->assertTrue($again);
        $this->assertFalse($sale->ownerConfirmed());
        $this->assertNull($sale->owner_user_id);
        $this->assertNotSame($token, $sale->owner_confirm_token);
    }

    /** Review Focus 5. */
    public function test_documents_go_to_private_disk(): void
    {
        $owner = $this->person();
        $sale = $this->posted($owner);

        $doc = $this->service->addDocument($owner, $sale, UploadedFile::fake()->image('passbook.jpg', 900, 1200), 'passbook');

        Storage::disk('local')->assertExists($doc->path);
        $this->assertStringStartsWith('property-sales/'.$sale->id.'/', $doc->path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->refuses('JPG, PNG or PDF', fn () => $this->service->addDocument($owner, $sale, UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload'), 'passbook'));
        $this->refuses('what paper this is', fn () => $this->service->addDocument($owner, $sale, UploadedFile::fake()->image('a.jpg'), 'selfie'));
        $this->refuses('not your post', fn () => $this->service->addDocument($this->person(), $sale, UploadedFile::fake()->image('a.jpg'), 'passbook'));

        $this->service->removeDocument($owner, $sale, $doc->id);
        Storage::disk('local')->assertMissing($doc->path);
        $this->assertSame(0, $sale->documents()->count());
    }

    public function test_ready_reason_lists_what_is_missing(): void
    {
        $owner = $this->person();
        $sale = $this->posted($owner);
        $this->assertSame('Please add a photo of one ownership paper.', PropertySaleService::readyReason($sale));

        $sale->documents()->create(['kind' => 'ec', 'path' => 'x']);
        $this->assertSame('Please add a photo of one ownership paper.', PropertySaleService::readyReason($sale->fresh()), 'an EC alone does not show the owner');
        $sale->documents()->create(['kind' => 'passbook', 'path' => 'y']);
        $this->assertNull(PropertySaleService::readyReason($sale->fresh()));

        $ready = fn (array $x) => PropertySaleService::readyReason($this->posted($owner, $x));
        $this->assertStringContainsString('3 photos', $ready(['photos' => ['a.jpg']]));
        $this->assertStringContainsString('main photo', $ready(['cover_image' => null]));
        $this->assertStringContainsString('price between', $ready(['price' => 100]));
        $this->assertStringContainsString('survey', $ready(['survey_number' => null]));
        $this->assertStringContainsString('bedrooms', $ready(['kind' => 'house', 'bedrooms' => null]));
        $this->assertStringContainsString('size', $ready(['area_value' => null]));

        Setting::set('propsale.banned', 'assigned land');
        $this->assertStringContainsString('assigned land', PropertySaleService::readyReason($this->posted($owner, ['about' => 'This is Assigned Land.'])));
    }

    public function test_mark_sold_hide_and_renew(): void
    {
        $owner = $this->person();
        $sale = $this->sale($owner);

        $this->assertFalse($this->service->setAvailable($owner, $sale, false)->isLive());
        $this->assertTrue($this->service->setAvailable($owner, $sale->fresh(), true)->isLive());

        $sale->update(['expires_at' => now()->subDay()]);
        $sale = $this->service->renew($owner, $sale->fresh());
        $this->assertTrue($sale->isLive());
        $this->assertEqualsWithDelta(90, now()->diffInDays($sale->expires_at), 0.1);

        $sold = $this->service->markSold($owner, $sale);
        $this->assertTrue($sold->isSold());
        $this->refuses('sold', fn () => $this->service->save($owner, $sold, $this->fieldsOf($sold)));
        $this->refuses('not your post', fn () => $this->service->markSold($this->person(), $sale->fresh()));
    }

    public function test_renew_refused_after_check_expires(): void
    {
        $owner = $this->person();
        $sale = $this->sale($owner, ['expires_at' => now()->subDay(), 'check_expires_at' => now()->subDay()]);

        $this->refuses('papers check is over a year old', fn () => $this->service->renew($owner, $sale));
    }
}
