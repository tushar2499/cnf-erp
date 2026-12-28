<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ItemActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Item\DestroyItemRequest;
use App\Http\Requests\Chevron\Item\IndexItemRequest;
use App\Http\Requests\Chevron\Item\NextCodeItemRequest;
use App\Http\Requests\Chevron\Item\QuickStoreItemRequest;
use App\Http\Requests\Chevron\Item\ShowItemRequest;
use App\Http\Requests\Chevron\Item\StoreItemRequest;
use App\Http\Requests\Chevron\Item\UpdateItemRequest;
use App\Models\Chevron\ChevronItem;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Yajra\DataTables\Facades\DataTables;

class ItemController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexItemRequest $request)
    {

        if ($request->ajax()) {
            return DataTables::of(ChevronItem::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->status === 'Active'
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('po_so', fn ($r) => ($r->availability_in_po ? '<span class="badge bg-info text-dark me-1">PO</span>' : '').
                    ($r->availability_in_so ? '<span class="badge bg-primary">SO</span>' : ''))
                ->addColumn('action', function ($r) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('cnf.item.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit" data-id="'.$r->id.'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('cnf.item.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.settings.items.destroy', $r->id).'"
                            data-name="'.e($r->item_code).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'po_so', 'action'])
                ->make(true);
        }

        return view('chevron.settings.items.index', ['units' => ChevronItem::units()]);
    }

    public function show(ShowItemRequest $request, ChevronItem $item)
    {
        return response()->json($item);
    }

    public function nextCode(NextCodeItemRequest $request): JsonResponse
    {
        return response()->json(['next_code' => ChevronItem::generateItemCode()]);
    }

    public function store(StoreItemRequest $request)
    {
        $imagePath = null;

        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('chevron/items', 'public');
        }

        DB::transaction(function () use ($request, $imagePath) {
            $item = ChevronItem::create([
                'item_code'          => ChevronItem::generateItemCode(),
                'item_name'          => $request->item_name,
                'supplier'           => $request->supplier,
                'purchase_unit'      => $request->purchase_unit,
                'description'        => $request->description,
                'remarks'            => $request->remarks,
                'status'             => $request->status ?? 'Active',
                'item_price'         => $request->item_price ?? 0,
                'availability_in_po' => $request->boolean('availability_in_po', true),
                'availability_in_so' => $request->boolean('availability_in_so', true),
                'image'              => $imagePath,
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_ITEM,
                description: ItemActivityEnum::CREATE->value.': '.$item->item_code.' '.$item->item_name,
                subject: $item,
                additionalProperties: ['attributes' => $this->activityLogService->values($item)],
                event: ItemActivityEnum::CREATE->name,
            );
        });

        return response()->json(['message' => 'Item created successfully.']);
    }

    public function update(UpdateItemRequest $request, ChevronItem $item)
    {
        $imagePath = $item->image;

        if ($request->hasFile('image')) {

            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }

            $imagePath = $request->file('image')->store('chevron/items', 'public');
        }

        $original = $item->getRawOriginal();

        $item->update([
            'item_code'          => strtoupper($request->item_code),
            'item_name'          => $request->item_name,
            'supplier'           => $request->supplier,
            'purchase_unit'      => $request->purchase_unit,
            'description'        => $request->description,
            'remarks'            => $request->remarks,
            'status'             => $request->status ?? 'Active',
            'item_price'         => $request->item_price ?? 0,
            'availability_in_po' => $request->boolean('availability_in_po', true),
            'availability_in_so' => $request->boolean('availability_in_so', true),
            'image'              => $imagePath,
            'updated_by'         => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_ITEM,
            description: ItemActivityEnum::UPDATE->value.': '.$item->item_code.' '.$item->item_name,
            subject: $item,
            additionalProperties: $this->activityLogService->changes($item, $original),
            event: ItemActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Item updated successfully.']);
    }

    public function destroy(DestroyItemRequest $request, ChevronItem $item)
    {

        if ($item->image) {
            Storage::disk('public')->delete($item->image);
        }

        DB::transaction(function () use ($item) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_ITEM,
                description: ItemActivityEnum::DELETE->value.': '.$item->item_code.' '.$item->item_name,
                subject: $item,
                additionalProperties: ['old' => $this->activityLogService->values($item)],
                event: ItemActivityEnum::DELETE->name,
            );

            $item->delete();
        });

        return response()->json(['message' => 'Item deleted.']);
    }

    public function quickStore(QuickStoreItemRequest $request)
    {
        $item = DB::transaction(function () use ($request) {
            $item = ChevronItem::create([
                'item_code'          => ChevronItem::generateItemCode(),
                'item_name'          => $request->item_name,
                'purchase_unit'      => $request->purchase_unit ?? '',
                'item_price'         => $request->item_price ?? 0,
                'status'             => 'Active',
                'availability_in_po' => true,
                'availability_in_so' => true,
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_ITEM,
                description: ItemActivityEnum::CREATE->value.': '.$item->item_code.' '.$item->item_name,
                subject: $item,
                additionalProperties: ['attributes' => $this->activityLogService->values($item)],
                event: ItemActivityEnum::CREATE->name,
            );

            return $item;
        });

        return response()->json([
            'id'            => $item->id,
            'text'          => $item->item_code.' — '.$item->item_name,
            'name'          => $item->item_name,
            'purchase_unit' => $item->purchase_unit,
            'message'       => 'Item "'.$item->item_name.'" created successfully.',
        ]);
    }
}
