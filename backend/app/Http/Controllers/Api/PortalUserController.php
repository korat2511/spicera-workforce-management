<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePortalUserStatusRequest;
use App\Http\Requests\StorePortalUserRequest;
use App\Http\Requests\UpdatePortalUserRequest;
use App\Http\Resources\PortalUserResource;
use App\Models\User;
use App\Services\PortalUserService;
use App\Support\ApiResponse;
use App\Support\BusinessContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalUserController extends Controller
{
    public function __construct(private readonly PortalUserService $portalUserService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizeOwner($request);
        $business = BusinessContext::resolve();

        $paginator = $this->portalUserService->list($business, [
            'search' => $request->query('search'),
            'role' => $request->query('role'),
            'location_id' => $request->query('location_id'),
            'per_page' => $request->query('per_page'),
        ]);

        return ApiResponse::paginated($paginator, PortalUserResource::class, 'portal_users', 'Portal users retrieved successfully');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorizeOwner($request);
        $business = BusinessContext::resolve();
        $user = $this->portalUserService->find($business, $id);

        return ApiResponse::success(new PortalUserResource($user), 'Portal user retrieved successfully');
    }

    public function store(StorePortalUserRequest $request): JsonResponse
    {
        $this->authorizeOwner($request);
        $business = BusinessContext::resolve();
        $user = $this->portalUserService->create($business, $request->validated());

        return ApiResponse::success(new PortalUserResource($user), 'Portal user created successfully', 201);
    }

    public function update(UpdatePortalUserRequest $request, int $id): JsonResponse
    {
        $this->authorizeOwner($request);
        $business = BusinessContext::resolve();
        $user = $this->portalUserService->find($business, $id);
        $this->forbidMutatingOwner($user);
        $user = $this->portalUserService->update($user, $request->validated());

        return ApiResponse::success(new PortalUserResource($user), 'Portal user updated successfully');
    }

    public function changeStatus(ChangePortalUserStatusRequest $request, int $id): JsonResponse
    {
        $this->authorizeOwner($request);
        $business = BusinessContext::resolve();
        $user = $this->portalUserService->find($business, $id);
        $this->forbidMutatingOwner($user);
        $user = $this->portalUserService->changeStatus($user, $request->validated('status'));

        return ApiResponse::success(new PortalUserResource($user), 'Portal user status updated successfully');
    }

    /**
     * Defensive check so a portal user could never manage other portal
     * users even if they're ever issued a Sanctum token in the future —
     * today only owners authenticate via Sanctum at all.
     */
    private function authorizeOwner(Request $request): void
    {
        abort_unless($request->user()->isOwner(), 403);
    }

    /**
     * The owner appears in this list for visibility, but can't be edited,
     * demoted, or deactivated through it — there's no portal-level
     * mechanism to manage the business's own owner account.
     */
    private function forbidMutatingOwner(User $user): void
    {
        abort_if($user->isOwner(), 403, 'The owner account cannot be modified here.');
    }
}
