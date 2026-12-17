<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePortalUserStatusRequest;
use App\Http\Requests\StorePortalUserRequest;
use App\Http\Requests\UpdatePortalUserRequest;
use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use App\Services\PortalUserService;
use App\Support\PortalContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PortalTeamMemberController extends Controller
{
    public function __construct(private readonly PortalUserService $portalUserService) {}

    /**
     * Mirrors the Flutter app's "Team Access" screen
     * (lib/features/portal_users/portal_users_screen.dart) — the business
     * owner shows up here too, read-only, so it's clear who's actually
     * running the business alongside the shop admins and location managers
     * delegated to.
     */
    public function index(): View
    {
        $business = PortalContext::resolve();

        $teamMembers = $this->portalUserService->list($business, ['per_page' => 100]);

        return view('portal.team-members.index', ['teamMembers' => $teamMembers]);
    }

    public function create(): View
    {
        $business = PortalContext::resolve();

        return view('portal.team-members.create', [
            'locationOptions' => $this->locationOptionsFor($business),
        ]);
    }

    public function store(StorePortalUserRequest $request): RedirectResponse
    {
        $business = PortalContext::resolve();
        $user = $this->portalUserService->create($business, $request->validated());

        return redirect()->route('portal.team-members.index')->with('status', "{$user->name} added successfully.");
    }

    public function edit(int $id): View
    {
        $business = PortalContext::resolve();
        $teamMember = $this->portalUserService->find($business, $id);
        $this->forbidMutatingOwner($teamMember);

        return view('portal.team-members.edit', [
            'teamMember' => $teamMember,
            'locationOptions' => $this->locationOptionsFor($business),
        ]);
    }

    public function update(UpdatePortalUserRequest $request, int $id): RedirectResponse
    {
        $business = PortalContext::resolve();
        $teamMember = $this->portalUserService->find($business, $id);
        $this->forbidMutatingOwner($teamMember);
        $this->portalUserService->update($teamMember, $request->validated());

        return redirect()->route('portal.team-members.edit', $id)->with('status', 'Team member updated successfully.');
    }

    public function changeStatus(ChangePortalUserStatusRequest $request, int $id): RedirectResponse
    {
        $business = PortalContext::resolve();
        $teamMember = $this->portalUserService->find($business, $id);
        $this->forbidMutatingOwner($teamMember);
        $this->portalUserService->changeStatus($teamMember, $request->validated('status'));

        return redirect()->route('portal.team-members.index')->with('status', 'Team member status updated successfully.');
    }

    /**
     * The owner appears in the list for visibility, but can't be edited,
     * demoted, or deactivated through it — mirrors the API guard in
     * Api\PortalUserController.
     */
    private function forbidMutatingOwner(User $teamMember): void
    {
        abort_if($teamMember->isOwner(), 403, 'The owner account cannot be modified here.');
    }

    /**
     * @return Collection<int, Location>
     */
    private function locationOptionsFor(Business $business): Collection
    {
        return $business->locations()->orderBy('name')->get(['id', 'name']);
    }
}
