<?php

namespace App\Console\Commands;

use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceOption;
use App\Models\ServiceOptionGroup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deeni services, 2-week test (owner 2026-12-26): "Learn Quran" (free trial class) and "Quran khani" as ordinary services.
 * Lady teachers have their OWN category: jobs are offered by category, so a request for a lady teacher can never be
 * offered to a man. `setup` makes what is missing, switched off, and never changes what staff have edited since.
 */
class DeeniPilotCommand extends Command
{
    protected $signature = 'deeni:pilot {action=show : show|setup|on|off} {--khani= : the Quran khani price in rupees}';

    protected $description = 'Set up the Deeni services test (made switched off), switch it on or off, or show where it stands';

    /** external_id => [name, description, picture, order] */
    public const CATEGORIES = [
        'deeni-pilot' => ['Deeni Services', 'Quran classes with a man teacher, and Quran khani at your home.', 'khani', 900],
        'deeni-pilot-lady' => ['Quran Lady Teacher', 'A lady teacher comes to your home, for children and women.', 'quran-lady', 901],
    ];

    private const COURSES = ['Qaida (from the letters)', 'Nazra (reading)', 'Tajweed (reading correctly)', 'Hifz (by heart)'];

    private const CHILD = ['Child, 5 to 8 years', 'Child, 9 to 12 years', 'Child, 13 to 17 years'];

    /** external_id => [category, name, description, minutes, picture, choices: question => answers] */
    private const SERVICES = [
        'deeni-pilot-quran-lady' => ['deeni-pilot-lady', 'Learn Quran with a Lady Teacher (Free Trial Class)', "A lady teacher comes to your home for one free trial class.\nFor a child's class, an adult must be at home.\nIf you like the teacher, our team will tell you about monthly classes.", 45, 'quran-lady', ['Who will learn?' => [...self::CHILD, 'Woman'], 'What to learn?' => self::COURSES]],
        'deeni-pilot-quran-man' => ['deeni-pilot', 'Learn Quran with a Man Teacher (Free Trial Class)', "A man teacher comes to your home for one free trial class.\nFor a child's class, an adult must be at home.\nIf you like the teacher, our team will tell you about monthly classes.", 45, 'quran-man', ['Who will learn?' => [...self::CHILD, 'Man'], 'What to learn?' => self::COURSES]],
        'deeni-pilot-khani' => ['deeni-pilot', 'Quran Khani at Home', 'Quran khani and dua at your home, on the day and time you choose.', 120, 'khani', []],
    ];

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'setup' => $this->setUpPilot(),
            'on' => $this->switchOn(),
            'off' => $this->switchOff(),
            'show' => $this->show(),
            default => $this->wrongAction(),
        };
    }

    private function wrongAction(): int
    {
        $this->error('Action must be show, setup, on or off.');

        return self::FAILURE;
    }

    private function setUpPilot(): int
    {
        $price = $this->option('khani');
        if ($price !== null && (! is_numeric($price) || (float) $price <= 0)) {
            $this->error('--khani must be a price above 0.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($price) {
            foreach (self::CATEGORIES as $key => [$name, $line, $picture, $order]) {
                ServiceCategory::withTrashed()->firstOrCreate(['external_id' => $key], [
                    'module' => 'service', 'name' => $name, 'description' => $line, 'image' => $this->picture($picture), 'sort_order' => $order, 'is_active' => false,
                ]);
            }
            foreach (self::SERVICES as $key => [$category, $name, $line, $minutes, $picture, $questions]) {
                $service = Service::withTrashed()->firstOrCreate(['external_id' => $key], [
                    'category_id' => ServiceCategory::withTrashed()->where('external_id', $category)->value('id'), 'name' => $name, 'description' => $line,
                    'base_price' => 0, 'price_type' => 'fixed', 'duration_estimate_mins' => $minutes, 'cover_image' => $this->picture($picture),
                    'is_active' => false, 'location_required' => true, 'age_restriction' => false, 'sort_order' => 1,
                ]);
                if ($service->wasRecentlyCreated) {
                    $this->addQuestions($service, $questions);
                }
            }
            if ($price !== null) {
                Service::where('external_id', 'deeni-pilot-khani')->update(['base_price' => (float) $price]);
            }
        });

        return $this->show();
    }

    private function addQuestions(Service $service, array $questions): void
    {
        $g = 0;
        foreach ($questions as $question => $answers) {
            $group = ServiceOptionGroup::create(['service_id' => $service->id, 'name' => $question, 'is_required' => true, 'allow_multiple' => false, 'sort_order' => ++$g]);
            foreach ($answers as $i => $answer) {
                ServiceOption::create(['service_option_group_id' => $group->id, 'name' => $answer, 'price_delta' => 0, 'sort_order' => $i + 1, 'is_active' => true]);
            }
        }
    }

    /** Our own drawing, copied to where uploaded pictures live, so staff can change it like any other. */
    private function picture(string $name): string
    {
        $path = "categories/deeni-{$name}.svg";
        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, (string) file_get_contents(public_path("images/deeni/{$name}.svg")));
        }

        return $path;
    }

    private function switchOn(): int
    {
        if (ServiceCategory::whereIn('external_id', array_keys(self::CATEGORIES))->count() < count(self::CATEGORIES)) {
            $this->error('Run "deeni:pilot setup" first.');

            return self::FAILURE;
        }

        // Only what somebody can do: a family must never find a page with no teacher behind it.
        foreach (self::SERVICES as $key => [$category]) {
            $service = Service::where('external_id', $key)->first();
            $ready = $service && $this->teachers($category) > 0 && ($key !== 'deeni-pilot-khani' || (float) $service->base_price > 0);
            $service?->update(['is_active' => $ready]);
        }
        foreach (array_keys(self::CATEGORIES) as $key) {
            $category = ServiceCategory::where('external_id', $key)->first();
            $category->update(['is_active' => $category->services()->where('is_active', true)->exists()]);
        }

        return $this->show();
    }

    private function switchOff(): int
    {
        Service::whereIn('external_id', array_keys(self::SERVICES))->get()->each->update(['is_active' => false]);
        ServiceCategory::whereIn('external_id', array_keys(self::CATEGORIES))->get()->each->update(['is_active' => false]);

        return $this->show();
    }

    private function teachers(string $categoryKey): int
    {
        $id = ServiceCategory::where('external_id', $categoryKey)->value('id');

        return $id === null ? 0 : Provider::where('is_active', true)->where('kyc_status', 'approved')->get(['id', 'skills'])
            ->filter(fn (Provider $p) => in_array($id, $p->skills ?? [], false))->count();
    }

    private function show(): int
    {
        $rows = [];
        foreach (self::SERVICES as $key => [$category, $name]) {
            $service = Service::withCount('bookings')->where('external_id', $key)->first();
            $rows[] = [$service?->name ?? $name, $service ? ($service->is_active ? 'ON' : 'off') : 'not set up', $service ? ((float) $service->base_price > 0 ? '₹'.number_format((float) $service->base_price) : ($key === 'deeni-pilot-khani' ? 'PRICE NEEDED' : 'Free')) : '-', $this->teachers($category), $service?->bookings_count ?? 0];
        }
        $this->table(['Service', 'Customers see it', 'Price', 'Approved teachers', 'Bookings'], $rows);

        return self::SUCCESS;
    }
}
