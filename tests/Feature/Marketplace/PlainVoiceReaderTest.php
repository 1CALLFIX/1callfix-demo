<?php

namespace Tests\Feature\Marketplace;

use App\Services\Ai\VoiceItemReader;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Owner 2026-12-05: "make the free reader smarter". Without the AI key (no cost), the mic still fills more than the
 * name and price: amounts said as words in English, Telugu and Hindi, stock, size, veg / non-veg, and any choice whose
 * name was said, on every kind of form. Only values the form allows are filled.
 */
class PlainVoiceReaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai.anthropic.api_key' => '']);
        Http::fake();
    }

    private function read(array $fields, string $words, bool $many = false): array
    {
        $items = app(VoiceItemReader::class)->read(['kind' => 'test', 'example' => '', 'many' => $many, 'fields' => $fields], $words);
        Http::assertNothingSent();

        // Only what was filled, so each test reads as the person's sentence and its result.
        return array_map(fn ($item) => array_filter($item, fn ($v) => $v !== null), $items);
    }

    private function product(): array
    {
        return [
            'name' => ['prop' => 'name', 'label' => 'Name', 'type' => 'text', 'main' => true],
            'price' => ['prop' => 'price', 'label' => 'Price', 'type' => 'number', 'main' => true],
            'category' => ['prop' => 'categoryId', 'label' => 'Category', 'type' => 'choice', 'int' => true, 'options' => [7 => 'Fashion › Watches', 8 => 'Mobiles']],
            'discount' => ['prop' => 'discountPercent', 'label' => 'Discount', 'type' => 'number'],
            'food_type' => ['prop' => 'foodType', 'label' => 'Veg / non-veg', 'type' => 'choice', 'options' => ['veg' => 'Veg', 'egg' => 'Egg', 'non_veg' => 'Non-veg']],
            'stock' => ['prop' => 'stock', 'label' => 'In stock', 'type' => 'number'],
        ];
    }

    public function test_amounts_said_as_words_stock_and_category(): void
    {
        $this->assertSame([['name' => 'Titan Watch', 'price' => 2500, 'category' => '7', 'stock' => 3]],
            $this->read($this->product(), 'titan watch two thousand five hundred rupees 3 pieces'));
        $this->assertSame([['name' => 'One Plus Phone', 'price' => 2500, 'discount' => 10]],
            $this->read($this->product(), 'One Plus phone 2.5k 10 percent discount'), 'a lone "one" in a name stays a word');
    }

    public function test_veg_egg_or_non_veg_comes_from_the_dish(): void
    {
        $this->assertSame([['name' => 'Chicken Biryani', 'price' => 180, 'food_type' => 'non_veg']],
            $this->read($this->product(), 'Chicken biryani 180 non-veg'));
        $this->assertSame([['name' => 'Egg Fried Rice', 'price' => 120, 'food_type' => 'egg']],
            $this->read($this->product(), 'egg fried rice price 120'));
        $this->assertSame([['name' => 'Paneer Butter Masala', 'price' => 1500, 'food_type' => 'veg']],
            $this->read($this->product(), 'paneer butter masala fifteen hundred'));
    }

    public function test_telugu_and_hindi_amounts_and_dishes(): void
    {
        $this->assertSame([['name' => 'చికెన్ బిర్యానీ', 'price' => 250, 'food_type' => 'non_veg']],
            $this->read($this->product(), 'చికెన్ బిర్యానీ రెండు వందల యాభై రూపాయలు'));
        $this->assertSame([['name' => 'पनीर टिक्का', 'price' => 150, 'food_type' => 'veg']],
            $this->read($this->product(), 'पनीर टिक्का डेढ़ सौ रुपये'));
        $this->assertSame([['name' => 'Mutton Curry', 'price' => 2500]],
            array_map(fn ($i) => array_diff_key($i, ['food_type' => 1]), $this->read($this->product(), 'mutton curry ౨౫౦౦')), 'Telugu digits');
    }

    public function test_a_list_with_sizes_keeps_2_500_as_one_price(): void
    {
        $fields = [
            'name' => ['prop' => 'name', 'label' => 'Name', 'type' => 'text', 'main' => true],
            'price' => ['prop' => 'price', 'label' => 'Price', 'type' => 'number', 'main' => true],
            'stock' => ['prop' => 'stock', 'label' => 'Stock', 'type' => 'number'],
            'unit_value' => ['prop' => 'unit_value', 'label' => 'Size', 'type' => 'number'],
            'unit' => ['prop' => 'unit', 'label' => 'Unit', 'type' => 'choice', 'options' => ['piece' => 'piece', 'g' => 'g', 'kg' => 'kg', 'L' => 'L']],
        ];
        $this->assertSame([
            ['name' => 'Titan Watch', 'price' => 2500],
            ['name' => 'Fastrack Watch', 'price' => 1800, 'stock' => 2],
            ['name' => 'Aashirvaad Atta', 'price' => 250, 'unit_value' => 5, 'unit' => 'kg'],
        ], $this->read($fields, 'Titan watch 2,500, Fastrack watch 1800 two pieces next aashirvaad atta 5 kg 250 rupees', true));
    }

    public function test_a_vehicle_with_choices_ticks_and_numbers(): void
    {
        $fields = [
            'model' => ['prop' => 'model', 'label' => 'Model', 'type' => 'text', 'main' => true],
            'year' => ['prop' => 'year', 'label' => 'Year', 'type' => 'number'],
            'fuel' => ['prop' => 'fuel', 'label' => 'Fuel', 'type' => 'choice', 'options' => ['Petrol' => 'Petrol', 'Diesel' => 'Diesel']],
            'gear' => ['prop' => 'transmission', 'label' => 'Gear', 'type' => 'choice', 'options' => ['Manual' => 'Manual', 'Automatic' => 'Automatic']],
            'seats' => ['prop' => 'seats', 'label' => 'Seats', 'type' => 'number'],
            'price_day' => ['prop' => 'priceDay', 'label' => 'Price per day', 'type' => 'number', 'main' => true],
            'km' => ['prop' => 'kmPerDay', 'label' => 'Km per day', 'type' => 'number'],
            'deposit' => ['prop' => 'deposit', 'label' => 'Deposit', 'type' => 'number'],
            'features' => ['prop' => 'features', 'label' => 'Features', 'type' => 'multi', 'options' => ['AC' => 'AC', 'Music system' => 'Music system', 'GPS' => 'GPS']],
        ];
        $this->assertSame([[
            'model' => 'Maruti Swift Dzire', 'year' => 2019, 'fuel' => 'Diesel', 'gear' => 'Manual', 'seats' => 5,
            'price_day' => 2500, 'km' => 250, 'deposit' => 5000, 'features' => ['AC', 'Music system'],
        ]], $this->read($fields, 'Maruti Swift Dzire 2019 model diesel manual 5 seater 2500 per day 250 km deposit five thousand AC and music system'));
    }

    public function test_yes_no_boxes_and_a_hall(): void
    {
        $fields = [
            'name' => ['prop' => 'name', 'label' => 'Hall name', 'type' => 'text', 'main' => true],
            'type' => ['prop' => 'hallType', 'label' => 'Kind of hall', 'type' => 'choice', 'options' => ['Function hall' => 'Function hall']],
            'seating' => ['prop' => 'seating', 'label' => 'People sitting', 'type' => 'number', 'main' => true],
            'ac' => ['prop' => 'isAc', 'label' => 'AC', 'type' => 'bool'],
            'parking' => ['prop' => 'parking', 'label' => 'Car parking', 'type' => 'number'],
        ];
        $this->assertSame([['name' => 'Sri Rama Function Hall', 'type' => 'Function hall', 'seating' => 500, 'ac' => false, 'parking' => 40]],
            $this->read($fields, 'Sri Rama function hall 500 people non AC parking for 40 cars'),
            'the kind of hall stays in its name');
    }
}
