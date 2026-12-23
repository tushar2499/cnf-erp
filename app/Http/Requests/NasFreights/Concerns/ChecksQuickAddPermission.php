<?php

namespace App\Http\Requests\NasFreights\Concerns;

use App\Models\User;

/**
 * The RFQ and booking job forms always offer "add customer" and "add overseas agent".
 * Whoever may open these forms may use them, so the add routes accept those users too.
 */
trait ChecksQuickAddPermission
{
    private function mayAdd(?User $user, string $ownPermission): bool
    {
        if (! $user) {
            return false;
        }

        return collect([
            $ownPermission,
            'freight.rfq.create', 'freight.rfq.edit',
            'freight.import-booking.create', 'freight.import-booking.edit',
        ])->contains(fn (string $permission) => $user->hasPermission($permission));
    }
}
