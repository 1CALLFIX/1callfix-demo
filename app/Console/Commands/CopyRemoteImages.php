<?php

namespace App\Console\Commands;

use App\Support\ImageShrinker;
use App\Support\Modules;
use App\Support\ProductPhotoLink;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * OPTIONAL clean-up: pictures that point at a free photo host (ImgBB i.ibb.co, postimg i.postimg.cc) are copied onto
 * our own server, shrunk to the size the site shows (App\Support\ImageShrinker), and the item then points at our copy.
 * Linked pictures keep working without it; this only makes them load faster and stop depending on the free host.
 *
 *  - Owner 2026-11-07: service pictures, category and sub-category icons (ImgBB).
 *  - Owner 2026-12-03: also shop products and restaurant menu dishes from a bulk sheet (admin Products → Import, the
 *    seller's products sheet), and postimg links. Dishes are shrunk to the dish size, products to the product size.
 *
 *  - Dry run by default: downloads each picture to check it, changes nothing.
 *  - --apply: saves the copy on the public disk and updates the row, only if the row still has the same pictures.
 *  - --only=products (or services, categories, subcategories; comma separated): just those.
 *  - A picture that cannot be downloaded, or is not a picture, is reported and its row left as it is.
 *  - Our copy is named after the link (ProductPhotoLink::copyName), so a sheet re-uploaded with the old link keeps
 *    our copy instead of going back to the free host.
 *  - Every change is written to storage/app/image-moves/<time>.json; --undo=<that file> puts the old addresses back.
 */
class CopyRemoteImages extends Command
{
    protected $signature = 'images:copy-remote
        {--apply : Actually copy and update (default is a dry run)}
        {--only= : Only these, comma separated: services, categories, subcategories, products (products include restaurant dishes)}
        {--undo= : A storage/app/image-moves/*.json file: put the old addresses back}';

    protected $description = 'Optional: copy ImgBB / postimg pictures (services, categories, products, dishes) onto our own server (dry run unless --apply)';

    /** table => [column, folder on the public disk, ImageSizes use] (one picture per row) */
    public const TARGETS = [
        'services' => ['cover_image', 'services', 'service_cover'],
        'service_categories' => ['image', 'categories', 'category_icon'],
        'service_subcategories' => ['image', 'subcategories', 'subcategory_icon'],
    ];

    /** --only word => table */
    public const GROUPS = [
        'services' => 'services',
        'categories' => 'service_categories',
        'subcategories' => 'service_subcategories',
        'products' => 'products',
    ];

    /** Free photo hosts whose pictures are copied. */
    public const HOSTS = ['ibb.co', 'imgbb.com', 'postimg.cc', 'postimages.org'];

    /** remote url => stored path, per use and folder (one copy per picture, even if several items share it) */
    private array $copied = [];

    private array $moves = [];

    private array $failed = [];

    private int $found = 0;

    private int $moved = 0;

    public function handle(): int
    {
        if ($this->option('undo')) {
            return $this->undo((string) $this->option('undo'));
        }

        $tables = $this->tables();
        if ($tables === null) {
            return self::FAILURE;
        }

        // The same command object can run twice in one process (tests, Artisan::call): start clean.
        [$this->copied, $this->moves, $this->failed, $this->found, $this->moved] = [[], [], [], 0, 0];

        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'Copying pictures (--apply).' : 'Dry run: nothing will be changed.');

        foreach (self::TARGETS as $table => [$column, $dir, $use]) {
            if (in_array($table, $tables, true)) {
                $this->copySingle($table, $column, $dir, $use, $apply);
            }
        }
        if (in_array('products', $tables, true)) {
            $this->copyProducts($apply);
        }

        if ($apply && $this->moves) {
            $log = 'image-moves/'.now()->format('Ymd-His').'.json';
            Storage::disk('local')->put($log, json_encode($this->moves, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->info('Undo file: storage/app/'.$log);
        }

        $this->newLine();
        $this->info(sprintf('%s: %d of %d pictures%s. Not copied: %d.',
            $apply ? 'Moved' : 'Would move', $this->moved, $this->found, $apply ? '' : ' (dry run)', count($this->failed)));

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    public static function isRemote(string $value): bool
    {
        $host = strtolower((string) parse_url(trim($value), PHP_URL_HOST));
        foreach (self::HOSTS as $h) {
            if ($host === $h || str_ends_with($host, '.'.$h)) {
                return true;
            }
        }

        return false;
    }

    /** The tables --only asks for (all when empty), or null after reporting an unknown word. */
    private function tables(): ?array
    {
        $words = array_filter(array_map(fn ($w) => strtolower(trim($w)), explode(',', (string) $this->option('only'))));
        if ($words === []) {
            return array_values(self::GROUPS);
        }
        $unknown = array_diff($words, array_keys(self::GROUPS));
        if ($unknown) {
            $this->error('Unknown --only: '.implode(', ', $unknown).'. Use: '.implode(', ', array_keys(self::GROUPS)).'.');

            return null;
        }

        return array_values(array_intersect_key(self::GROUPS, array_flip($words)));
    }

    private function copySingle(string $table, string $column, string $dir, string $use, bool $apply): void
    {
        $list = DB::table($table)->select('id', $column)->whereNotNull($column)->orderBy('id')->get()
            ->filter(fn ($r) => self::isRemote((string) $r->{$column}));

        foreach ($list as $row) {
            $this->found++;
            $url = (string) $row->{$column};
            $path = $this->copy($url, $dir, $use, $apply, "{$table} #{$row->id}");
            if ($path === null) {
                continue;
            }

            if ($apply) {
                $n = DB::table($table)->where('id', $row->id)->where($column, $url)->update([$column => $path]);
                if ($n !== 1) {
                    $this->failed[] = [$table, $row->id, $url, 'row changed meanwhile'];

                    continue;
                }
            }
            $this->moved++;
            $this->moves[] = ['table' => $table, 'id' => $row->id, 'column' => $column, 'old' => $url, 'new' => $path];
            $this->line("  {$table} #{$row->id} → {$path}");
        }
    }

    /** Products keep up to 5 pictures in one JSON list; restaurant dishes get the dish size, the rest the product size. */
    private function copyProducts(bool $apply): void
    {
        $food = DB::table('stores')->where('module', Modules::FOOD)->pluck('id')->flip();

        foreach (DB::table('products')->select('id', 'store_id', 'images')->whereNotNull('images')->lazyById(500) as $row) {
            $old = json_decode((string) $row->images, true);
            if (! is_array($old)) {
                continue;
            }
            $dir = 'products/'.$row->store_id;
            $use = $food->has($row->store_id) ? 'dish_photo' : 'product_photo';

            $new = $old;
            $count = 0;
            foreach ($old as $i => $url) {
                if (! is_string($url) || ! self::isRemote($url)) {
                    continue;
                }
                $this->found++;
                $path = $this->copy($url, $dir, $use, $apply, "products #{$row->id}");
                if ($path !== null) {
                    $new[$i] = $path;
                    $count++;
                }
            }
            if ($count === 0) {
                continue;
            }

            if ($apply) {
                // A JSON column cannot be compared as text in MySQL: lock the row and compare the decoded list.
                $n = DB::transaction(function () use ($row, $old, $new) {
                    $now = DB::table('products')->where('id', $row->id)->lockForUpdate()->value('images');

                    return json_decode((string) $now, true) === $old
                        ? DB::table('products')->where('id', $row->id)->update(['images' => json_encode($new)])
                        : 0;
                });
                if ($n !== 1) {
                    $this->failed[] = ['products', $row->id, '', 'row changed meanwhile'];

                    continue;
                }
            }
            $this->moved += $count;
            $this->moves[] = ['table' => 'products', 'id' => $row->id, 'column' => 'images', 'old' => $old, 'new' => $new];
            $this->line("  products #{$row->id} → {$count} picture(s) to {$dir}/");
        }
    }

    /** Our path for $url (copied once per use and folder), or null after reporting why it could not be copied. */
    private function copy(string $url, string $dir, string $use, bool $apply, string $what): ?string
    {
        $key = $use.'|'.$dir.'|'.$url;
        if (! array_key_exists($key, $this->copied)) {
            try {
                $this->copied[$key] = $this->fetchAndStore($url, $dir, $use, $apply);
            } catch (Throwable $e) {
                $this->copied[$key] = null;
                $this->failed[] = [$what, $url, $e->getMessage()];
                $this->warn("  not copied: {$what} {$url} ({$e->getMessage()})");
            }
        } elseif ($this->copied[$key] === null) {
            $this->failed[] = [$what, $url, 'see above'];
        }

        return $this->copied[$key];
    }

    /** Download, check it is a picture, shrink it, and (with --apply) store it. Returns the stored path. */
    private function fetchAndStore(string $url, string $dir, string $use, bool $apply): string
    {
        $res = Http::timeout(40)->retry(3, 2000, throw: false)->get($url);
        if (! $res->successful()) {
            throw new \RuntimeException('HTTP '.$res->status());
        }
        $bytes = $res->body();
        $info = $bytes !== '' ? @getimagesizefromstring($bytes) : false;
        $exts = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
        if (! $info || ! isset($exts[$info[2]])) {
            throw new \RuntimeException('not a picture');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'imgmove');
        try {
            file_put_contents($tmp, $bytes);
            $shrunk = ImageShrinker::shrink($tmp, $use);
        } finally {
            @unlink($tmp);
        }
        [$bytes, $ext] = $shrunk ?? [$bytes, $exts[$info[2]]];

        $path = $dir.'/'.ProductPhotoLink::copyName($url).'.'.$ext;
        if ($apply) {
            Storage::disk('public')->put($path, $bytes);
        }

        return $path;
    }

    private function undo(string $file): int
    {
        $rel = str_replace('\\', '/', $file);
        $rel = str_contains($rel, 'storage/app/') ? substr($rel, strpos($rel, 'storage/app/') + 12) : $rel;
        if (! Storage::disk('local')->exists($rel)) {
            $this->error("No such file: storage/app/{$rel}");

            return self::FAILURE;
        }
        $n = 0;
        foreach (json_decode(Storage::disk('local')->get($rel), true) ?: [] as $m) {
            $table = $m['table'] ?? '';
            if (isset(self::TARGETS[$table]) && $m['column'] === self::TARGETS[$table][0]) {
                $n += DB::table($table)->where('id', $m['id'])->where($m['column'], $m['new'])->update([$m['column'] => $m['old']]);
            } elseif ($table === 'products' && is_array($m['old'] ?? null) && is_array($m['new'] ?? null)) {
                $n += DB::transaction(function () use ($m) {
                    $now = DB::table('products')->where('id', $m['id'])->lockForUpdate()->value('images');

                    return json_decode((string) $now, true) === $m['new']
                        ? DB::table('products')->where('id', $m['id'])->update(['images' => json_encode($m['old'])])
                        : 0;
                });
            }
        }
        $this->info("Put back the old addresses on {$n} items. (Our copies stay on disk.)");

        return self::SUCCESS;
    }
}
