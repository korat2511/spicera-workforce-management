<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeLocationStatusRequest;
use App\Http\Requests\StoreLocationRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Http\Resources\LocationResource;
use App\Services\LocationService;
use App\Support\ApiResponse;
use App\Support\BusinessContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function __construct(private readonly LocationService $locationService) {}

    public function index(Request $request): JsonResponse
    {
        $business = BusinessContext::resolve();

        $locations = $this->locationService->list($business, [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
        ]);

        return ApiResponse::success(
            LocationResource::collection($locations),
            'Locations retrieved successfully',
        );
    }

    public function show(int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $location = $this->locationService->find($business, $id);

        return ApiResponse::success(new LocationResource($location), 'Location retrieved successfully');
    }

    public function store(StoreLocationRequest $request): JsonResponse
    {
        $business = BusinessContext::resolve();
        $location = $this->locationService->create($business, $request->validated());

        return ApiResponse::success(new LocationResource($location), 'Location created successfully', 201);
    }

    public function update(UpdateLocationRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $location = $this->locationService->find($business, $id);
        $location = $this->locationService->update($location, $request->validated());

        return ApiResponse::success(new LocationResource($location), 'Location updated successfully');
    }

    public function changeStatus(ChangeLocationStatusRequest $request, int $id): JsonResponse
    {
        $business = BusinessContext::resolve();
        $location = $this->locationService->find($business, $id);
        $location = $this->locationService->changeStatus($location, $request->validated('status'));

        return ApiResponse::success(new LocationResource($location), 'Location status updated successfully');
    }
}
