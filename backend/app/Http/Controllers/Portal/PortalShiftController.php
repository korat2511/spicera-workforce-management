<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Support\PortalContext;
use Illuminate\View\View;

class PortalShiftController extends Controller
{
    /**
     * View-only shift list — mirrors the Flutter app's Shifts tab
     * (lib/features/shifts/shifts_screen.dart) without the create/edit/
     * assign-staff actions, which stay Flutter-only for now.
     */
    public function index(): View
    {
        $business = PortalContext::resolve();

        $shifts = Shift::query()
            ->where('business_id', $business->id)
            ->withCount('staff')
            ->orderBy('name')
            ->get();

        return view('portal.shifts.index', ['shifts' => $shifts]);
    }
}
