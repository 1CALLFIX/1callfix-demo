<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Owner 2026-12-05: "adding with voice for all types of product / hotel menu / hotel rooms / events / any items", so a
 * person who cannot type well can still put their items online. The phone turns speech into words (Google speech, in
 * English, Telugu or Hindi); this class turns those words into the fields of the form on screen, for the person to
 * check before they tap Save. Nothing is saved from here.
 *
 * A form describes its fields (see FillsByVoice::voiceForm): key => [prop, label, type, options?, hint?, main?], where
 * type is text | number | choice | multi | bool | date | datetime. Claude reads the words when ANTHROPIC_API_KEY is set (same
 * request shape as ProductPhotoReader); without a key, or when the call fails, a simple reader takes the first amount
 * as the price and the rest as the name, so the mic always does something useful.
 *
 * @return list<array<string, mixed>> one entry per item said, values already checked against the form (null = not said)
 */
class VoiceItemReader
{
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2026-10-21';

    public const MAX_ITEMS = 50;

    public static function configured(): bool
    {
        return (string) config('services.ai.anthropic.api_key') !== '';
    }

    /**
     * @param  array{kind: string, fields: array<string, array>, many?: bool}  $form
     * @return list<array<string, mixed>>
     */
    public function read(array $form, string $words): array
    {
        $words = trim($words);
        if ($words === '') {
            return [];
        }
        $raw = null;
        if (self::configured()) {
            try {
                $raw = $this->askClaude($form, $words);
            } catch (Throwable $e) {
                Log::warning('[voice fill] Claude could not read the words; using the simple reader', ['error' => $e->getMessage()]);
            }
        }
        $raw ??= $this->simpleRead($form, $words);

        $many = (bool) ($form['many'] ?? false);
        $items = collect($raw)->map(fn ($item) => is_array($item) ? $this->clean($form['fields'], $item) : null)
            ->filter(fn ($item) => $item !== null && array_filter($item, fn ($v) => $v !== null && $v !== []) !== [])
            ->take($many ? self::MAX_ITEMS : 1)->values()->all();

        return $items;
    }

