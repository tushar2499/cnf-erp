<?php

namespace App\Http\Requests\Admin\ActivityLog;

use App\Http\Requests\ActivityLogFilterRequest;

class IndexActivityLogRequest extends ActivityLogFilterRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.activity-logs.list');
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view the activity log.');
    }
}
