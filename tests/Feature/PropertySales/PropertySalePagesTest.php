<?php

namespace Tests\Feature\PropertySales;

use App\Livewire\Customer\PropertySales\Contact;
use App\Livewire\Customer\PropertySales\Home;
use App\Models\Franchise;
use App\Models\PropertySale;
use App\Models\PropertySaleContactView;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\PropertySales\PropertySaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Support\PropertySaleFixtures;
use Tests\TestCase;

/** Property for sale (owner 2026-12-12): the pages buyers see, their badges, and what never leaves the team. */
class PropertySalePagesTest extends TestCase
{
    use PropertySaleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openPropertySale();
    }

    private function home(string $query = '')
    {
        return $this->get('/'.$this->city->slug.'/property-for-sale'.$query);
    }

    private function page(PropertySale $sale)
    {
        return $this->get('/'.$this->city->slug.'/property-for-sale/'.$sale->slug);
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

    public function test_404_while_switch_off(): void
    {
        $sale = $this->sale();
        $this->home()->assertOk();
        Setting::set('propsale.enabled', '0', 'zone', $this->zone->id);
        $this->home('?x=1')->assertNotFound();
        $this->page($sale)->assertNotFound();
    }

    public function test_lists_only_live_listings_of_the_city(): void
    {
        $live = $this->sale(null, ['title' => 'Live land']);
        $hidden = [
            ['title' => 'Draft land', 'status' => 'draft'], ['title' => 'Waiting land', 'status' => 'in_review'], ['title' => 'Paused land', 'is_active' => false],
            ['title' => 'Sold land', 'sold_at' => now(), 'is_active' => false], ['title' => 'Ran out land', 'expires_at' => now()->subDay()],
            ['title' => 'Old check land', 'check_expires_at' => now()->subDay()], ['title' => 'Reported land', 'hidden_for_reports_at' => now()],
            ['title' => 'Unconfirmed land', 'posted_by' => 'agent', 'owner_confirmed_at' => null], ['title' => 'Withdrawn land', 'posted_by' => 'agent', 'owner_withdrew_at' => now()],
        ];
        $hidden = array_map(fn ($x) => $this->sale(null, $x), $hidden);
        $other = Franchise::where('city_id', $this->liveCity('Kavali')->id)->firstOrFail();
        $hidden[] = $this->sale(null, ['title' => 'Kavali land', 'franchise_id' => $other->id, 'zone_id' => Zone::where('franchise_id', $other->id)->value('id')]);

        $page = $this->home()->assertOk()->assertSee('Live land')->assertSee('₹40 lakh');
        foreach ($hidden as $sale) {
            $page->assertDontSee($sale->title);
            $this->assertSame($sale->isLive() && $sale->franchise_id === $this->franchise->id, PropertySaleService::visible($sale) && ! $sale->isSold(), $sale->title);
            if (! $sale->isSold()) {
                $this->page($sale)->assertNotFound();
            }
        }
        $this->page($live)->assertOk();
    }

    public function test_aliases_redirect_with_query(): void
    {
        $sale = $this->sale();
        foreach (['plots', 'real-estate', 'land-for-sale'] as $word) {
            $this->get('/'.$this->city->slug.'/'.$word.'?utm_source=x')->assertStatus(301)->assertRedirect('/'.$this->city->slug.'/property-for-sale?utm_source=x');
        }
        $this->get('/'.$this->city->slug.'/plots/'.$sale->slug)->assertStatus(301)->assertRedirect('/'.$this->city->slug.'/property-for-sale/'.$sale->slug);
    }

    public function test_badges(): void
    {
        $owner = $this->sale(null, ['checked_at' => now()->setDate(2026, 12, 10), 'check_ec_ok' => true]);
        $agent = $this->sale(null, ['posted_by' => 'agent', 'kind' => 'plot']);

        $this->page($owner)->assertSee('Owner ✓')->assertSee('Papers checked ✓ 10 Dec 2026')->assertSee('EC checked')->assertDontSee('Agent · owner confirmed');
        $this->page($agent)->assertSee('Agent · owner confirmed ✓')->assertDontSee('Owner ✓')->assertDontSee('EC checked');
        $this->home()->assertSee('Owner ✓')->assertSee('Agent · owner confirmed ✓');
    }

    public function test_disclaimer_shown(): void
    {
        $this->page($this->sale())->assertSee("We checked the owner's name against government land records. This is not a legal title guarantee. Before you pay any advance, get a lawyer to check the papers.");
    }

    /** Review Focus 5. */
    public function test_private_details_never_on_public_page(): void
    {
        $sale = $this->sale(null, ['posted_by' => 'agent', 'check_note' => 'Team secret note', 'lat' => 14.4426123, 'lng' => 79.9865123]);
        $sale->documents()->create(['kind' => 'passbook', 'path' => 'property-sales/9/secret-paper.jpg']);
        $buyer = $this->person();
        $html = [
            $this->page($sale)->assertOk()->getContent(), $this->home()->assertOk()->getContent(),
            $this->get(route('customer.sitemap.city', $this->city->slug))->assertOk()->getContent(),
            Livewire::withoutLazyLoading()->actingAs($buyer)->test(Contact::class, ['saleId' => $sale->id])->call('showPhone')->html(),
        ];
        foreach ($html as $i => $page) {
            foreach (['SN-774/2B', '9000011111', 'Lakshmi', 'property-sales/9', 'Team secret note', '14.4426', (string) $sale->owner_confirm_token] as $secret) {
                $this->assertStringNotContainsString($secret, $page, "page {$i}");
            }
        }
        $this->assertStringNotContainsString(PropertySale::phoneKey($sale->user->phone), $html[0], 'the number only after signing in');
    }

    /** Review Focus 3. */
    public function test_pending_price_not_public_until_owner_ok(): void
    {
        $owner = $this->person('Lakshmi', '9000011111');
        $sale = $this->sale(null, ['posted_by' => 'agent', 'pending_price' => 5500000]);
        $this->page($sale)->assertSee('₹40 lakh')->assertDontSee('₹55 lakh');
        $this->home()->assertSee('₹40 lakh')->assertDontSee('₹55 lakh');

        app(PropertySaleService::class)->ownerApprovePrice($owner, $sale);
        $this->page($sale)->assertSee('₹55 lakh')->assertDontSee('₹40 lakh');
    }

    public function test_phone_reveal_limit_and_log(): void
    {
        Setting::set('propsale.phone_views_per_day', '2');
        $service = app(PropertySaleService::class);
        $buyer = $this->person();
        [$a, $b, $c] = [$this->sale(), $this->sale(), $this->sale()];

        $this->assertSame($a->user->phone, $service->revealPhone($buyer, $a));
        $service->revealPhone($buyer, $a);
        $service->revealPhone($buyer, $b);
        $this->refuses('tomorrow', fn () => $service->revealPhone($buyer, $c));
        $this->assertSame(2, PropertySaleContactView::where('customer_id', $buyer->id)->count());
        $this->assertSame($a->user->phone, $service->revealPhone($buyer, $a), 'a number already seen stays');

        $this->refuses('your own', fn () => $service->revealPhone($a->user, $a));
        $unverified = $this->person();
        $unverified->update(['phone_verified_at' => null]);
        $this->refuses('verify your mobile', fn () => $service->revealPhone($unverified, $a));
        $a->update(['is_active' => false]);
        $this->refuses('not available', fn () => $service->revealPhone($this->person(), $a->fresh()));
    }

    public function test_agent_listing_reveals_agent_phone_not_owner(): void
    {
        $agent = $this->person('Suresh', '9848012345');
        $sale = $this->sale($agent, ['posted_by' => 'agent']);

        Livewire::withoutLazyLoading()->actingAs($this->person())->test(Contact::class, ['saleId' => $sale->id])->assertSee("Show agent's number")->assertDontSee('9848012345')
            ->call('showPhone')->assertSee('9848012345')->assertDontSee('9000011111')->assertSee('wa.me/919848012345', false);
        Livewire::withoutLazyLoading()->test(Contact::class, ['saleId' => $this->sale()->id]);
    }

    public function test_signed_out_people_are_asked_to_sign_in(): void
    {
        $sale = $this->sale();
        Livewire::withoutLazyLoading()->test(Contact::class, ['saleId' => $sale->id])->assertSee('Sign in')->assertDontSee(PropertySale::phoneKey($sale->user->phone))->call('showPhone')->assertStatus(403);
    }

    public function test_reports_hide_after_three(): void
    {
        $sale = $this->sale();
        foreach (range(1, 3) as $i) {
            Livewire::withoutLazyLoading()->actingAs($this->person())->test(Contact::class, ['saleId' => $sale->id])->set('reporting', true)->assertSee('Agent posing as owner')
                ->call('sendReport')->assertHasErrors('reason')->set('reason', 'not_owner')->call('sendReport')->assertHasNoErrors();
        }
        $this->assertNotNull($sale->fresh()->hidden_for_reports_at);
        auth()->logout();
        $this->page($sale)->assertNotFound();
    }

    public function test_a_sold_page_stays_up_but_leaves_the_list(): void
    {
        $sale = $this->sale();
        app(PropertySaleService::class)->markSold($sale->user, $sale);
        $this->page($sale)->assertOk()->assertSee('Sold')->assertSee('noindex', false)->assertDontSee('pcontact-'.$sale->id, false);
        $this->home()->assertDontSee($sale->title);
    }

    public function test_filters(): void
    {
        $land = $this->sale(null, ['title' => 'Cheap land', 'price' => 2000000]);
        $flat = $this->sale(null, ['title' => 'Nice flat', 'kind' => 'flat', 'price' => 6000000, 'posted_by' => 'agent']);
        $villa = $this->sale(null, ['title' => 'Big house', 'kind' => 'house', 'price' => 15000000]);
        $test = fn () => Livewire::test(Home::class, ['city' => $this->city->slug]);

        $test()->set('kind', 'flat')->assertSee('Nice flat')->assertDontSee('Cheap land');
        $test()->set('price', '0-25')->assertSee('Cheap land')->assertDontSee('Nice flat')->assertDontSee('Big house');
        $test()->set('price', '50-100')->assertSee('Nice flat')->assertDontSee('Cheap land');
        $test()->set('price', '100-')->assertSee('Big house')->assertDontSee('Nice flat');
        $test()->set('owner', '1')->assertSee('Cheap land')->assertDontSee('Nice flat');
        $test()->set('price', 'nonsense')->assertSee('Cheap land')->assertSee('Big house');
        $this->assertNotNull($land->id + $flat->id + $villa->id);
    }

    public function test_the_door_the_hub_and_the_sitemap(): void
    {
        $sale = $this->sale();
        $test = $this->sale(null, ['title' => 'Test acres']);
        $test->user->update(['email' => 'test.seller@1callfix.test']);
        Setting::set('marketplace.hide_test_shops', '1');
        $url = route('customer.propsale.home', $this->city->slug);

        $this->get(route('customer.city.show', $this->city->slug))->assertOk()->assertSee($url, false)->assertSee('Property for sale');
        $map = $this->get(route('customer.sitemap.city', $this->city->slug))->assertOk()->getContent();
        $this->assertStringContainsString('/property-for-sale</loc>', $map);
        $this->assertStringContainsString('/property-for-sale/'.$sale->slug.'</loc>', $map);
        $this->assertStringNotContainsString($test->slug, $map);
        $this->home()->assertDontSee('Test acres');

        Setting::set('propsale.enabled', '0', 'zone', $this->zone->id);
        $this->get(route('customer.city.show', $this->city->slug).'?x=1')->assertOk()->assertDontSee($url, false);
    }

    public function test_liked_and_shared_like_every_other_item(): void
    {
        $sale = $this->sale();
        $this->actingAs($this->person());
        $key = 'propsale:'.$sale->id;
        $this->page($sale)->assertSee('data-item-actions', false)->assertSee('photo-gallery', false);
        $this->postJson(route('customer.saved.toggle'), ['ticket' => \App\Support\SavedItems::ticket($key, $sale->title, route('customer.propsale.show', [$this->city->slug, $sale->slug], false), null)])->assertOk()->assertJson(['saved' => true]);
        $this->get(route('customer.saved'))->assertOk()->assertSee($sale->title);
        $this->assertSame(['item', 'listings'], \App\Services\Visitors\PageClassifier::classify('customer.propsale.show'));
        $this->assertSame('listings', \App\Services\Marketing\ItemPost::place('/'.$this->city->slug.'/property-for-sale/'.$sale->slug)[0]);
    }
}
