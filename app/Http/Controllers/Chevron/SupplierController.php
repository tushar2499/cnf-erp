<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\SupplierActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Supplier\SupplierRequest;
use App\Models\Chevron\ChevronSupplier;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class SupplierController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(SupplierRequest $request)
    {
        if (! $request->ajax()) {
            return view('chevron.settings.suppliers.index');
        }

        return DataTables::of(ChevronSupplier::query())
            ->addIndexColumn()
            ->addColumn('status_badge', fn (ChevronSupplier $row) => $row->is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-danger">Inactive</span>')
            ->addColumn('action', function (ChevronSupplier $row) use ($request) {
                $html = '';

                if ($request->user()->hasPermission('cnf.supplier.edit')) {
                    $html .= '<button type="button" class="btn btn-sm btn-outline-primary btn-edit" aria-label="Edit '.e($row->name).'"
                        data-id="'.$row->id.'" data-name="'.e($row->name).'" data-address="'.e($row->address).'"
                        data-is_active="'.(int) $row->is_active.'"><i class="fa fa-edit" aria-hidden="true"></i></button> ';
                }

                if ($request->user()->hasPermission('cnf.supplier.delete')) {
                    $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-delete" aria-label="Delete '.e($row->name).'"
                        data-id="'.$row->id.'" data-name="'.e($row->name).'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
                }

                return $html;
            })
            ->rawColumns(['status_badge', 'action'])
            ->make(true);
    }

    public function store(SupplierRequest $request): JsonResponse
    {
        $supplier = DB::transaction(function () use ($request) {
            $supplier = ChevronSupplier::create($this->values($request) + ['created_by' => auth()->id(), 'updated_by' => auth()->id()]);

            $this->log(SupplierActivityEnum::CREATE, $supplier, ['attributes' => $this->activityLogService->values($supplier)]);

            return $supplier;
        });

        return response()->json([
            'message' => 'Supplier created successfully.',
            'id'      => $supplier->id,
            'name'    => $supplier->name,
            'address' => $supplier->address,
        ]);
    }

    public function update(SupplierRequest $request, ChevronSupplier $supplier): JsonResponse
    {
        $original = $supplier->getRawOriginal();

        DB::transaction(function () use ($request, $supplier, $original) {
            $supplier->update($this->values($request) + ['updated_by' => auth()->id()]);

            $this->log(SupplierActivityEnum::UPDATE, $supplier, $this->activityLogService->changes($supplier, $original));
        });

        return response()->json(['message' => 'Supplier updated successfully.']);
    }

    public function destroy(SupplierRequest $request, ChevronSupplier $supplier): JsonResponse
    {
        if ($supplier->jobs()->exists()) {
            return response()->json(['message' => $supplier->name.' is used on a job, so it cannot be deleted. Make it inactive instead.'], 422);
        }

        DB::transaction(function () use ($supplier) {
            $this->log(SupplierActivityEnum::DELETE, $supplier, ['old' => $this->activityLogService->values($supplier)]);

            $supplier->delete();
        });

        return response()->json(['message' => 'Supplier deleted.']);
    }

    /**
     * @return array{name: string, address: ?string, is_active: bool}
     */
    private function values(SupplierRequest $request): array
    {
        return [
            'name'      => (string) $request->validated('name'),
            'address'   => $request->validated('address'),
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(SupplierActivityEnum $action, ChevronSupplier $supplier, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_SUPPLIER,
            description: $action->value.': '.$supplier->name,
            subject: $supplier,
            additionalProperties: $properties,
            event: $action->name,
        );
    }
}
