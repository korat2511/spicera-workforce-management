<?php

namespace App\Support;

use App\Models\Business;

class PortalContext
{
    /**
     * The business the currently logged-in portal user belongs to. Only
     * called behind the `auth` + `portal.role` middleware, so a session
     * user is always present.
     */
    public static function resolve(): Business
    {
        return request()->user()->business;
    }

    /**
     * Location ids the current portal user's attendance/report views
     * should be restricted to, or null when unrestricted (owner/shop
     * admin see every location in the business).
     *
     * @return array<int, int>|null
     */
    public static function locationFilterIds(): ?array
    {
        $user = request()->user();

        if ($user->isOwner() || $user->isShopAdmin()) {
            return null;
        }

        return $user->locations->pluck('id')->all();
    }
}
