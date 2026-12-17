<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeStaffStatusRequest;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStaffRequest;
use App\Models\Business;
use App\Models\Location;
use App\Models\Shift;
use App\Models\Staff;
use App\Services\StaffService;
use App\Support\PortalContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PortalStaffController extends Controller
{
    public function __construct(private readonly StaffService $staffService) {}

    public function index(Request $request): View
    {
        $business = PortalContext::resolve();
        $locationIds = PortalContext::locationFilterIds();

        $paginator = $this->staffService->list($business, [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'employment_type' => $request->query('employment_type'),
            'location_id' => $request->query('location_id'),
            'location_ids' => $request->query('location_id') ? null : $locationIds,
            'per_page' => 25,
        ]);

        $locationOptions = $locationIds === null
            ? $business->locations()->orderBy('name')->get(['id', 'name'])
            : $business->locations()->whereIn('id', $locationIds)->orderBy('name')->get(['id', 'name']);

        return view('portal.staff.index', [
            'staffMembers' => $paginator,
            'locationOptions' => $locationOptions,
            'filters' => $request->only(['search', 'status', 'employment_type', 'location_id']),
        ]);
    }

    public function create(): View
    {
        $business = PortalContext::resolve();
        $locationOptions = $this->locationOptionsFor($business);

        return view('portal.staff.create', [
            'locationOptions' => $locationOptions,
            'shiftOptions' => $this->shiftOptionsFor($business),
        ]);
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        $business = PortalContext::resolve();
        $validated = $request->validated();

        // A Location Manager can only assign a new staff member to their
        // own location(s) — the create form only shows those as options,
        // but a raw POST could otherwise smuggle in locations they don't
        // manage.
        $locationIds = PortalContext::locationFilterIds();
        if ($locationIds !== null) {
            $validated['location_ids'] = array_values(array_intersect($validated['location_ids'], $locationIds));
            abort_if($validated['location_ids'] === [], 422, 'You can only assign staff to your own location(s).');
        }

        // Shift + PIN aren't part of the shared StoreStaffRequest since the
        // mobile app sets them in a separate forced step after creation
        // (lib/features/staff/staff_pin_shift_screen.dart) — the portal
        // collects them on the same page instead, but both are still
        // mandatory before a brand-new staff member can actually punch in
        // at a kiosk.
        $setup = $request->validate([
            'shift_id' => ['required', Rule::exists('shifts', 'id')->where('business_id', $business->id)],
            'pin' => ['required', 'digits:6'],
            'pin_confirmation' => ['required', 'same:pin'],
        ]);

        $staff = $this->staffService->create($business, $validated);
        $this->staffService->assignShift($staff, (int) $setup['shift_id']);
        $this->staffService->setPin($staff, $setup['pin']);

        // A Location Manager can't reach the edit page (owner/shop_admin
        // only), so redirect everyone back to the list — the new staff
        // member shows up there regardless of role.
        return redirect()->route('portal.staff.index')->with('status', "{$staff->full_name} added successfully.");
    }

    public function edit(Staff $staff): View
    {
        $business = $this->authorizeStaff($staff);
        $staff->load('locations');

        return view('portal.staff.edit', [
            'staff' => $staff,
            'locationOptions' => $this->locationOptionsFor($business),
            'shiftOptions' => $this->shiftOptionsFor($business),
        ]);
    }

    public function update(UpdateStaffRequest $request, Staff $staff): RedirectResponse
    {
        $business = $this->authorizeStaff($staff);
        $this->staffService->update($staff, $request->validated());

        $setup = $request->validate([
            'shift_id' => ['nullable', Rule::exists('shifts', 'id')->where('business_id', $business->id)],
            'pin' => ['nullable', 'digits:6'],
            'pin_confirmation' => ['required_with:pin', 'same:pin'],
        ]);

        $this->staffService->assignShift($staff, $setup['shift_id'] ? (int) $setup['shift_id'] : null);

        if (! empty($setup['pin'])) {
            // An owner/shop admin resetting a staff member's PIN from the
            // portal is already authenticated — unlike the mobile app's
            // self-service "change PIN" flow, they shouldn't need to know
            // the PIN they're replacing. Clear it first so setPin() skips
            // the current-PIN check it otherwise requires when one exists.
            $this->staffService->setPin($staff, null);
            $this->staffService->setPin($staff, $setup['pin']);
        }

        return redirect()->route('portal.staff.edit', $staff)->with('status', 'Staff member updated successfully.');
    }

    public function changeStatus(ChangeStaffStatusRequest $request, Staff $staff): RedirectResponse
    {
        $this->authorizeStaff($staff);
        $this->staffService->changeStatus($staff, $request->validated('status'));

        return redirect()->route('portal.staff.edit', $staff)->with('status', 'Staff status updated successfully.');
    }

    private function authorizeStaff(Staff $staff): Business
    {
        $business = PortalContext::resolve();

        abort_unless($staff->business_id === $business->id, 404);

        return $business;
    }

    /**
     * @return Collection<int, Location>
     */
    private function locationOptionsFor(Business $business): Collection
    {
        $locationIds = PortalContext::locationFilterIds();

        return $locationIds === null
            ? $business->locations()->orderBy('name')->get(['id', 'name'])
            : $business->locations()->whereIn('id', $locationIds)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Shift>
     */
    private function shiftOptionsFor(Business $business): Collection
    {
        return Shift::where('business_id', $business->id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
