<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendancePhotoController extends Controller
{
    /**
     * Stream an attendance photo to a caller who's authenticated via
     * either Sanctum (Flutter) or the web session guard (portal), and
     * belongs to the same business as the attendance record.
     */
    public function show(Request $request, AttendanceRecord $attendanceRecord): StreamedResponse
    {
        abort_if($attendanceRecord->photo_path === null, 404);
        abort_unless($request->user()->business_id === $attendanceRecord->business_id, 403);

        return Storage::disk('public')->response($attendanceRecord->photo_path);
    }
}
