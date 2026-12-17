<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\KioskDevice;
use App\Models\Location;
use App\Models\Staff;
use App\Support\PortalContext;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class PortalDashboardController extends Controller
{
    /**
     * Summary stat cards — mirrors the Flutter app's Dashboard tab
     * (lib/features/shell/main_shell_screen.dart), scoped to a Location
     * Manager's assigned location(s) the same way every other portal page is.
     */
    public function index(): View
    {
        $business = PortalContext::resolve();
        $locationIds = PortalContext::locationFilterIds();
        $timezone = $business->timezone ?? 'UTC';
        $today = CarbonImmutable::now($timezone)->startOfDay();

        $activeStaffCount = Staff::query()
            ->where('business_id', $business->id)
            ->where('status', 'active')
            ->when(
                $locationIds !== null,
                fn ($query) => $query->whereHas('locations', fn ($q) => $q->whereIn('locations.id', $locationIds)),
            )
            ->count();

        $activeLocationsCount = Location::query()
            ->where('business_id', $business->id)
            ->where('status', 'active')
            ->when($locationIds !== null, fn ($query) => $query->whereIn('id', $locationIds))
            ->count();

        $activeKioskDevicesCount = KioskDevice::query()
            ->where('business_id', $business->id)
            ->whereNull('revoked_at')
            ->when($locationIds !== null, fn ($query) => $query->whereIn('location_id', $locationIds))
            ->count();

        $checkedInTodayCount = AttendanceRecord::query()
            ->where('business_id', $business->id)
            ->where('type', AttendanceRecord::TYPE_CHECK_IN)
            ->whereBetween('recorded_at', [$today->utc(), $today->endOfDay()->utc()])
            ->when(
                $locationIds !== null,
                fn ($query) => $query->whereHas('kioskDevice', fn ($q) => $q->whereIn('location_id', $locationIds)),
            )
            ->distinct('staff_id')
            ->count('staff_id');

        return view('portal.dashboard', [
            'activeStaffCount' => $activeStaffCount,
            'activeLocationsCount' => $activeLocationsCount,
            'activeKioskDevicesCount' => $activeKioskDevicesCount,
            'checkedInTodayCount' => $checkedInTodayCount,
        ]);
    }
}
