<?php

namespace App\Livewire\Concerns;

use App\Services\Ai\VoiceItemReader;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Speak to fill" (owner 2026-12-05): every add-item form — products, dishes, hotel rooms, events, halls, homes,
 * vehicles, things to rent or sell — gets a big mic. The person says it ("Titan watch, 2500 rupees, 3 pieces") in
 * English, Telugu or Hindi; the words go to voiceFill(), VoiceItemReader turns them into this form's fields, and the
 * form fills in on screen. Nothing is saved: the person checks and taps Save as usual, so every rule of the form still
 * applies. A form without a mic (old app, other browser) types the words instead (voiceFillTyped) — the phone keyboard's
 * own mic works there too.
 *
 * A component using this describes its fields in voiceForm():
 *   ['kind' => 'a shop product', 'example' => 'Titan watch, 2500 rupees, 3 pieces', 'many' => false, 'fields' => [
 *       'name' => ['prop' => 'name', 'label' => 'Name', 'type' => 'text', 'main' => true],
 *       'price' => ['prop' => 'price', 'label' => 'Price', 'type' => 'number', 'main' => true],
 *       'food' => ['prop' => 'foodType', 'label' => 'Veg / non-veg', 'type' => 'choice', 'options' => ['veg' => 'Veg']],
 *   ]]
 * type: text | number | choice | multi | bool | date | datetime. prop may be dotted ("tickets.0.price"). 'int' => true sets a
 * choice as a whole number (an id). A "many" form (a list said at once) overrides applyVoice().
 */
trait FillsByVoice
{
    /** The words last heard, shown back so the person sees what the phone understood. */
    public string $voiceHeard = '';

    /** The no-mic box. */
    public string $voiceTyped = '';

    /** "Filled: Name, Price…" or what went wrong. */
    public string $voiceResult = '';

    public bool $voiceOk = true;

    /** @return array{kind: string, example: string, many?: bool, fields: array<string, array<string, mixed>>} */
    abstract protected function voiceForm(): array;

    public function voiceFillTyped(): void
    {
        $this->voiceFill($this->voiceTyped);
        if ($this->voiceOk) {
            $this->voiceTyped = '';
        }
    }

    public function voiceFill(string $words): void
    {
        $words = trim((string) preg_replace('/[ \t]+/u', ' ', mb_substr($words, 0, 2000)));
        $this->voiceHeard = $words;
        $form = $this->voiceForm();
        if (mb_strlen($words) < 2) {
            $this->voiceSay(false, 'We did not hear anything. Tap the mic and speak again.');

            return;
        }
        // Each use is one short AI call: a generous daily cap per person keeps a stuck button from running up a bill.
        $key = 'voice-fill:'.(auth()->id() ?? request()->ip());
        if (RateLimiter::tooManyAttempts($key, 300)) {
            $this->voiceSay(false, 'You have used the mic many times today. Please type for now; the mic works again tomorrow.');

            return;
        }
        RateLimiter::hit($key, 86400);

        $items = app(VoiceItemReader::class)->read($form, $words);
        if ($items === []) {
            $this->voiceSay(false, 'Sorry, we could not understand that. Speak slowly, like this: “'.$form['example'].'”');

            return;
        }
        $filled = $this->applyVoice($items, $form);
        $this->resetErrorBag(); // the old "required" messages are about empty boxes that may now be filled
        $this->voiceSay($filled !== [], $filled !== []
            ? $this->voiceFilledMessage($filled)
            : 'Sorry, we could not understand that. Speak slowly, like this: “'.$form['example'].'”');
    }

    /** @param  list<string>  $filled */
    protected function voiceFilledMessage(array $filled): string
    {
        return 'Filled: '.implode(', ', $filled).'. Check it below, then tap Save.';
    }

    /**
     * Puts the first item said into the form. Returns the labels of the boxes it filled.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<string>
     */
    protected function applyVoice(array $items, array $form): array
    {
        $filled = [];
        foreach ($form['fields'] as $key => $field) {
            $value = $items[0][$key] ?? null;
            if ($value === null || $value === []) {
                continue;
            }
            $this->voiceSet($field, $value);
            $filled[] = $field['label'];
        }

        return $filled;
    }

    /** Sets one field the way its box expects it (boxes hold text; a choice may be an id; a multi-choice adds ticks). */
    protected function voiceSet(array $field, mixed $value): void
    {
        $value = match ($field['type']) {
            'number' => (string) (0 + $value),
            'bool' => (bool) $value,
            'choice' => ! empty($field['int']) ? (int) $value : (string) $value,
            'multi' => $value,
            default => (string) $value,
        };
        $path = explode('.', $field['prop'], 2);
        $prop = $path[0];
        if (isset($path[1])) {
            $array = $this->{$prop};
            data_set($array, $path[1], $value);
            $this->{$prop} = $array;

            return;
        }
        if ($field['type'] === 'multi') {
            $value = array_values(array_unique(array_merge((array) $this->{$prop}, $value)));
        }
        $this->{$prop} = $value;
    }

    protected function voiceSay(bool $ok, string $message): void
    {
        $this->voiceOk = $ok;
        $this->voiceResult = $message;
    }

    /** Clears the "You said / Filled" lines, e.g. after the form is saved or closed. */
    protected function voiceClear(): void
    {
        $this->reset('voiceHeard', 'voiceTyped', 'voiceResult', 'voiceOk');
    }

    /** "Label" => "Label" for a plain list of choices (settings lists keep the label as the saved value). */
    protected static function voiceOptions(iterable $list): array
    {
        $out = [];
        foreach ($list as $item) {
            $out[(string) $item] = (string) $item;
        }

        return $out;
    }
}
