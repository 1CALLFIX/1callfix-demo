@php
    $min = fn ($s) => $s === null ? '—' : (($s < 60 ? round($s).' s' : round($s / 60, 1).' min'));
    $badge = fn ($pct, $goal) => $pct === null ? 'bg-slate-100 text-slate-500' : ($pct >= $goal ? 'bg-emerald-100 text-emerald-800' : ($pct >= $goal - 20 ? 'bg-amber-100 text-amber-900' : 'bg-red-100 text-red-800'));
    $via = ['form' => 'Typed', 'voice' => 'Spoken', 'copy' => 'Copied', 'list' => 'From our list', 'photo' => 'From a photo', 'many' => 'Add many'];
    $all = $rows[0];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Shop ease report</h1>
            <p class="mt-1 max-w-3xl text-sm text-slate-600">Is adding products easy enough for a small shop owner? Timed from opening the form to Save (photo processing and approval not counted). Only products added since 6 Dec 2026 are timed.</p>
        </div>
        <label class="text-sm"><span class="font-medium">Period</span>
            <select wire:model.live="days" class="ml-2 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="all">All time</option>
            </select>
        </label>
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border-2 border-blue-200 bg-blue-50 p-4" data-testid="target-one">
            <p class="text-sm font-semibold text-blue-900">⏱️ One product in 5 minutes</p>
            <p class="mt-2 text-3xl font-bold text-blue-950">{{ $all['one_within'] === null ? '—' : $all['one_within'].'%' }}</p>
            <p class="text-xs text-blue-900">of {{ $all['timed'] }} products within 5 min · median {{ $min($all['one_median']) }}</p>
        </div>
        <div class="rounded-2xl border-2 border-violet-200 bg-violet-50 p-4" data-testid="target-ten">
            <p class="text-sm font-semibold text-violet-900">🔟 Ten products in 15 minutes</p>
            <p class="mt-2 text-3xl font-bold text-violet-950">{{ $all['ten_within'] === null ? '—' : $all['ten_within'].'%' }}</p>
            <p class="text-xs text-violet-900">of {{ $all['ten_shops'] }} shops' first ten within 15 min · median {{ $min($all['ten_median']) }}</p>
        </div>
        <div class="rounded-2xl border-2 border-emerald-200 bg-emerald-50 p-4" data-testid="target-self">
            <p class="text-sm font-semibold text-emerald-900">🙋 90% add products without help</p>
            <p class="mt-2 text-3xl font-bold text-emerald-950">{{ $all['self'] === null ? '—' : $all['self'].'%' }}</p>
            <p class="text-xs text-emerald-900">said "I did it myself" · {{ $all['answered'] }} shops answered</p>
        </div>
    </div>

    <x-ui.card class="overflow-x-auto !p-0">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Kind of shop</th><th class="px-4 py-3 text-right">Shops</th>
                    <th class="px-4 py-3 text-right">One product (median)</th><th class="px-4 py-3 text-right">Within 5 min</th>
                    <th class="px-4 py-3 text-right">First ten (median)</th><th class="px-4 py-3 text-right">Within 15 min</th>
                    <th class="px-4 py-3 text-right">Without help</th><th class="px-4 py-3">How they added</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($rows as $r)
                    <tr @class(['font-semibold' => $r['type'] === 'all']) data-testid="ease-row-{{ $r['type'] }}">
                        <td class="px-4 py-3">{{ $r['label'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $r['shops'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $min($r['one_median']) }} <span class="text-xs font-normal text-slate-400">({{ $r['timed'] }})</span></td>
                        <td class="px-4 py-3 text-right"><span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $badge($r['one_within'], 90) }}">{{ $r['one_within'] === null ? '—' : $r['one_within'].'%' }}</span></td>
                        <td class="px-4 py-3 text-right">{{ $min($r['ten_median']) }} <span class="text-xs font-normal text-slate-400">({{ $r['ten_shops'] }})</span></td>
                        <td class="px-4 py-3 text-right"><span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $badge($r['ten_within'], 90) }}">{{ $r['ten_within'] === null ? '—' : $r['ten_within'].'%' }}</span></td>
                        <td class="px-4 py-3 text-right"><span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $badge($r['self'], 90) }}">{{ $r['self'] === null ? '—' : $r['self'].'%' }}</span> <span class="text-xs font-normal text-slate-400">({{ $r['answered'] }})</span></td>
                        <td class="px-4 py-3 text-xs font-normal text-slate-600">
                            @forelse ($r['via'] as $k => $n){{ $via[$k] ?? $k }} {{ $n }}@if (! $loop->last) · @endif @empty — @endforelse
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-ui.card>
    <p class="text-xs text-slate-500">Green: target met (90% or more). Amber: within 20 points. Red: further off. "—": nothing measured yet. A form left open over an hour is not counted. Test shops (test logins) are left out.</p>
</div>
