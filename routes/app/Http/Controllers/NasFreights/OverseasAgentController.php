<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\OverseasAgentActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\OverseasAgent\DestroyOverseasAgentRequest;
use App\Http\Requests\NasFreights\OverseasAgent\IndexOverseasAgentRequest;
use App\Http\Requests\NasFreights\OverseasAgent\StoreOverseasAgentRequest;
use App\Http\Requests\NasFreights\OverseasAgent\UpdateOverseasAgentRequest;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class OverseasAgentController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexOverseasAgentRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasFreightsOverseasAgent::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Inactive</span>')
                ->addColumn('action', fn ($r) => '
                    <button class="btn btn-sm btn-outline-primary btn-edit"
                        data-id="'.$r->id.'"
                        data-agent_code="'.e($r->agent_code).'"
                        data-name="'.e($r->name).'"
                        data-country="'.e($r->country).'"
                        data-city="'.e($r->city).'"
                        data-address="'.e($r->address).'"
                        data-contact_person="'.e($r->contact_person).'"
                        data-designation="'.e($r->designation).'"
                        data-email="'.e($r->email).'"
                        data-phone="'.e($r->phone).'"
                        data-mobile="'.e($r->mobile).'"
                        data-payment_terms="'.e($r->payment_terms).'"
                        data-remarks="'.e($r->remarks).'"
                        data-is_active="'.(int) $r->is_active.'">
                        <i class="fa fa-edit"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger btn-delete"
                        data-url="'.route('nas-freights.settings.overseas-agents.destroy', $r->id).'"
                        data-name="'.e($r->name).'">
                        <i class="fa fa-trash"></i>
                    </button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.settings.overseas-agents.index');
    }

    public function store(StoreOverseasAgentRequest $request)
    {
        $overseasAgent = NasFreightsOverseasAgent::create([
            'agent_code'     => NasFreightsOverseasAgent::generateCode(),
            'name'           => $request->name,
            'country'        => $request->country,
            'city'           => $request->city,
            'address'        => $request->address,
            'contact_person' => $request->contact_person,
            'designation'    => $request->designation,
            'email'          => $request->email,
            'phone'          => $request->phone,
            'mobile'         => $request->mobile,
            'payment_terms'  => $request->payment_terms,
            'remarks'        => $request->remarks,
            'is_active'      => $request->boolean('is_active', true),
            'created_by'     => auth()->id(),
            'updated_by'     => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_OVERSEAS_AGENT,
            description: OverseasAgentActivityEnum::CREATE->value.': '.$overseasAgent->name,
            subject: $overseasAgent,
            additionalProperties: ['attributes' => $this->activityLogService->values($overseasAgent)],
            event: OverseasAgentActivityEnum::CREATE->name,
        );

        return response()->json([
            'message' => 'Overseas agent created.',
            'id'      => $overseasAgent->id,
            'text'    => $overseasAgent->agent_code.' — '.$overseasAgent->name.' ('.$overseasAgent->country.')',
        ]);
    }

    public function update(UpdateOverseasAgentRequest $request, NasFreightsOverseasAgent $overseasAgent)
    {
        $original = $overseasAgent->getRawOriginal();

        $overseasAgent->update([
            'name'           => $request->name,
            'country'        => $request->country,
            'city'           => $request->city,
            'address'        => $request->address,
            'contact_person' => $request->contact_person,
            'designation'    => $request->designation,
            'email'          => $request->email,
            'phone'          => $request->phone,
            'mobile'         => $request->mobile,
            'payment_terms'  => $request->payment_terms,
            'remarks'        => $request->remarks,
            'is_active'      => $request->boolean('is_active', true),
            'updated_by'     => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_OVERSEAS_AGENT,
            description: OverseasAgentActivityEnum::UPDATE->value.': '.$overseasAgent->name,
            subject: $overseasAgent,
            additionalProperties: $this->activityLogService->changes($overseasAgent, $original),
            event: OverseasAgentActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Overseas agent updated.']);
    }

    public function destroy(DestroyOverseasAgentRequest $request, NasFreightsOverseasAgent $overseasAgent)
    {
        DB::transaction(function () use ($overseasAgent) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_OVERSEAS_AGENT,
                description: OverseasAgentActivityEnum::DELETE->value.': '.$overseasAgent->name,
                subject: $overseasAgent,
                additionalProperties: ['old' => $this->activityLogService->values($overseasAgent)],
                event: OverseasAgentActivityEnum::DELETE->name,
            );

            $overseasAgent->delete();
        });

        return response()->json(['message' => 'Overseas agent deleted.']);
    }
}
