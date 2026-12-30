<?php

namespace App\Services;

use App\Livewire\PartnerPage\Leads;
use App\Models\AdminInboxItem;
use App\Models\FieldWorker;
use App\Models\JobApplication;
use App\Models\KycSupportRequest;
use App\Models\PartnerLead;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Admin → Messages & Alerts → Inbox. Owner 2026-11-30: "whatever notification we receive it should be shown from
 * Alerts tab" — a franchise enquiry from Agra sat in Partner leads with nobody told. Every incoming request and every
 * critical alert is written here, at the moment it happens, for each admin allowed to open the page it belongs to
 * (the same permission and area that page itself checks). The pages stay where they are; the Inbox links to them.
 *
 * Best-effort: a failure here is logged and never breaks the form or job that raised the event.
 */
class AdminInbox
{
    /** kind => [label, icon, tone classes]. Each kind its own colour and icon (ease-of-use rule). */
    public const KINDS = [
        'franchise_enquiry' => ['Franchise enquiry', '🏢', 'bg-violet-50 border-violet-300 text-violet-900'],
        'callback_request' => ['Asked for a call', '📞', 'bg-amber-50 border-amber-300 text-amber-900'],
        'partner_lead' => ['Partner lead', '🤝', 'bg-sky-50 border-sky-300 text-sky-900'],
        'partner_documents' => ['Documents to check', '📄', 'bg-blue-50 border-blue-300 text-blue-900'],
        'rental_to_check' => ['Rental to check', '🏠', 'bg-lime-50 border-lime-300 text-lime-900'],
        'kyc_support' => ['KYC support request', '🛡️', 'bg-teal-50 border-teal-300 text-teal-900'],
        'job_application' => ['Job application', '💼', 'bg-emerald-50 border-emerald-300 text-emerald-900'],
        'system_alert' => ['System alert', '⚠️', 'bg-rose-50 border-rose-300 text-rose-900'],
        'system_ok' => ['Working again', '✅', 'bg-green-50 border-green-300 text-green-900'],
    ];

