<?php

namespace Tests\Feature\Support;

use App\Models\Franchise;
use App\Models\PropertySale;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Str;

/** Property for sale: one live city with the switch on in its zone, people, and ready-made listings. */
trait PropertySaleFixtures
{
    use LiveCity;

    protected $city;
    protected Franchise $franchise;
    protected Zone $zone;

    protected function openPropertySale(): void
    {
        $this->city = $this->liveCity('Nellore');
        $this->franchise = Franchise::where('city_id', $this->city->id)->firstOrFail();
        $this->zone = Zone::where('franchise_id', $this->franchise->id)->firstOrFail();
        Setting::set('propsale.enabled', '1', 'zone', $this->zone->id);
    }

    protected function person(string $name = 'Ravi', ?string $phone = null): User
    {
        return User::create([
            'uuid' => (string) Str::uuid(), 'name' => $name, 'phone' => $phone ?? '9'.fake()->unique()->numerify('#########'),
            'role' => 'customer', 'status' => 'active', 'phone_verified_at' => now(),
        ]);
    }

    /** A listing straight in the table: an owner's 2 acres, approved and live unless told otherwise. */
    protected function sale(?User $poster = null, array $extra = []): PropertySale
    {
        $title = $extra['title'] ?? PropertySale::makeTitle($extra['kind'] ?? 'farm_land', 2, 'acres', null, $this->zone->name);
        $agent = ($extra['posted_by'] ?? 'owner') === 'agent';

        return PropertySale::create($extra + [
            'user_id' => ($poster ?? $this->person())->id, 'franchise_id' => $this->franchise->id, 'zone_id' => $this->zone->id,
            'posted_by' => 'owner', 'kind' => 'farm_land', 'title' => $title, 'slug' => PropertySale::uniqueSlug($title),
            'area_value' => 2, 'area_unit' => 'acres', 'price' => 4000000, 'negotiable' => true, 'about' => 'Red soil, borewell.',
            'landmark' => 'Near the canal', 'cover_image' => 'https://example.test/cover.jpg',
            'photos' => ['https://example.test/a.jpg', 'https://example.test/b.jpg', 'https://example.test/c.jpg'],
            'survey_number' => 'SN-774/2B', 'status' => 'approved', 'is_active' => true, 'submitted_at' => now()->subDays(2),
            'checked_at' => now()->subDay(), 'check_expires_at' => now()->addDays(364), 'expires_at' => now()->addDays(89),
            'check_name_ok' => true, 'check_record_ok' => true,
        ] + ($agent ? [
            'owner_name' => 'Lakshmi', 'owner_phone' => '9000011111', 'owner_confirm_token' => Str::random(40),
            'owner_confirmed_at' => now()->subDay(), 'owner_confirmed_via' => 'link',
        ] : []));
    }

    /** What the form sends for a ready-to-check listing (papers apart): an owner's 2 acres at ₹40 lakh. */
    protected function saleFields(array $extra = []): array
    {
        return $extra + [
            'posted_by' => 'owner', 'kind' => 'farm_land', 'area_value' => 2, 'area_unit' => 'acres', 'price' => 4000000, 'negotiable' => true,
            'bedrooms' => null, 'built_up_sqft' => null, 'facing' => 'east', 'road_facing' => true, 'layout_approval' => null,
            'about' => 'Red soil, borewell.', 'zone_id' => $this->zone->id, 'landmark' => 'Near the canal', 'lat' => null, 'lng' => null,
            'cover_image' => 'property-sales/cover.jpg', 'photos' => ['property-sales/a.jpg', 'property-sales/b.jpg'],
            'survey_number' => 'SN-774/2B', 'owner_name' => null, 'owner_phone' => null,
        ];
    }

    /** The form as it opens for this listing, with changes. */
    protected function fieldsOf(PropertySale $sale, array $changes = []): array
    {
        $out = $changes;
        foreach (array_keys($this->saleFields()) as $key) {
            $out += [$key => $sale->getAttribute($key)];
        }

        return $out;
    }

    protected function zoneScope(): array
    {
        return ['zone_id' => $this->zone->id, 'franchise_id' => $this->franchise->id, 'city_id' => $this->city->id, 'country_id' => $this->city->country_id];
    }
}
