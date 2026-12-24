<?php

namespace App\Livewire\Concerns;


/**
 * The parts of the richer product page (owner 2026-12-24) typed on the seller form and on Admin → Products → Edit:
 * good points (one per line), a details table (tap a chip, type the value) and questions & answers. All optional.
 * The view is livewire/products/partials/details-fields.blade.php.
 */
trait EditsProductDetails
{
    public string $highlightsText = '';

    /** [['label' => 'Best before', 'value' => '24 months'], …] */
    public array $detailRows = [];

    /** [['q' => '…', 'a' => '…'], …] */
    public array $faqRows = [];

    /** One tap adds the line; the person only types the value. */
    public static function detailChips(): array
    {
        return ['Ingredients', 'Best before', 'Flavour', 'Material', 'Colour', 'Pack of', 'How to use', 'How to store', 'Made in', 'Made by', 'FSSAI number'];
    }

    public function addDetail(string $label = ''): void
    {
        $label = mb_substr(trim($label), 0, 40);
        if (count($this->detailRows) >= 20 || ($label !== '' && collect($this->detailRows)->contains(fn ($r) => mb_strtolower(trim((string) ($r['label'] ?? ''))) === mb_strtolower($label)))) {
            return;
        }
        $this->detailRows[] = ['label' => $label, 'value' => ''];
    }

    public function removeDetail(int $index): void
    {
        unset($this->detailRows[$index]);
        $this->detailRows = array_values($this->detailRows);
    }

    public function addFaq(): void
    {
        if (count($this->faqRows) < 10) {
            $this->faqRows[] = ['q' => '', 'a' => ''];
        }
    }

    public function removeFaq(int $index): void
    {
        unset($this->faqRows[$index]);
        $this->faqRows = array_values($this->faqRows);
    }

    protected function fillProductDetails(?array $highlights, ?array $details, ?array $faqs): void
    {
        $this->highlightsText = implode("\n", $highlights ?? []);
        $this->detailRows = array_values($details ?? []);
        $this->faqRows = array_values($faqs ?? []);
    }

    protected function productDetailRules(): array
    {
        return [
            'highlightsText' => ['nullable', 'string', 'max:2000', function ($attribute, $value, $fail) {
                $lines = $this->highlightLines();
                if (count($lines) > 10 || collect($lines)->contains(fn ($l) => mb_strlen($l) > 150)) {
                    $fail('Up to 10 short lines, please.');
                }
            }],
            'detailRows' => ['array', 'max:20'],
            'detailRows.*.label' => ['nullable', 'string', 'max:40', 'required_with:detailRows.*.value'],
            'detailRows.*.value' => ['nullable', 'string', 'max:300'],
            'faqRows' => ['array', 'max:10'],
            'faqRows.*.q' => ['nullable', 'string', 'max:200', 'required_with:faqRows.*.a'],
            'faqRows.*.a' => ['nullable', 'string', 'max:1000', 'required_with:faqRows.*.q'],
        ];
    }

    protected function productDetailNames(): array
    {
        return ['highlightsText' => 'good points', 'detailRows.*.label' => 'detail name', 'detailRows.*.value' => 'detail', 'faqRows.*.q' => 'question', 'faqRows.*.a' => 'answer'];
    }

    /** What is saved: empty lines dropped, null when there is nothing. */
    protected function productDetailFields(): array
    {
        $text = fn ($row, string $key) => trim((string) ($row[$key] ?? ''));

        return [
            'highlights' => $this->highlightLines() ?: null,
            'details' => collect($this->detailRows)->map(fn ($r) => ['label' => $text($r, 'label'), 'value' => $text($r, 'value')])
                ->filter(fn ($r) => $r['label'] !== '' && $r['value'] !== '')->values()->all() ?: null,
            'faqs' => collect($this->faqRows)->map(fn ($r) => ['q' => $text($r, 'q'), 'a' => $text($r, 'a')])
                ->filter(fn ($r) => $r['q'] !== '' && $r['a'] !== '')->values()->all() ?: null,
        ];
    }

    private function highlightLines(): array
    {
        return array_values(array_filter(array_map(
            fn ($l) => trim(preg_replace('/^[\s•\-*✓]+/u', '', $l) ?? $l), preg_split('/\R/u', $this->highlightsText) ?: []
        ), fn ($l) => $l !== ''));
    }
}
