<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\AuthorizesPortalStaffAccess;
use App\Http\Requests\Portal\PortalAddPunchRequest;
use App\Models\AttendanceRecord;
use App\Models\Staff;
use App\Services\AttendanceService;
use App\Support\AttendanceSessionPairing;
use App\Support\PortalContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PortalAttendanceController extends Controller
{
    use AuthorizesPortalStaffAccess;

    public function __construct(private readonly AttendanceService $attendanceService) {}

    /**
     * One row per staff member for the selected date — mirrors the
     * Flutter admin app's attendance roster (attendance_screen.dart):
     * every session that day, a computed status, and a photo per punch.
     */
    public function index(Request $request): View
    {
        $business = PortalContext::resolve();
        $timezone = $business->timezone ?? 'UTC';
        $locationIds = PortalContext::locationFilterIds();
        $today = CarbonImmutable::now($timezone)->startOfDay();

        $selectedDate = $request->query('date')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->query('date'), $timezone)->startOfDay()
            : $today;
        $isPastDay = $selectedDate->lessThan($today);
        $isToday = $selectedDate->isSameDay($today);

        $records = $this->attendanceService->list($business, [
            'search' => $request->query('search'),
            'date_from' => $selectedDate->toDateString(),
            'date_to' => $selectedDate->toDateString(),
            'location_id' => $request->query('location_id'),
            'location_ids' => $locationIds,
            'per_page' => 500,
        ]);
        $recordsByStaff = collect($records->items())->groupBy('staff_id');

        $staffList = Staff::query()
            ->where('business_id', $business->id)
            ->where('status', 'active')
            ->when($request->query('search'), function ($query) use ($request): void {
                $search = $request->query('search');
                $query->where(function ($q) use ($search): void {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('staff_code', 'like', "%{$search}%");
                });
            })
            ->when(
                $locationIds !== null,
                fn ($query) => $query->whereHas('locations', fn ($q) => $q->whereIn('locations.id', $locationIds)),
            )
            ->when(
                $request->query('location_id'),
                fn ($query) => $query->whereHas('locations', fn ($q) => $q->where('locations.id', $request->query('location_id'))),
            )
            ->with('locations')
            ->orderBy('first_name')
            ->get();

        $rows = $staffList->map(function (Staff $staff) use ($recordsByStaff, $selectedDate, $isPastDay, $isToday): array {
            $staffRecords = ($recordsByStaff->get($staff->id) ?? collect())->sortBy('recorded_at')->values();
            $sessions = AttendanceSessionPairing::pair($staffRecords);
            $isOnBreak = $staffRecords->isNotEmpty() && $staffRecords->last()->type === AttendanceRecord::TYPE_BREAK_START;

            return [
                'staff' => $staff,
                'sessions' => $sessions,
                'is_on_break' => $isOnBreak,
                'break_minutes' => AttendanceSessionPairing::breakMinutes($staffRecords, $isToday),
                'status' => $this->statusFor($sessions, $isOnBreak, $isPastDay, $isToday, $staff, $selectedDate),
            ];
        });

        $locationOptions = $locationIds === null
            ? $business->locations()->orderBy('name')->get(['id', 'name'])
            : $business->locations()->whereIn('id', $locationIds)->orderBy('name')->get(['id', 'name']);

        $statusCounts = [
            'present' => 0,
            'currently_working' => 0,
            'on_break' => 0,
            'missed_punch_out' => 0,
            'not_checked_in' => 0,
            'absent' => 0,
        ];
        foreach ($rows as $row) {
            if (array_key_exists($row['status'], $statusCounts)) {
                $statusCounts[$row['status']]++;
            }
        }

        return view('portal.attendance.index', [
            'rows' => $rows,
            'selectedDate' => $selectedDate,
            'today' => $today,
            'locationOptions' => $locationOptions,
            'filters' => $request->only(['search', 'location_id']),
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Mirrors `_RosterRow.status` in the Flutter app's
     * lib/features/attendance/attendance_screen.dart so the portal and the
     * mobile roster always agree.
     *
     * @param  Collection<int, array{check_in: AttendanceRecord, check_out: ?AttendanceRecord}>  $sessions
     */
    private function statusFor(Collection $sessions, bool $isOnBreak, bool $isPastDay, bool $isToday, Staff $staff, CarbonImmutable $selectedDate): string
    {
        if ($sessions->isEmpty()) {
            if ($staff->joining_date !== null && $selectedDate->lessThan($staff->joining_date->startOfDay())) {
                return 'not_applicable';
            }

            return $isPastDay ? 'absent' : 'not_checked_in';
        }

        $lastSession = $sessions->last();

        if ($isPastDay) {
            return $lastSession['check_out'] === null ? 'missed_punch_out' : 'present';
        }

        if ($isOnBreak) {
            return 'on_break';
        }

        return $lastSession['check_out'] === null ? 'currently_working' : 'present';
    }

    public function addCheckIn(Staff $staff, PortalAddPunchRequest $request): JsonResponse
    {
        $business = $this->authorizeStaffAccess($staff, $request);

        $checkInAt = CarbonImmutable::createFromFormat(
            'Y-m-d\TH:i',
            $request->validated('recorded_at'),
            $business->timezone ?? 'UTC',
        );

        $this->attendanceService->adminAddCheckIn($business, $staff, $checkInAt);

        return response()->json(['success' => true, 'message' => 'Check-in added.']);
    }

    public function addCheckOut(Staff $staff, PortalAddPunchRequest $request): JsonResponse
    {
        $business = $this->authorizeStaffAccess($staff, $request);

        $checkOutAt = CarbonImmutable::createFromFormat(
            'Y-m-d\TH:i',
            $request->validated('recorded_at'),
            $business->timezone ?? 'UTC',
        );

        $this->attendanceService->adminCheckout($business, $staff, $checkOutAt);

        return response()->json(['success' => true, 'message' => 'Check-out added.']);
    }
}
