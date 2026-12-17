<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeLocationStatusRequest;
use App\Http\Requests\StoreLocationRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Models\Location;
use App\Services\LocationService;
use App\Support\PortalContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PortalLocationController extends Controller
{
    public function __construct(private readonly LocationService $locationService) {}

    public function index(Request $request): View
    {
        $business = PortalContext::resolve();

        $locations = $this->locationService->list($business, [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
        ]);

        return view('portal.locations.index', [
            'locations' => $locations,
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        $business = PortalContext::resolve();
        $this->locationService->create($business, $request->validated());

        return redirect()->route('portal.locations.index')->with('status', 'Location created successfully.');
    }

    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse
    {
        $this->authorizeLocation($location);
        $this->locationService->update($location, $request->validated());

        return redirect()->route('portal.locations.index')->with('status', 'Location updated successfully.');
    }

    public function changeStatus(ChangeLocationStatusRequest $request, Location $location): RedirectResponse
    {
        $this->authorizeLocation($location);
        $this->locationService->changeStatus($location, $request->validated('status'));

        return redirect()->route('portal.locations.index')->with('status', 'Location status updated successfully.');
    }

    private function authorizeLocation(Location $location): void
    {
        $business = PortalContext::resolve();

        abort_unless($location->business_id === $business->id, 404);
    }
}
