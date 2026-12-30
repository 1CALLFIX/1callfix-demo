{{-- "+ Add your shop / restaurant / hotel / event" for owners on a module page (owner 2026-12-30). See App\Support\AddYours. --}}
@props(['role', 'light' => false])
@php $button = \App\Support\AddYours::button($role, auth()->user()); @endphp
@if ($button)
    <x-customer.add-button :href="$button['url']" :light="$light" :plus="$button['label'] !== \App\Support\SiteText::get('add.open')" data-add-yours="{{ $role }}" {{ $attributes }}>{{ $button['label'] }}</x-customer.add-button>
@endif
