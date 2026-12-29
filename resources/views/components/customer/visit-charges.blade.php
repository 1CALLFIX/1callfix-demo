@props(['minimum' => 0, 'distance' => 0, 'km' => null, 'currencySymbol' => '₹', 'hint' => false])
{{-- Rows for a price list (inside a <dl>): the small-job minimum and the distance charge (App\Services\VisitCharges). --}}
@if ((float) $minimum > 0)
    <div class="flex justify-between gap-3" data-testid="minimum-topup">
        <dt class="text-slate-600">{{ \App\Support\SiteText::get('charges.minimum') }}
            @if ($hint)<span class="block text-xs text-emerald-700">{{ \App\Support\SiteText::get('charges.minimum_hint', ['amount' => $currencySymbol.number_format((float) $minimum)]) }}</span>@endif
        </dt>
        <dd class="shrink-0">+{{ $currencySymbol }}{{ number_format((float) $minimum, 2) }}</dd>
    </div>
@endif
@if ((float) $distance > 0)
    <div class="flex justify-between gap-3" data-testid="distance-charge">
        <dt class="text-slate-600">{{ \App\Support\SiteText::get('charges.distance', ['km' => $km === null ? '' : rtrim(rtrim(number_format((float) $km, 1), '0'), '.')]) }}</dt>
        <dd class="shrink-0">+{{ $currencySymbol }}{{ number_format((float) $distance, 2) }}</dd>
    </div>
@endif
