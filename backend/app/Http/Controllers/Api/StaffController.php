<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignStaffShiftRequest;
use App\Http\Requests\ChangeStaffStatusRequest;
use App\Http\Requests\SetStaffPinRequest;
use App\Http\Requests\StaffMonthlyReportRequest;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStaffRequest;
use App\Http\Requests\VerifyStaffPinRequest;
use App\Http\Resources\StaffResource;
use App\Services\StaffReportService;
use App\Services\StaffService;
use App\Support\ApiResponse;
use App\Support\BusinessContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    public function __construct(
        private readonly StaffService $staffService,
        private readonly StaffReportService $staffReportService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $business = BusinessContext::resolve();

        $paginator = $this->staffService->list($business, [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'employment_type' => $request->query('employment_type'),
            'location_id' => $request->query('location_id'),
            'per_page' => $request->query('per_page'),
        ]);

        return ApiResponse::paginated($paginator, StaffResource::class, 'staff', 'Staff members retrieved successfully');
    }

    public function show(int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);

        return ApiResponse::success(new StaffResource($staff), 'Staff member retrieved successfully');
    }

    public function store(StoreStaffRequest $request): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->create($business, $request->validated());

        return ApiResponse::success(new StaffResource($staff), 'Staff created successfully', 201);
    }

    public function update(UpdateStaffRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);
        $staff = $this->staffService->update($staff, $request->validated());

        return ApiResponse::success(new StaffResource($staff), 'Staff updated successfully');
    }

    public function changeStatus(ChangeStaffStatusRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);
        $staff = $this->staffService->changeStatus($staff, $request->validated('status'));

        return ApiResponse::success(new StaffResource($staff), 'Staff status updated successfully');
    }

    public function setPin(SetStaffPinRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);
        $pin = $request->validated('pin');
        $currentPin = $request->validated('current_pin');
        $staff = $this->staffService->setPin($staff, $pin, $currentPin);

        $message = $pin === null ? 'Staff PIN reset successfully' : 'Staff PIN set successfully';

        return ApiResponse::success(new StaffResource($staff), $message);
    }

    public function verifyPin(VerifyStaffPinRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);
        $matches = $this->staffService->verifyPin($staff, $request->validated('pin'));

        return ApiResponse::success(['matches' => $matches], 'PIN verification complete');
    }

    public function assignShift(AssignStaffShiftRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);
        $staff = $this->staffService->assignShift($staff, $request->validated('shift_id'));

        return ApiResponse::success(new StaffResource($staff), 'Shift assigned successfully');
    }

    public function monthlyReport(StaffMonthlyReportRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $staff = $this->staffService->find($business, $id);
        $anchorDate = CarbonImmutable::createFromFormat('Y-m-d', $request->validated('date'), $business->timezone ?? 'UTC');
        $period = $request->validated('period') ?? 'month';

        $report = $this->staffReportService->report($business, $staff, $period, $anchorDate);

        return ApiResponse::success($report, 'Report retrieved successfully');
    }
}
