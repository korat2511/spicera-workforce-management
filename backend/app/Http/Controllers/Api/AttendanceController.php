<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminCheckoutRequest;
use App\Http\Requests\AttendanceBreakRequest;
use App\Http\Requests\AttendancePunchRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\Business;
use App\Models\KioskDevice;
use App\Models\Staff;
use App\Services\AttendanceService;
use App\Services\StaffService;
use App\Support\ApiResponse;
use App\Support\BusinessContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly StaffService $staffService,
    ) {}

    public function punch(AttendancePunchRequest $request): JsonResponse
    {
        [$business, $staff, $device] = $this->resolveStaffByPin($request);

        $record = $this->attendanceService->punch($business, $staff, $request->file('photo'), $device);

        return ApiResponse::success(new AttendanceRecordResource($record), 'Attendance recorded successfully', 201);
    }

    public function breakStart(AttendanceBreakRequest $request): JsonResponse
    {
        [$business, $staff, $device] = $this->resolveStaffByPin($request);

        $record = $this->attendanceService->startBreak($business, $staff, $device);

        return ApiResponse::success(new AttendanceRecordResource($record), 'Break started', 201);
    }

    public function breakEnd(AttendanceBreakRequest $request): JsonResponse
    {
        [$business, $staff, $device] = $this->resolveStaffByPin($request);

        $record = $this->attendanceService->endBreak($business, $staff, $device);

        return ApiResponse::success(new AttendanceRecordResource($record), 'Break ended', 201);
    }

    /**
     * Shared by punch/breakStart/breakEnd: resolves the business, the kiosk
     * device attached by the `kiosk` middleware, and the staff member whose
     * PIN was submitted (location-scoped to the device's location).
     *
     * @return array{0: Business, 1: Staff, 2: ?KioskDevice}
     */
    private function resolveStaffByPin(AttendancePunchRequest|AttendanceBreakRequest $request): array
    {
        $business = BusinessContext::resolve();

        /** @var KioskDevice|null $device */
        $device = $request->attributes->get('kioskDevice');

        $staff = $this->attendanceService->findStaffByPin($business, $request->validated('pin'), $device?->location_id);

        if (! $staff) {
            throw ValidationException::withMessages([
                'pin' => ['Invalid PIN. Please try again.'],
            ]);
        }

        return [$business, $staff, $device];
    }

    public function index(Request $request): JsonResponse
    {
        $business = BusinessContext::resolve();

        $paginator = $this->attendanceService->list($business, [
            'search' => $request->query('search'),
            'staff_id' => $request->query('staff_id'),
            'status' => $request->query('status'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'location_id' => $request->query('location_id'),
            'per_page' => $request->query('per_page'),
        ]);

        return ApiResponse::paginated($paginator, AttendanceRecordResource::class, 'attendance', 'Attendance records retrieved successfully');
    }

    public function adminCheckout(AdminCheckoutRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);
        $checkoutAt = CarbonImmutable::createFromFormat(
            'Y-m-d H:i',
            $request->validated('recorded_at'),
            $business->timezone ?? 'UTC',
        );

        $record = $this->attendanceService->adminCheckout($business, $staff, $checkoutAt);

        return ApiResponse::success(new AttendanceRecordResource($record), 'Check-out recorded successfully', 201);
    }
}
