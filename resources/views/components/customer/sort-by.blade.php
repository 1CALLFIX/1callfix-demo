@props(['options'])
{{-- One "Sort" for every list (owner 2026-12-30). The page has a public $sort; options come from App\Support\ListSort. --}}
<label {{ $attributes->merge(['class' => 'inline-flex min-h-11 items-center gap-2 rounded-full border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700']) }} data-testid="sort-by">
    <span aria-hidden="true">↕</span> {{ \App\Support\SiteText::get('ui.sort') }}
    <select wire:model.live="sort" class="min-h-10 border-0 bg-transparent pr-8 text-sm font-medium text-slate-700">
        @foreach ($options as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
    </select>
</label>
