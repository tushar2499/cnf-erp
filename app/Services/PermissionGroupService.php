<?php

namespace App\Services;

use App\Models\Permission;
use Illuminate\Support\Collection;

/**
 * Arranges the permissions of one company the way the role form shows them: module rows,
 * grouped by the businesses that use them (config/permission_businesses.php).
 */
class PermissionGroupService
{
    private const ALL_LABEL = 'All businesses';

    /**
     * A company type without businesses gets one group without a label.
     *
     * @param  Collection<int, Permission>  $permissions
     * @param  array<int, int|string>  $selectedIds
     * @return array{
     *     businesses: array<string, string>,
     *     active: ?string,
     *     groups: Collection<int, array{key: string, label: ?string, businesses: list<string>, always_shown: bool, modules: Collection<string, Collection<int, Permission>>}>
     * }
     */
    public function build(?string $companyType, Collection $permissions, array $selectedIds = []): array
    {
        $config = $companyType === null ? [] : config("permission_businesses.{$companyType}", []);
        $businesses = $config['businesses'] ?? [];
        $groups = $this->groups($businesses, $config['modules'] ?? [], $permissions);

        return [
            'businesses' => $businesses,
            'active'     => $this->active(array_keys($businesses), $groups, $selectedIds),
            'groups'     => $groups,
        ];
    }

    /**
     * Groups follow the first appearance of their modules in the config. The group of
     * every business is always last.
     *
     * @param  array<string, string>  $businesses
     * @param  array<string, list<string>>  $listed
     * @param  Collection<int, Permission>  $permissions
     */
    private function groups(array $businesses, array $listed, Collection $permissions): Collection
    {
        $all = array_keys($businesses);
        $modules = $permissions->sortBy('sorting_order')->groupBy('module')->toBase();
        // A module the config does not know counts as used by every business.
        $usedBy = fn (string $module): array => array_values(array_intersect($all, $listed[$module] ?? $all));

        return collect($listed)->keys()
            ->intersect($modules->keys())
            ->merge($modules->keys()->diff(array_keys($listed)))
            ->groupBy(fn (string $module) => implode('-', $usedBy($module)))
            ->map(function (Collection $names) use ($businesses, $all, $modules, $usedBy): array {
                $groupBusinesses = $usedBy($names->first());
                $alwaysShown = $groupBusinesses === $all;

                return [
                    'key'          => $alwaysShown ? 'all' : implode('-', $groupBusinesses),
                    'label'        => match (true) {
                        $all === []  => null,
                        $alwaysShown => self::ALL_LABEL,
                        default      => implode(' + ', array_map(fn (string $key) => $businesses[$key], $groupBusinesses)),
                    },
                    'businesses'   => $groupBusinesses,
                    'always_shown' => $alwaysShown,
                    'modules'      => $names->mapWithKeys(fn (string $name) => [$name => $modules[$name]]),
                ];
            })
            ->sortBy('always_shown')
            ->values();
    }

    /**
     * The business tab that opens first: that of a ticked permission, a business's own
     * group before a shared one, else the first business.
     *
     * @param  list<string>  $all
     * @param  array<int, int|string>  $selectedIds
     */
    private function active(array $all, Collection $groups, array $selectedIds): ?string
    {
        $group = $groups->reject(fn (array $group) => $group['always_shown'])
            ->filter(fn (array $group) => $group['modules']->flatten()->pluck('id')->intersect($selectedIds)->isNotEmpty())
            ->sortBy(fn (array $group) => count($group['businesses']))
            ->first();

        return $group['businesses'][0] ?? $all[0] ?? null;
    }
}
