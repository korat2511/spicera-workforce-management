<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LocationApiTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create());

        $this->business = Business::factory()->create();
    }

    public function test_it_lists_locations_for_the_resolved_business(): void
    {
        Location::factory()->for($this->business)->create(['name' => 'South Eveleigh']);
        Location::factory()->for($this->business)->create(['name' => 'Gladesville']);

        $this->getJson('/api/v1/locations')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Gladesville')
            ->assertJsonPath('data.0.staff_count', 0);
    }

    public function test_it_includes_staff_counts(): void
    {
        $location = Location::factory()->for($this->business)->create(['name' => 'South Eveleigh']);
        Staff::factory()->for($this->business)->create()->locations()->attach($location->id);
        Staff::factory()->for($this->business)->create()->locations()->attach($location->id);

        $this->getJson('/api/v1/locations')
            ->assertOk()
            ->assertJsonPath('data.0.staff_count', 2);
    }

    public function test_it_filters_locations_by_search_and_status(): void
    {
        Location::factory()->for($this->business)->create(['name' => 'South Eveleigh', 'status' => 'active']);
        Location::factory()->for($this->business)->create(['name' => 'Gladesville', 'status' => 'inactive']);

        $this->getJson('/api/v1/locations?search=Eveleigh')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'South Eveleigh');

        $this->getJson('/api/v1/locations?status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Gladesville');
    }

    public function test_locations_from_another_business_never_leak_into_results(): void
    {
        $otherBusiness = Business::factory()->create();
        Location::factory()->for($otherBusiness)->create(['name' => 'Other Business Location']);
        Location::factory()->for($this->business)->create(['name' => 'My Location']);

        $this->getJson('/api/v1/locations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['name' => 'Other Business Location']);
    }

    public function test_it_shows_a_single_location(): void
    {
        $location = Location::factory()->for($this->business)->create(['name' => 'South Eveleigh']);

        $this->getJson("/api/v1/locations/{$location->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'South Eveleigh');
    }

    public function test_it_returns_404_for_a_location_from_another_business(): void
    {
        $otherBusiness = Business::factory()->create();
        $location = Location::factory()->for($otherBusiness)->create();

        $this->getJson("/api/v1/locations/{$location->id}")->assertNotFound();
    }

    public function test_it_creates_a_location(): void
    {
        $payload = [
            'name' => 'Gladesville',
            'street_address' => '12 Victoria Rd',
            'suburb' => 'Gladesville',
            'state' => 'NSW',
            'postcode' => '2111',
        ];

        $this->postJson('/api/v1/locations', $payload)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Gladesville')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('locations', [
            'business_id' => $this->business->id,
            'name' => 'Gladesville',
        ]);
    }

    public function test_it_rejects_location_creation_without_a_name(): void
    {
        $this->postJson('/api/v1/locations', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_it_updates_a_location(): void
    {
        $location = Location::factory()->for($this->business)->create(['name' => 'South Eveleigh']);

        $this->patchJson("/api/v1/locations/{$location->id}", ['name' => 'South Eveleigh HQ'])
            ->assertOk()
            ->assertJsonPath('data.name', 'South Eveleigh HQ');

        $this->assertDatabaseHas('locations', ['id' => $location->id, 'name' => 'South Eveleigh HQ']);
    }

    public function test_it_changes_location_status(): void
    {
        $location = Location::factory()->for($this->business)->create(['status' => 'active']);

        $this->patchJson("/api/v1/locations/{$location->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }
}
