<?php

namespace App\Http\Controllers\Portal\Concerns;

use App\Models\Business;
use App\Models\Staff;
use App\Support\PortalContext;
use Illuminate\Http\Request;

trait AuthorizesPortalStaffAccess
{
    /**
     * Confirms the staff member belongs to the current portal user's
     * business and, for a location manager, that the staff member is
     * assigned to at least one of their locations.
     */
    private function authorizeStaffAccess(Staff $staff, Request $request): Business
    {
        $business = PortalContext::resolve();

        abort_unless($staff->business_id === $business->id, 404);

        $user = $request->user();
        if (! $user->isOwner() && ! $user->isShopAdmin()) {
            $allowed = $staff->locations->pluck('id')->intersect($user->locations->pluck('id'))->isNotEmpty();
            abort_unless($allowed, 403);
        }

        return $business;
    }
}
