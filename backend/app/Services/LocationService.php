<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Location;
use Illuminate\Database\Eloquent\Collection;

class LocationService
{
    /**
     * @param  array{search?: ?string, status?: ?string}  $filters
     * @return Collection<int, Location>
     */
    public function list(Business $business, array $filters): Collection
    {
        $query = Location::query()
            ->withCount('staff')
            ->where('business_id', $business->id);

        if (! empty($filters['search'])) {
            $query->where('name', 'like', '%'.$filters['search'].'%');
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('name')->get();
    }

    public function find(Business $business, int $id): Location
    {
        return Location::withCount('staff')
            ->where('business_id', $business->id)
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data): Location
    {
        $data['business_id'] = $business->id;
        $data['status'] = $data['status'] ?? 'active';

        $location = Location::create($data);

        return $this->find($business, $location->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Location $location, array $data): Location
    {
        $location->fill($data)->save();

        return $this->find($location->business, $location->id);
    }

    public function changeStatus(Location $location, string $status): Location
    {
        $location->update(['status' => $status]);

        return $this->find($location->business, $location->id);
    }
}
