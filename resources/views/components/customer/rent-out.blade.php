{{-- "Rent out your ..." on a rental page (owner 2026-12-30): the way in for owners. See App\Support\RentOut. --}}
@props(['kind'])
@php
    $url = \App\Support\RentOut::url($kind, auth()->user());
    $colour = ['properties' => 'emerald', 'vehicles' => 'sky', 'halls' => 'blue', 'items' => 'violet'][$kind];
@endphp
@if ($url)
    <x-customer.add-button :href="$url" :colour="$colour" data-rent-out="{{ $kind }}" {{ $attributes }}>{{ \App\Support\SiteText::get('rental.out.'.$kind) }}</x-customer.add-button>
@endif
