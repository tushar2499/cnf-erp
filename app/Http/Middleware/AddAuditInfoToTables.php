<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every row of a server-side table the names of who created and last updated it, for the edit
 * dialogs (shared/audit/_modal-script). Only rows that carry the audit columns get them, so only
 * names belonging to records the user is already listing are sent.
 */
class AddAuditInfoToTables
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->ajax() || ! $request->has('draw') || ! $response instanceof JsonResponse || ! $request->user()) {
            return $response;
        }

        // Objects stay objects, so nothing else in the payload changes shape.
        $payload = $response->getData();

        if (! is_array($payload->data ?? null)) {
            return $response;
        }

        $rows = collect($payload->data)->filter(fn (mixed $row) => is_object($row) && property_exists($row, 'updated_by'));

        if ($rows->isEmpty()) {
            return $response;
        }

        $ids = $rows->flatMap(fn (object $row) => [$row->created_by ?? null, $row->updated_by])->filter(fn (mixed $id) => is_numeric($id))->unique();
        $names = User::whereIn('id', $ids)->pluck('name', 'id');

        $rows->each(function (object $row) use ($names) {
            $row->audit_info = User::describeAudit(
                $names->get($row->created_by ?? 0),
                $row->created_at ?? null,
                $names->get($row->updated_by ?? 0),
                $row->updated_at ?? null,
            );
        });

        return $response->setData($payload);
    }
}
