<?php

namespace App\Actions;

use App\Models\Provider;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\ActivityLogger;

/**
 * The one way staff change which service categories a partner is offered jobs for (providers.skills, what
 * DispatchService::hasSkill() matches). Used by the partner's own page and by "Change services". Every real change is
 * logged with the old and new names.
 */
class ChangePartnerServicesAction
{
    /** Same boundary as reviewing the partner: providers.review_kyc in the partner's own zone or franchise. */
    public static function allowed(User $staff, Provider $partner): bool
    {
        return $staff->hasPermission('providers.review_kyc', array_filter([
            'zone_id' => $partner->zone_id,
            'franchise_id' => $partner->franchise_id,
        ]));
    }

    /**
     * Unknown and switched-off categories are dropped: the ids come from the browser.
     *
     * @param  array<int|string>  $categoryIds
     * @return list<int> what was saved
     */
    public function handle(User $staff, Provider $partner, array $categoryIds): array
    {
        abort_unless(self::allowed($staff, $partner), 403, 'You do not have permission to change this partner\'s services.');

        $before = array_map('intval', $partner->skills ?? []);
        $after = ServiceCategory::whereIn('id', array_map('intval', $categoryIds))->assignableByStaff()
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        $partner->update(['skills' => $after]);

        if (array_diff($before, $after) !== [] || array_diff($after, $before) !== []) {
            $names = ServiceCategory::withTrashed()->whereIn('id', array_merge($before, $after))->pluck('name', 'id');
            $list = fn (array $ids) => array_values(array_map(fn ($id) => $names[$id] ?? '#'.$id, $ids));
            ActivityLogger::logModel($staff, $partner, 'Partner services changed', ['before' => $list($before), 'after' => $list($after)]);
        }

        return $after;
    }
}
