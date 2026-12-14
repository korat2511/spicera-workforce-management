<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Business;
use App\Models\KioskDevice;
use App\Models\Location;
use App\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    /**
     * Find the active staff member whose PIN matches, or null. PIN hashes
     * are salted, so each candidate has to be checked individually — see
     * StaffService::assertPinNotInUseByAnotherStaffMember() for the same
     * constraint on the set side.
     *
     * When $locationId is given (the punching kiosk device's location),
     * only staff assigned to that location are eligible — this is what
     * keeps each location's iPad limited to its own staff. Devices without
     * a location (paired before locations existed) fall back to matching
     * any staff in the business.
     */
    public function findStaffByPin(Business $business, string $pin, ?int $locationId = null): ?Staff
    {
        return Staff::where('business_id', $business->id)
            ->where('status', 'active')
            ->whereNotNull('pin_hash')
            ->when(
                $locationId !== null,
                fn ($query) => $query->whereHas('locations', fn ($q) => $q->where('locations.id', $locationId)),
            )
            ->get()
            ->first(fn (Staff $staff): bool => Hash::check($pin, $staff->pin_hash));
    }

    public function punch(Business $business, Staff $staff, UploadedFile $photo, ?KioskDevice $device): AttendanceRecord
    {
        $now = CarbonImmutable::now($business->timezone ?? 'UTC');
        $todaysRecords = $this->todaysRecordsFor($business, $staff, $now);

        $type = $this->determinePunchType($todaysRecords);
        $photoPath = $photo->store('attendance-photos', 'public');

        return AttendanceRecord::create([
            'business_id' => $business->id,
            'staff_id' => $staff->id,
            'shift_id' => $staff->shift_id,
            'kiosk_device_id' => $device?->id,
            'type' => $type,
            // $now is in the business's local timezone (needed for the
            // day-boundary query above and the shift-time comparisons in
            // determineStatus()) — convert to UTC only at the point of
            // storage, matching every other timestamp column in this app.
            'recorded_at' => $now->utc(),
            'photo_path' => $photoPath,
            'status' => $this->determineStatus($type, $staff, $now),
        ])->load(['staff', 'shift']);
    }

    /**
     * Starts a break. Only allowed while the staff member is currently
     * working (checked in, or resumed from an earlier break) — not before
     * check-in, and not while already on a break.
     */
    public function startBreak(Business $business, Staff $staff, ?KioskDevice $device): AttendanceRecord
    {
        $now = CarbonImmutable::now($business->timezone ?? 'UTC');
        $todaysRecords = $this->todaysRecordsFor($business, $staff, $now);
        $last = $todaysRecords->last();

        if ($last === null || $last->type === AttendanceRecord::TYPE_CHECK_OUT) {
            throw ValidationException::withMessages([
                'pin' => ['Check in before taking a break.'],
            ]);
        }

        if ($last->type === AttendanceRecord::TYPE_BREAK_START) {
            throw ValidationException::withMessages([
                'pin' => ["You're already on a break."],
            ]);
        }

        return $this->createBreakRecord($business, $staff, $device, AttendanceRecord::TYPE_BREAK_START, $now);
    }

    /**
     * Ends a break. Only allowed while the staff member is currently on an
     * open break.
     */
    public function endBreak(Business $business, Staff $staff, ?KioskDevice $device): AttendanceRecord
    {
        $now = CarbonImmutable::now($business->timezone ?? 'UTC');
        $todaysRecords = $this->todaysRecordsFor($business, $staff, $now);
        $last = $todaysRecords->last();

        if ($last === null || $last->type !== AttendanceRecord::TYPE_BREAK_START) {
            throw ValidationException::withMessages([
                'pin' => ["You're not currently on a break."],
            ]);
        }

        return $this->createBreakRecord($business, $staff, $device, AttendanceRecord::TYPE_BREAK_END, $now);
    }

    /**
     * Admin-entered check-out, for a staff member whose session was left
     * open — either a past day with no check-out at all ("Missed Punch
     * Out"), or today's still-active session ("Currently Working"/"On
     * Break"). Finds the most recent record at or before $checkoutAt that
     * isn't already a check-out and closes it; if that record is an open
     * break, the break is closed first so break-time totals elsewhere
     * (roster, monthly report) stay consistent.
     */
    public function adminCheckout(Business $business, Staff $staff, CarbonImmutable $checkoutAt): AttendanceRecord
    {
        $session = AttendanceRecord::where('business_id', $business->id)
            ->where('staff_id', $staff->id)
            ->where('recorded_at', '<=', $checkoutAt->utc())
            ->orderByDesc('recorded_at')
            ->first();

        if ($session === null || $session->type === AttendanceRecord::TYPE_CHECK_OUT) {
            throw ValidationException::withMessages([
                'recorded_at' => ['There is no open check-in to close for this staff member.'],
            ]);
        }

        if ($checkoutAt->lessThanOrEqualTo($session->recorded_at)) {
            throw ValidationException::withMessages([
                'recorded_at' => ['Check-out time must be after the check-in time.'],
            ]);
        }

        if ($checkoutAt->greaterThan(CarbonImmutable::now($business->timezone ?? 'UTC'))) {
            throw ValidationException::withMessages([
                'recorded_at' => ['Check-out time cannot be in the future.'],
            ]);
        }

        return DB::transaction(function () use ($business, $staff, $session, $checkoutAt): AttendanceRecord {
            if ($session->type === AttendanceRecord::TYPE_BREAK_START) {
                $this->createBreakRecord($business, $staff, null, AttendanceRecord::TYPE_BREAK_END, $checkoutAt);
            }

            return AttendanceRecord::create([
                'business_id' => $business->id,
                'staff_id' => $staff->id,
                'shift_id' => $staff->shift_id,
                'kiosk_device_id' => null,
                'type' => AttendanceRecord::TYPE_CHECK_OUT,
                'recorded_at' => $checkoutAt->utc(),
                'photo_path' => null,
                'status' => $this->determineStatus(AttendanceRecord::TYPE_CHECK_OUT, $staff, $checkoutAt),
            ])->load(['staff', 'shift']);
        });
    }

    private function createBreakRecord(Business $business, Staff $staff, ?KioskDevice $device, string $type, CarbonImmutable $now): AttendanceRecord
    {
        return AttendanceRecord::create([
            'business_id' => $business->id,
            'staff_id' => $staff->id,
            'shift_id' => $staff->shift_id,
            'kiosk_device_id' => $device?->id,
            'type' => $type,
            'recorded_at' => $now->utc(),
            'photo_path' => null,
            'status' => null,
        ])->load(['staff', 'shift']);
    }

    /**
     * @return Collection<int, AttendanceRecord>
     */
    private function todaysRecordsFor(Business $business, Staff $staff, CarbonImmutable $now): Collection
    {
        return AttendanceRecord::where('business_id', $business->id)
            ->where('staff_id', $staff->id)
            ->whereBetween('recorded_at', [
                $now->startOfDay()->utc(),
                $now->endOfDay()->utc(),
            ])
            ->orderBy('recorded_at')
            ->get();
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $todaysRecords
     */
    private function determinePunchType($todaysRecords): string
    {
        if ($todaysRecords->isEmpty()) {
            return AttendanceRecord::TYPE_CHECK_IN;
        }

        if ($todaysRecords->last()->type === AttendanceRecord::TYPE_BREAK_START) {
            throw ValidationException::withMessages([
                'pin' => ['End your break before checking out.'],
            ]);
        }

        if ($todaysRecords->last()->type === AttendanceRecord::TYPE_CHECK_IN
            || $todaysRecords->last()->type === AttendanceRecord::TYPE_BREAK_END) {
            return AttendanceRecord::TYPE_CHECK_OUT;
        }

        throw ValidationException::withMessages([
            'pin' => ["You've already completed today's attendance. Contact your manager if you need a correction."],
        ]);
    }

    private function determineStatus(string $type, Staff $staff, CarbonImmutable $now): ?string
    {
        $shift = $staff->shift;

        if (! $shift || ! $shift->start_time || ! $shift->end_time) {
            return null;
        }

        $grace = $shift->grace_period_minutes ?? 0;
        $scheduledStart = $now->setTime($shift->start_time->hour, $shift->start_time->minute);
        $scheduledEnd = $now->setTime($shift->end_time->hour, $shift->end_time->minute);

        if ($shift->end_time->lessThanOrEqualTo($shift->start_time)) {
            $scheduledEnd = $scheduledEnd->addDay();
        }

        if ($type === AttendanceRecord::TYPE_CHECK_IN) {
            return $now->greaterThan($scheduledStart->addMinutes($grace)) ? 'late' : 'on_time';
        }

        if ($now->lessThan($scheduledEnd)) {
            return 'early_leave';
        }

        return $now->greaterThan($scheduledEnd->addMinutes($grace)) ? 'overtime' : 'on_time';
    }

    /**
     * @param  array{search?: ?string, staff_id?: ?int, status?: ?string, date_from?: ?string, date_to?: ?string, location_id?: ?int, per_page?: ?int}  $filters
     */
    public function list(Business $business, array $filters): LengthAwarePaginator
    {
        $query = AttendanceRecord::with(['staff', 'shift'])->where('business_id', $business->id);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->whereHas('staff', function ($q) use ($search): void {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('staff_code', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['staff_id'])) {
            $query->where('staff_id', $filters['staff_id']);
        }

        if (! empty($filters['location_id'])) {
            $locationId = (int) $filters['location_id'];
            if ($locationId === Location::MULTI_FILTER_ID) {
                // Punches made by staff who work both locations, regardless
                // of which device they actually punched at.
                $query->whereHas('staff', fn ($q) => $q->has('locations', '>=', 2));
            } else {
                // Filters by where the punch was actually recorded (the kiosk
                // device's location), not the staff member's assigned
                // location(s) — a multi-location staff member's attendance
                // history should only show up under the location they
                // actually punched at.
                $query->whereHas('kioskDevice', fn ($q) => $q->where('location_id', $locationId));
            }
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('recorded_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('recorded_at', '<=', $filters['date_to']);
        }

        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        return $query->orderByDesc('recorded_at')->paginate($perPage);
    }
}