    /** Keeps only values the form accepts: a choice must be one of its options, a number a positive amount, and so on. */
    private function clean(array $fields, array $item): array
    {
        $out = [];
        foreach ($fields as $key => $f) {
            $v = $item[$key] ?? null;
            $out[$key] = match ($f['type']) {
                'text' => is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, (int) ($f['max'] ?? 3000)) : null,
                'number' => is_numeric($v) && (float) $v >= 0 ? $this->amount((float) $v) : null,
                'bool' => is_bool($v) ? $v : null,
                'choice' => $this->option($f['options'] ?? [], $v),
                'multi' => is_array($v) ? (array_values(array_unique(array_filter(array_map(fn ($x) => $this->option($f['options'] ?? [], $x), $v), fn ($x) => $x !== null))) ?: null) : null,
                'datetime' => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v) ? $v : null,
                'date' => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : null,
                default => null,
            };
        }

        return $out;
    }

    /** 2500.0 → 2500, 12.5 → 12.5 (two decimals at most). */
    private function amount(float $v): int|float
    {
        $v = round($v, 2);

        return floor($v) === $v ? (int) $v : $v;
    }

    /** The option key for a value: the key itself, or its label (any case). Null when it is not one of them. */
    private function option(array $options, mixed $value): ?string
    {
        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }
        $value = mb_strtolower(trim((string) $value));
        foreach ($options as $key => $label) {
            if (mb_strtolower((string) $key) === $value || mb_strtolower((string) $label) === $value) {
                return (string) $key;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function askClaude(array $form, string $words): array
    {
        $many = (bool) ($form['many'] ?? false);
        $lines = [];
        foreach ($form['fields'] as $key => $f) {
            $line = "- {$key}: {$f['label']}";
            $line .= match ($f['type']) {
                'number' => ' (a number)',
                'bool' => ' (true or false)',
                'datetime' => ' (date and time as YYYY-MM-DDTHH:MM)',
                'date' => ' (a date as YYYY-MM-DD)',
                'choice' => ' (exactly one of: '.$this->optionList($f['options'] ?? []).')',
                'multi' => ' (any of: '.$this->optionList($f['options'] ?? []).')',
                default => '',
            };
            if (! empty($f['hint'])) {
                $line .= '. '.$f['hint'];
            }
            $lines[] = $line;
        }
        $today = now()->timezone('Asia/Kolkata');
        $prompt = "They are adding: {$form['kind']}.\nToday is ".$today->format('l j F Y').' (India time).'
            ."\n\nFields of the form:\n".implode("\n", $lines)
            ."\n\nWhat they said:\n\"\"\"\n{$words}\n\"\"\"";

        $response = Http::withHeaders([
            'x-api-key' => (string) config('services.ai.anthropic.api_key'),
            'anthropic-version' => self::API_VERSION,
            'anthropic-beta' => 'server-side-fallback-2026-07-01',
            'content-type' => 'application/json',
        ])->timeout((int) config('services.ai.anthropic.voice_timeout', 30))->post(self::ENDPOINT, [
            'model' => config('services.ai.anthropic.voice_model', 'claude-haiku-5-5'),
            'max_tokens' => $many ? 8000 : 2000,
            'fallbacks' => 'default',
            'system' => $this->system($many),
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $this->schema($form['fields'])]],
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ]);
        if ($response->failed()) {
            throw new \RuntimeException('Claude API status '.$response->status());
        }
        $body = $response->json();
        if (($body['stop_reason'] ?? null) === 'refusal') {
            return [];
        }
        $text = collect($body['content'] ?? [])->firstWhere('type', 'text')['text'] ?? null;
        $data = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($data) || ! is_array($data['items'] ?? null)) {
            throw new \RuntimeException('Unexpected reply shape');
        }

        return $data['items'];
    }

    private function optionList(array $options): string
    {
        return collect($options)->map(fn ($label, $key) => (string) $key === (string) $label ? "\"{$key}\"" : "\"{$key}\" ({$label})")->implode(', ');
    }

    private function system(bool $many): string
    {
        return 'You help small businesses and people in India put things online on 1CallFix: shop products, restaurant '
            .'dishes, hotel rooms, events, function halls, homes and vehicles for rent, and things to rent or sell. The '
            .'person spoke and their phone turned the speech into words, in English, Telugu, Hindi or a mix, often with '
            .'speech-recognition mistakes. Fill the form fields from what they said or clearly meant; use null for '
            .'anything they did not say. Never invent a price, number, brand, size or date they did not say. Write names '
            .'and descriptions in simple English the way they are written on Indian shop boards and menus, in Title Case '
            .'for names (for example "Chicken Biryani", "Titan Analog Watch", "Deluxe AC Room"), and fix obvious '
            .'recognition mistakes. Amounts are in rupees, as plain numbers: "two thousand five hundred", "2.5k", '
            .'"పదిహేను వందలు" and "पंद्रह सौ" are 2500, 2500, 1500 and 1500. For a choice give exactly one listed option '
            .'or null; for "any of" give only listed options. A date without a year is the next such date. '
            .($many
                ? 'They may name several items, one after another: return one entry per item, in the order said.'
                : 'Return exactly one entry.');
    }

    private function schema(array $fields): array
    {
        $props = [];
        foreach ($fields as $key => $f) {
            $props[$key] = match ($f['type']) {
                'number' => ['anyOf' => [['type' => 'number'], ['type' => 'null']]],
                'bool' => ['anyOf' => [['type' => 'boolean'], ['type' => 'null']]],
                'choice' => ['anyOf' => [['type' => 'string', 'enum' => array_map('strval', array_keys($f['options'] ?? []))], ['type' => 'null']]],
                'multi' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_map('strval', array_keys($f['options'] ?? []))]],
                default => ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
            };
            if (in_array($f['type'], ['choice', 'multi'], true) && empty($f['options'])) {
                $props[$key] = ['type' => 'null'];
            }
        }

        return [
            'type' => 'object',
            'properties' => [
                'items' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => $props,
                    'required' => array_keys($props),
                    'additionalProperties' => false,
                ]],
            ],
            'required' => ['items'],
            'additionalProperties' => false,
        ];
    }

    /**
     * No AI: "Titan watch 2500 rupees" → name "Titan watch", price 2500. In a list form, items are split at commas, new
     * lines, "next" and "and then". Only the form's main text field and main number field are filled.
     *
     * @return list<array<string, mixed>>
     */
    public function simpleRead(array $form, string $words): array
    {
        $textKey = collect($form['fields'])->filter(fn ($f) => $f['type'] === 'text' && ! empty($f['main']))->keys()->first();
        $numberKey = collect($form['fields'])->filter(fn ($f) => $f['type'] === 'number' && ! empty($f['main']))->keys()->first();
        $parts = ($form['many'] ?? false)
            ? preg_split('/\s*(?:[,;\n]|\bnext\b|\band then\b)\s*/iu', $words)
            : [$words];

        $items = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $item = [];
            if ($numberKey && preg_match('/(?:₹|rs\.?\s*)?(\d[\d,]*(?:\.\d+)?)/iu', $part, $m)) {
                $item[$numberKey] = (float) str_replace(',', '', $m[1]);
                $part = str_replace($m[0], ' ', $part);
            }
            $name = trim(preg_replace(['/\b(?:rupees?|rs|only|price|is|at|for)\b|₹|\/-/iu', '/\s+/u'], ['', ' '], $part), " \t-:,.");
            if ($textKey && $name !== '') {
                $item[$textKey] = mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');
            }
            if ($item !== []) {
                $items[] = $item;
            }
        }

        return $items;
    }
}