    /**
     * Writes one Inbox row for every active admin (Super Admin or anyone with a role) for whom $eligible() is true.
     *
     * @param  callable(User): bool  $eligible
     * @return int rows written
     */
    public function deliver(string $kind, string $title, ?string $body, string $route, array $params, ?string $city, ?Model $subject, callable $eligible): int
    {
        try {
            $url = route($route, $params, false);
            $now = now();
            $rows = [];

            User::query()
                ->where('status', '!=', 'suspended')
                ->where(fn ($q) => $q->where('role', 'super_admin')->orWhereHas('roleAssignments'))
                ->chunkById(200, function ($admins) use (&$rows, $eligible, $kind, $title, $body, $route, $url, $city, $subject, $now) {
                    foreach ($admins as $admin) {
                        try {
                            if (! $eligible($admin)) {
                                continue;
                            }
                        } catch (\Throwable $e) {
                            continue;
                        }
                        $rows[] = [
                            'user_id' => $admin->id, 'kind' => $kind, 'title' => mb_substr($title, 0, 191), 'body' => $body,
                            'route' => $route, 'url' => mb_substr($url, 0, 500), 'city' => $city !== null && $city !== '' ? mb_substr($city, 0, 120) : null,
                            'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(),
                            'read_at' => null, 'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                });

            foreach (array_chunk($rows, 200) as $chunk) {
                AdminInboxItem::insert($chunk);
            }

            return count($rows);
        } catch (\Throwable $e) {
            Log::warning('AdminInbox: could not write an inbox item.', ['kind' => $kind, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * Someone applied on /partners (any role, franchise owners too) or a partner tapped "Help me join". A franchise
     * enquiry also emails and pushes the Super Admins (Alert Emails → "New franchise enquiry").
     */
    public function partnerLead(PartnerLead $lead): void
    {
        $role = Leads::roleNames()[$lead->role] ?? $lead->role;
        $where = $lead->city ? " · {$lead->city}" : '';
        [$kind, $title, $body] = match (true) {
            $lead->source === 'help_me_join' => ['callback_request', "{$lead->name} asked for a call", "{$role}{$where} · {$lead->phone}. Call them back to help them go live."],
            $lead->role === 'franchise' => ['franchise_enquiry', "New franchise enquiry: {$lead->name}".($lead->city ? " ({$lead->city})" : ''), "Wants a 1CallFix franchise{$where} · {$lead->phone}. Call them soon."],
            default => ['partner_lead', "New partner lead: {$lead->name}", "{$role}{$where} · {$lead->phone}."],
        };

        $this->deliver($kind, $title, $body, 'admin.partner-leads.index', [], $lead->city, $lead,
            fn (User $admin) => $admin->hasPermission('partner_page.manage'));

        if ($kind === 'franchise_enquiry') {
            rescue(fn () => app(AdminOpsAlertService::class)->franchiseEnquiry($lead), report: true);
        }
    }

    /** A partner's last required document arrived: someone needs to check them (Admin → Partners, Needs review). */
    public function partnerDocumentsIn(Provider|FieldWorker $partner): void
    {
        $partner->loadMissing('franchise.city', 'user');
        $isRider = $partner instanceof FieldWorker;
        $permission = $isRider ? 'workers.view' : 'providers.view';
        $scope = array_filter([
            'zone_id' => $partner->zone_id, 'franchise_id' => $partner->franchise_id,
            'city_id' => $partner->franchise?->city_id, 'country_id' => $partner->franchise?->country_id,
        ]);
        $name = $partner->user?->name ?? 'A partner';
        $city = $partner->franchise?->city?->name;

        // Already approved and asked for one again: they are not in Needs review, so open the partner itself.
        if ($partner->kyc_status === 'approved') {
            $this->deliver('partner_documents', "{$name} sent a document again", ($isRider ? 'Delivery rider' : 'Business').($city ? " · {$city}" : '').'. Open it and check.',
                $isRider ? 'admin.workers.show' : 'admin.providers.show', [$isRider ? 'workerId' : 'providerId' => $partner->id], $city, $partner,
                fn (User $admin) => $admin->hasPermission($permission, $scope));

            return;
        }

        $this->deliver('partner_documents', "{$name} sent all documents", ($isRider ? 'Delivery rider' : 'Business').($city ? " · {$city}" : '').'. Check them in Partners → Needs review.',
            'admin.partners.index', ['tab' => $isRider ? 'people' : 'businesses'], $city, $partner,
            fn (User $admin) => $admin->hasPermission($permission, $scope));
    }

    /** An owner sent a property, function hall or vehicle for checking (owner 2026-12-30: anyone can add one). */
    public function rentalToCheck(\App\Models\HouseListing|\App\Models\Hall|\App\Models\VehicleListing $rental): void
    {
        [$what, $route, $permission] = match (true) {
            $rental instanceof \App\Models\Hall => ['Function hall', 'admin.halls.index', 'halls.manage'],
            $rental instanceof \App\Models\VehicleListing => ['Vehicle for rent', 'admin.vehicle-listings.index', 'vehicle_listings.manage'],
            default => ['Property for rent', 'admin.homes.index', 'homes.manage'],
        };
        $rental->loadMissing('franchise.city', 'provider.user');
        $scope = $rental->scope();
        $this->deliver('rental_to_check', "{$what} to check: ".($rental->name ?? $rental->title), trim(($rental->provider?->user?->name ?? 'An owner').' · '.$rental->contact_phone, ' ·').'. Look at the photos and price, then approve.',
            $route, [], $rental->franchise?->city?->name, $rental, fn (User $admin) => $admin->hasPermission($permission, $scope));
    }

    /** A franchise asked Head Office to look at a partner's KYC / withdrawal restriction: deciders are told. */
    public function kycSupportRequest(KycSupportRequest $request): void
    {
        $request->loadMissing('provider.user', 'franchise.city');
        $scope = array_filter(['franchise_id' => $request->franchise_id, 'city_id' => $request->franchise?->city_id, 'country_id' => $request->franchise?->country_id]);
        $city = $request->franchise?->city?->name;

        $this->deliver('kyc_support', 'KYC support request: '.($request->provider?->user?->name ?? 'partner #'.$request->provider_id),
            ucfirst((string) $request->urgency).' urgency'.($city ? " · {$city}" : '').'. '.mb_strimwidth((string) $request->reason, 0, 160, '…'),
            'admin.kyc.support-requests.index', [], $city, $request,
            fn (User $admin) => $admin->hasPermission('kyc.support_requests.decide', $scope));
    }

    public function jobApplication(JobApplication $application): void
    {
        $application->loadMissing('opening');
        $for = $application->opening?->title ?? 'General application';

        $this->deliver('job_application', "New job application: {$application->name}", "{$for} · {$application->city} · {$application->phone}.",
            'admin.careers.applications', [], $application->city, $application,
            fn (User $admin) => $admin->hasPermission('careers.manage'));
    }

    /** Unread count per admin page route, for the menu badges (one query). */
    public function unreadByRoute(User $user): array
    {
        try {
            return AdminInboxItem::query()->where('user_id', $user->id)->unread()
                ->selectRaw('route, count(*) as n')->groupBy('route')->pluck('n', 'route')
                ->map(fn ($n) => (int) $n)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Opening a page counts as seeing its Inbox items (same route and the same path, query ignored). */
    public function markSeen(User $user, string $route, string $path): int
    {
        try {
            $path = '/'.ltrim($path, '/');

            $ids = AdminInboxItem::query()->where('user_id', $user->id)->unread()->where('route', $route)->get(['id', 'url'])
                ->filter(fn ($item) => parse_url($item->url, PHP_URL_PATH) === $path)->pluck('id');

            return $ids->isEmpty() ? 0 : AdminInboxItem::whereIn('id', $ids)->update(['read_at' => now()]);
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
