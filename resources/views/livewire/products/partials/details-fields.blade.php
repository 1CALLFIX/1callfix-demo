{{-- Owner 2026-12-24: the extra parts of the product page, shared by the seller form and Admin → Products → Edit
     (App\Livewire\Concerns\EditsProductDetails). Everything here is optional. --}}
@php $box = 'block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-base'; @endphp
<div class="space-y-5 text-sm" data-testid="product-details-fields">
    <label class="block">
        <span class="font-medium">✅ Good points <span class="font-normal text-slate-500">(one on each line)</span></span>
        <textarea rows="4" wire:model="highlightsText" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-base" placeholder="Raw honey, never heated&#10;No added sugar&#10;Good with tea and toast"></textarea>
        @error('highlightsText') <span class="text-sm text-red-700">{{ $message }}</span> @enderror
    </label>

    <div>
        <p class="font-medium">📋 Details <span class="font-normal text-slate-500">(tap one, then type)</span></p>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach ($this->detailChips() as $chip)
                @unless (collect($detailRows)->contains(fn ($r) => ($r['label'] ?? '') === $chip))
                    <button type="button" wire:click="addDetail('{{ $chip }}')" class="min-h-11 rounded-full border border-slate-300 bg-white px-4 font-medium text-slate-800 hover:border-blue-500">+ {{ $chip }}</button>
                @endunless
            @endforeach
            <button type="button" wire:click="addDetail" class="min-h-11 rounded-full border border-dashed border-blue-400 bg-white px-4 font-medium text-blue-700">+ Something else</button>
        </div>
        @foreach ($detailRows as $i => $row)
            <div class="mt-2 flex items-start gap-2" wire:key="detail-{{ $i }}">
                <div class="w-2/5"><input type="text" wire:model="detailRows.{{ $i }}.label" aria-label="Detail name" placeholder="Name" class="{{ $box }}">
                    @error("detailRows.$i.label") <span class="text-sm text-red-700">{{ $message }}</span> @enderror</div>
                <div class="min-w-0 flex-1"><input type="text" wire:model="detailRows.{{ $i }}.value" aria-label="{{ $row['label'] ?: 'Detail' }}" placeholder="Type here" class="{{ $box }}">
                    @error("detailRows.$i.value") <span class="text-sm text-red-700">{{ $message }}</span> @enderror</div>
                <button type="button" wire:click="removeDetail({{ $i }})" class="grid h-11 w-11 shrink-0 place-items-center rounded-lg text-xl font-bold text-red-700" aria-label="Remove this detail">×</button>
            </div>
        @endforeach
    </div>

    <div>
        <p class="font-medium">❓ Questions buyers ask</p>
        @foreach ($faqRows as $i => $row)
            <div class="mt-2 flex items-start gap-2" wire:key="faq-{{ $i }}">
                <div class="min-w-0 flex-1 space-y-2">
                    <input type="text" wire:model="faqRows.{{ $i }}.q" aria-label="Question" placeholder="Question: is it raw honey?" class="{{ $box }}">
                    @error("faqRows.$i.q") <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                    <textarea rows="2" wire:model="faqRows.{{ $i }}.a" aria-label="Answer" placeholder="Answer" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-base"></textarea>
                    @error("faqRows.$i.a") <span class="text-sm text-red-700">{{ $message }}</span> @enderror
                </div>
                <button type="button" wire:click="removeFaq({{ $i }})" class="grid h-11 w-11 shrink-0 place-items-center rounded-lg text-xl font-bold text-red-700" aria-label="Remove this question">×</button>
            </div>
        @endforeach
        <button type="button" wire:click="addFaq" class="mt-2 min-h-11 rounded-full border border-dashed border-blue-400 bg-white px-4 font-medium text-blue-700">+ Add a question</button>
    </div>
</div>
