{{-- "Rent out your ..." on a rental page (owner 2026-12-30): the way in for owners. See App\Support\RentOut. --}}
@props(['kind', 'big' => false])
@php
    $url = \App\Support\RentOut::url($kind, auth()->user());
    [$soft, $solid] = [
        'properties' => ['bg-emerald-50 text-emerald-800 ring-emerald-200 hover:bg-emerald-100', 'bg-emerald-600 hover:bg-emerald-700'],
        'vehicles' => ['bg-sky-50 text-sky-800 ring-sky-200 hover:bg-sky-100', 'bg-sky-600 hover:bg-sky-700'],
        'halls' => ['bg-blue-50 text-blue-800 ring-blue-200 hover:bg-blue-100', 'bg-blue-600 hover:bg-blue-700'],
        'items' => ['bg-violet-50 text-violet-800 ring-violet-200 hover:bg-violet-100', 'bg-violet-600 hover:bg-violet-700'],
    ][$kind];
@endphp
@if ($url)
    <a href="{{ $url }}" data-rent-out="{{ $kind }}"
       {{ $attributes->class(['inline-flex min-h-11 items-center gap-2 rounded-full text-sm font-semibold', $big ? $solid.' px-5 text-white' : $soft.' px-4 ring-1']) }}>➕ {{ \App\Support\SiteText::get('rental.out.'.$kind) }}</a>
@endif
