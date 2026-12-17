<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PortalUserService
{
    /**
     * @param  array{search?: ?string, role?: ?string, location_id?: ?int, per_page?: ?int}  $filters
     */
    public function list(Business $business, array $filters): LengthAwarePaginator
    {
        // Includes the owner, read-only here, so "Team Access"/"Team
        // Members" shows who's actually running the business alongside the
        // shop admins and location managers they've delegated to — the
        // owner just can't be edited, demoted, or deactivated through this
        // service (see PortalUserController::authorizeMutable()).
        $query = User::query()
            ->with('locations')
            ->where('business_id', $business->id)
            ->whereIn('role', [User::ROLE_OWNER, User::ROLE_SHOP_ADMIN, User::ROLE_LOCATION_MANAGER]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (! empty($filters['location_id'])) {
            $query->whereHas('locations', fn ($q) => $q->where('locations.id', $filters['location_id']));
        }

        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    public function find(Business $business, int $id): User
    {
        return User::with('locations')
            ->where('business_id', $business->id)
            ->whereIn('role', [User::ROLE_OWNER, User::ROLE_SHOP_ADMIN, User::ROLE_LOCATION_MANAGER])
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data): User
    {
        return DB::transaction(function () use ($business, $data): User {
            $locationIds = $data['location_ids'] ?? [];
            unset($data['location_ids']);

            $data['business_id'] = $business->id;
            $data['password'] = Hash::make($data['password']);
            $data['status'] = 'active';

            $user = User::create($data);
            $user->locations()->sync($data['role'] === User::ROLE_LOCATION_MANAGER ? $locationIds : []);

            return $user->fresh('locations');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User
    {
        $locationIds = $data['location_ids'] ?? null;
        unset($data['location_ids']);

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $user->fill($data)->save();

        $role = $data['role'] ?? $user->role;
        if ($role !== User::ROLE_LOCATION_MANAGER) {
            $user->locations()->sync([]);
        } elseif ($locationIds !== null) {
            $user->locations()->sync($locationIds);
        }

        return $user->fresh('locations');
    }

    public function changeStatus(User $user, string $status): User
    {
        $user->update(['status' => $status]);

        return $user->fresh('locations');
    }
}
