<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendancePhotoApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_cannot_view_an_attendance_photo(): void
    {
        Storage::fake('public');
        $business = Business::factory()->create();
        $path = UploadedFile::fake()->image('selfie.jpg')->storeAs('attendance-photos', 'selfie.jpg', 'public');
        $record = AttendanceRecord::factory()->for($business)->create(['photo_path' => $path]);

        $this->get(route('attendance-photos.show', $record))->assertUnauthorized();
    }

    public function test_a_user_from_another_business_cannot_view_the_photo(): void
    {
        Storage::fake('public');
        $business = Business::factory()->create();
        $otherBusiness = Business::factory()->create();
        $path = UploadedFile::fake()->image('selfie.jpg')->storeAs('attendance-photos', 'selfie.jpg', 'public');
        $record = AttendanceRecord::factory()->for($business)->create(['photo_path' => $path]);
        $outsider = User::factory()->for($otherBusiness)->create();

        $this->actingAs($outsider)->get(route('attendance-photos.show', $record))->assertForbidden();
    }

    public function test_a_sanctum_authenticated_owner_can_view_their_business_photo(): void
    {
        Storage::fake('public');
        $business = Business::factory()->create();
        $path = UploadedFile::fake()->image('selfie.jpg')->storeAs('attendance-photos', 'selfie.jpg', 'public');
        $record = AttendanceRecord::factory()->for($business)->create(['photo_path' => $path]);
        $owner = User::factory()->for($business)->create();
        Sanctum::actingAs($owner);

        $this->get(route('attendance-photos.show', $record))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_a_portal_session_user_can_view_their_business_photo(): void
    {
        Storage::fake('public');
        $business = Business::factory()->create();
        $path = UploadedFile::fake()->image('selfie.jpg')->storeAs('attendance-photos', 'selfie.jpg', 'public');
        $record = AttendanceRecord::factory()->for($business)->create(['photo_path' => $path]);
        $shopAdmin = User::factory()->for($business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->actingAs($shopAdmin)->get(route('attendance-photos.show', $record))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }
}
