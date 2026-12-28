<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\CargoTypeActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\CargoType\CargoTypeRequest;
use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronJobCargoLine;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/** Container types and package types, one list. */
class CargoTypeController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(CargoTypeRequest $request)
    {
        if (! $request->ajax()) {
            return view('chevron.settings.cargo-types.index');
        }

        return DataTables::of(ChevronCargoType::query()->orderBy('load_type')->orderBy('sort_order')->orderBy('name'))
            ->addIndexColumn()
            ->addColumn('load_type_label', fn (ChevronCargoType $row) => ChevronJobCargoLine::LOAD_TYPES[$row->load_type] ?? $row->load_type)
            ->addColumn('status_badge', fn (ChevronCargoType $row) => $row->is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-danger">Inactive</span>')
            ->addColumn('action', function (ChevronCargoType $row) use ($request) {
                $html = '';

                if ($request->user()->hasPermission('cnf.cargo-type.edit')) {
                    $html .= '<button type="button" class="btn btn-sm btn-outline-primary btn-edit" aria-label="Edit '.e($row->name).'"
                        data-id="'.$row->id.'" data-load_type="'.e($row->load_type).'" data-name="'.e($row->name).'"
                        data-description="'.e($row->description).'" data-sort_order="'.$row->sort_order.'"
                        data-is_active="'.(int) $row->is_active.'"><i class="fa fa-edit" aria-hidden="true"></i></button> ';
                }

                if ($request->user()->hasPermission('cnf.cargo-type.delete')) {
                    $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-delete" aria-label="Delete '.e($row->name).'"
                        data-id="'.$row->id.'" data-name="'.e($row->name).'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
                }

                return $html;
            })
            ->rawColumns(['status_badge', 'action'])
            ->make(true);
    }

    public function store(CargoTypeRequest $request): JsonResponse
    {
        $values = $this->values($request);

        // Quick add on the job form sends no sort order: the new type goes to the end of its group
        if (! $request->has('sort_order')) {
            $values['sort_order'] = (int) ChevronCargoType::where('load_type', $values['load_type'])->max('sort_order') + 1;
        }

        $type = ChevronCargoType::create($values + ['created_by' => auth()->id(), 'updated_by' => auth()->id()]);

        $this->log(CargoTypeActivityEnum::CREATE, $type, ['attributes' => $this->activityLogService->values($type)]);

        return response()->json(['message' => 'Cargo type created successfully.', 'id' => $type->id, 'name' => $type->name]);
    }

    public function update(CargoTypeRequest $request, int $type): JsonResponse
    {
        $type = ChevronCargoType::findOrFail($type);
        $original = $type->getRawOriginal();

        $type->update($this->values($request) + ['updated_by' => auth()->id()]);

        $this->log(CargoTypeActivityEnum::UPDATE, $type, $this->activityLogService->changes($type, $original));

        return response()->json(['message' => 'Cargo type updated successfully.']);
    }

    public function destroy(CargoTypeRequest $request, int $type): JsonResponse
    {
        $type = ChevronCargoType::findOrFail($type);

        if ($type->cargoLines()->exists()) {
            return response()->json(['message' => $type->name.' is used on a job, so it cannot be deleted. Make it inactive instead.'], 422);
        }

        DB::transaction(function () use ($type) {
            $this->log(CargoTypeActivityEnum::DELETE, $type, ['old' => $this->activityLogService->values($type)]);

            $type->delete();
        });

        return response()->json(['message' => 'Cargo type deleted.']);
    }

    /**
     * @return array{load_type: string, name: string, description: ?string, sort_order: int, is_active: bool}
     */
    private function values(CargoTypeRequest $request): array
    {
        return [
            'load_type'   => (string) $request->input('load_type'),
            'name'        => (string) $request->input('name'),
            'description' => $request->input('description'),
            'sort_order'  => (int) $request->input('sort_order'),
            'is_active'   => $request->boolean('is_active', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(CargoTypeActivityEnum $action, ChevronCargoType $type, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_CARGO_TYPE,
            description: $action->value.' cargo type: '.$type->name,
            subject: $type,
            additionalProperties: $properties,
            event: $action->name,
        );
    }
}
