<?php

use App\Http\Controllers\AttendancePhotoController;
use App\Http\Controllers\Portal\PortalAttendanceController;
use App\Http\Controllers\Portal\PortalAuthController;
use App\Http\Controllers\Portal\PortalDashboardController;
use App\Http\Controllers\Portal\PortalKioskDeviceController;
use App\Http\Controllers\Portal\PortalLocationController;
use App\Http\Controllers\Portal\PortalReportController;
use App\Http\Controllers\Portal\PortalShiftController;
use App\Http\Controllers\Portal\PortalStaffController;
use App\Http\Controllers\Portal\PortalTeamMemberController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('portal.login'));

// Shared by both Flutter (Sanctum bearer token) and the web portal (session
// cookie) so attendance photos are never reachable without authentication.
Route::get('/attendance-photos/{attendanceRecord}', [AttendancePhotoController::class, 'show'])
    ->middleware('auth:sanctum,web')
    ->name('attendance-photos.show');

Route::name('portal.')->group(function (): void {
    Route::get('/login', [PortalAuthController::class, 'create'])->name('login')->middleware('guest');
    Route::post('/login', [PortalAuthController::class, 'login'])->middleware('guest');
    Route::post('/logout', [PortalAuthController::class, 'logout'])->name('logout');

    Route::middleware(['auth', 'portal.role:owner,shop_admin,location_manager'])->group(function (): void {
        Route::get('/dashboard', [PortalDashboardController::class, 'index'])->name('dashboard');

        // A Location Manager can view and add staff, scoped to their
        // assigned location(s) — same as the mobile app, which makes no
        // role distinction. Editing an existing staff member's details
        // stays owner/shop_admin only, below.
        Route::get('/staff', [PortalStaffController::class, 'index'])->name('staff.index');
        Route::get('/staff/create', [PortalStaffController::class, 'create'])->name('staff.create');
        Route::post('/staff', [PortalStaffController::class, 'store'])->name('staff.store');

        Route::get('/attendance', [PortalAttendanceController::class, 'index'])->name('attendance.index');
        Route::post('/attendance/{staff}/check-in', [PortalAttendanceController::class, 'addCheckIn'])->name('attendance.check-in');
        Route::post('/attendance/{staff}/check-out', [PortalAttendanceController::class, 'addCheckOut'])->name('attendance.check-out');

        Route::get('/reports', [PortalReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{staff}', [PortalReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{staff}/download', [PortalReportController::class, 'download'])->name('reports.download');
    });

    // Editing an existing staff member and location/kiosk management are
    // full-business admin territory, not something a Location Manager's
    // scoped view needs — owners and shop admins only.
    Route::middleware(['auth', 'portal.role:owner,shop_admin'])->group(function (): void {
        Route::get('/shifts', [PortalShiftController::class, 'index'])->name('shifts.index');

        Route::get('/staff/{staff}/edit', [PortalStaffController::class, 'edit'])->name('staff.edit');
        Route::put('/staff/{staff}', [PortalStaffController::class, 'update'])->name('staff.update');
        Route::patch('/staff/{staff}/status', [PortalStaffController::class, 'changeStatus'])->name('staff.status');

        Route::get('/locations', [PortalLocationController::class, 'index'])->name('locations.index');
        Route::post('/locations', [PortalLocationController::class, 'store'])->name('locations.store');
        Route::put('/locations/{location}', [PortalLocationController::class, 'update'])->name('locations.update');
        Route::patch('/locations/{location}/status', [PortalLocationController::class, 'changeStatus'])->name('locations.status');

        Route::get('/kiosk-devices', [PortalKioskDeviceController::class, 'index'])->name('kiosk-devices.index');
        Route::post('/kiosk-devices', [PortalKioskDeviceController::class, 'store'])->name('kiosk-devices.store');
        Route::delete('/kiosk-devices/{kioskDevice}', [PortalKioskDeviceController::class, 'destroy'])->name('kiosk-devices.destroy');
    });

    // Delegating team-portal access is an owner-only action — a shop admin
    // managing other shop admins/location managers would be a privilege
    // escalation path.
    Route::middleware(['auth', 'portal.role:owner'])->group(function (): void {
        Route::get('/team-members', [PortalTeamMemberController::class, 'index'])->name('team-members.index');
        Route::get('/team-members/create', [PortalTeamMemberController::class, 'create'])->name('team-members.create');
        Route::post('/team-members', [PortalTeamMemberController::class, 'store'])->name('team-members.store');
        Route::get('/team-members/{id}/edit', [PortalTeamMemberController::class, 'edit'])->name('team-members.edit');
        Route::match(['put', 'patch'], '/team-members/{id}', [PortalTeamMemberController::class, 'update'])->name('team-members.update');
        Route::patch('/team-members/{id}/status', [PortalTeamMemberController::class, 'changeStatus'])->name('team-members.status');
    });
});
