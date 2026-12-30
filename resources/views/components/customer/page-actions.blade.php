{{-- The right side of a module page's title: "+ Add yours" and Share, top right; on phones one row under the title. --}}
<div {{ $attributes->class('flex w-full flex-wrap items-center gap-2 sm:w-auto sm:shrink-0') }} data-page-actions>{{ $slot }}</div>
