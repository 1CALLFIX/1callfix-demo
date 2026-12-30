@props(['of' => null, 'label' => null])
{{-- ✓ Verified (owner 2026-12-30). :of = a shop, restaurant, hotel, hall or service partner: shown only when VerifiedPartner says so. --}}
@if ($of === null || \App\Support\Partners\VerifiedPartner::is($of))
    <span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white']) }} title="{{ $of ? \App\Support\SiteText::get('ui.verified_hint') : '' }}" data-testid="verified-badge">✓ {{ $label ?? \App\Support\SiteText::get('ui.verified') }}</span>
@endif
