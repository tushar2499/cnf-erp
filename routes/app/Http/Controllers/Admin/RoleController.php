<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\RoleActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Role\CreateRoleRequest;
use App\Http\Requests\Admin\Role\DestroyRoleRequest;
use App\Http\Requests\Admin\Role\EditRoleRequest;
use App\Http\Requests\Admin\Role\IndexRoleRequest;
use App\Http\Requests\Admin\Role\ShowRoleRequest;
use App\Http\Requests\Admin\Role\StoreRoleRequest;
use App\Http\Requests\Admin\Role\UpdateRoleRequest;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Services\ActivityLogService;
use App\Services\PermissionGroupService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class RoleController extends Controller
{
    public function __construct(
        private ActivityLogService $activityLogService,
        private PermissionGroupService $permissionGroupService,
    ) {}

    public function index(IndexRoleRequest $request)
    {
        if ($request->ajax()) {
            $query = Role::with([
                'companies',
                'permissions' => fn ($q) => $q->whereNull('company_id')->select('permissions.id'),
            ])->withCount('permissions');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('companies_badges', function (Role $role) {
                    $badges = '';

                    if ($role->permissions->isNotEmpty()) {
                        $badges .= '<span class="badge me-1" style="background:#e2e8f0;color:#475569;font-size:.7rem">
                                        <i class="fa fa-gear me-1"></i>System
                                    </span>';
                    }

                    $badges .= $role->companies->map(function ($company) {
                        $color = match ($company->type) {
                            'cnf'     => 'success',
                            'freight' => 'info',
                            'trading' => 'warning',
                            default   => 'secondary',
                        };

                        return '<span class="badge bg-'.$color.' me-1">'.e($company->name).'</span>';
                    })->implode('');

                    return $badges ?: '<span class="text-muted small">—</span>';
                })
                ->filterColumn('companies_badges', function ($query, $keyword) {
                    $query->whereHas('companies', function ($q) use ($keyword) {
                        $q->where('companies.name', 'like', "%{$keyword}%");
                    });
                })
                ->addColumn('action', function (Role $role) use ($request) {
                    $html = '';
                    if ($request->user()->hasPermission('admin.roles.view')) {
                        $html .= '<a href="'.route('admin.roles.show', $role).'" class="btn btn-sm btn-outline-secondary me-1" title="View">
                                <i class="fa fa-eye"></i>
                            </a>';
                    }
                    if ($request->user()->hasPermission('admin.roles.edit')) {
                        $html .= '<a href="'.route('admin.roles.edit', $role).'" class="btn btn-sm btn-outline-primary me-1" title="Edit">
                                <i class="fa fa-edit"></i>
                            </a>';
                    }
                    if ($request->user()->hasPermission('admin.roles.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                                data-id="'.$role->id.'"
                                data-name="'.e($role->name).'"
                                data-url="'.route('admin.roles.destroy', $role).'"
                                title="Delete">
                                <i class="fa fa-trash"></i>
                            </button>';
                    }

                    return $html;
                })
                ->rawColumns(['companies_badges', 'action'])
                ->make(true);
        }

        return view('admin.roles.index');
    }

    public function show(ShowRoleRequest $request, Role $role)
    {
        $role->load(['companies', 'permissions.company']);

        $systemPermissions = $role->permissions->whereNull('company_id')->groupBy('module');
        $companyPermissions = $role->permissions->whereNotNull('company_id')->groupBy('company_id');

        return view('admin.roles.show', compact('role', 'systemPermissions', 'companyPermissions'));
    }

    public function create(CreateRoleRequest $request)
    {
        return $this->roleForm(null, []);
    }

    public function store(StoreRoleRequest $request)
    {
        $data = $request->validated();

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web', 'created_by' => auth()->id(), 'updated_by' => auth()->id()]);

        $permissionIds = $data['permission_ids'] ?? [];
        if ($permissionIds) {
            $role->permissions()->sync($permissionIds);
            $companyIds = Permission::whereIn('id', $permissionIds)->whereNotNull('company_id')->distinct()->pluck('company_id');
            $role->companies()->sync($companyIds);
        }

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::ROLE,
            description: RoleActivityEnum::CREATE->value.': '.$role->name,
            subject: $role,
            additionalProperties: array_merge_recursive(
                ['attributes' => ['name' => $role->name]],
                $this->accessChanges(['permissions' => [], 'companies' => []], $this->access($role)),
            ),
            event: RoleActivityEnum::CREATE->name,
        );

        return redirect()->route('admin.roles.index')
            ->with('success', 'Role "'.$role->name.'" created successfully.');
    }

    public function edit(EditRoleRequest $request, Role $role)
    {
        return $this->roleForm($role, $role->permissions->pluck('id')->all());
    }

    public function update(UpdateRoleRequest $request, Role $role)
    {
        $data = $request->validated();

        $original = $role->getRawOriginal();
        $before = $this->access($role);

        $role->update(['name' => $data['name'], 'updated_by' => auth()->id()]);
        // Rows or lists may be all that changed: the shown "last updated" date must still move.
        $role->touch();

        $permissionIds = $data['permission_ids'] ?? [];
        $role->permissions()->sync($permissionIds);

        $companyIds = $permissionIds
            ? Permission::whereIn('id', $permissionIds)->whereNotNull('company_id')->distinct()->pluck('company_id')
            : [];
        $role->companies()->sync($companyIds);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::ROLE,
            description: RoleActivityEnum::UPDATE->value.': '.$role->name,
            subject: $role,
            additionalProperties: array_merge_recursive(
                $this->activityLogService->changes($role, $original),
                $this->accessChanges($before, $this->access($role)),
            ),
            event: RoleActivityEnum::UPDATE->name,
        );

        return redirect()->route('admin.roles.index')
            ->with('success', 'Role "'.$role->name.'" updated successfully.');
    }

    public function destroy(DestroyRoleRequest $request, Role $role)
    {
        DB::transaction(function () use ($role) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::ROLE,
                description: RoleActivityEnum::DELETE->value.': '.$role->name,
                subject: $role,
                additionalProperties: array_merge_recursive(
                    ['old' => ['name' => $role->name]],
                    $this->accessChanges($this->access($role), ['permissions' => [], 'companies' => []]),
                ),
                event: RoleActivityEnum::DELETE->name,
            );

            $role->delete();
        });

        return response()->json(['message' => 'Role deleted successfully.']);
    }

    /**
     * What a role gives access to, by name. Company permissions carry the company,
     * because two companies may use the same permission name.
     *
     * @return array{permissions: list<string>, companies: list<string>}
     */
    private function access(Role $role): array
    {
        return [
            'permissions' => $role->permissions()->with('company')->orderBy('permissions.id')->get()
                ->map(fn (Permission $p) => $p->company ? "{$p->company->name}: {$p->name}" : $p->name)
                ->all(),
            'companies' => $role->companies()->orderBy('companies.id')->get()->pluck('name')->all(),
        ];
    }

    /**
     * @param  array{permissions: list<string>, companies: list<string>}  $before
     * @param  array{permissions: list<string>, companies: list<string>}  $after
     * @return array<string, array<string, string>>
     */
    private function accessChanges(array $before, array $after): array
    {
        return array_merge_recursive(
            $this->activityLogService->listChanges('permissions', $before['permissions'], $after['permissions']),
            $this->activityLogService->listChanges('companies', $before['companies'], $after['companies']),
        );
    }

    /**
     * @param  array<int, int>  $savedPermissions
     */
    private function roleForm(?Role $role, array $savedPermissions): View
    {
        // A form that comes back with an error keeps what was ticked, even when that is nothing.
        $selectedPermissions = session()->hasOldInput() ? (array) old('permission_ids', []) : $savedPermissions;
        $companies = $this->companiesWithPermissions();

        return view('admin.roles.form', [
            'role'                => $role,
            'companies'           => $companies,
            'selectedPermissions' => $selectedPermissions,
            'systemGroups'        => $this->permissionGroupService->build(null, $this->systemPermissions()),
            'companyGroups'       => $this->companyGroups($companies, $selectedPermissions),
        ]);
    }

    private function systemPermissions(): Collection
    {
        return Permission::whereNull('company_id')->orderBy('sorting_order')->get();
    }

    private function companiesWithPermissions(): Collection
    {
        return Company::where('is_active', true)
            ->with(['permissions' => function ($q) {
                $q->orderBy('sorting_order');
            }])
            ->get();
    }

    /**
     * Keyed by company id.
     *
     * @param  Collection<int, Company>  $companies
     * @param  array<int, int|string>  $selectedPermissions
     * @return array<int, array<string, mixed>>
     */
    private function companyGroups(Collection $companies, array $selectedPermissions): array
    {
        return $companies->mapWithKeys(fn (Company $company) => [
            $company->id => $this->permissionGroupService->build($company->type, $company->permissions, $selectedPermissions),
        ])->all();
    }
}
