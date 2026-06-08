<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\BlockedTime;
use App\Models\Booking;
use App\Models\Service;
use App\Models\Staff;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AvailabilityService
{
    public function isStaffAvailable(
        Staff $staff,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?int $ignoreBookingId = null,
    ): bool {
        if ($startsAt->isPast() && $startsAt->lt(now()->subMinutes(1))) {
            return false;
        }

        if (! $this->isWithinWorkingHours($staff, $startsAt, $endsAt)) {
            return false;
        }

        if ($this->hasBlockedTimeOverlap($staff, $startsAt, $endsAt)) {
            return false;
        }

        if ($this->hasBookingOverlap($staff, $startsAt, $endsAt, $ignoreBookingId)) {
            return false;
        }

        return true;
    }

    public function getConflictReason(
        Staff $staff,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?int $ignoreBookingId = null,
    ): ?string {
        if ($startsAt->isPast() && $startsAt->lt(now()->subMinutes(1))) {
            return 'La fecha y hora de inicio ya pasó.';
        }

        if (! $this->isWithinWorkingHours($staff, $startsAt, $endsAt)) {
            return 'El horario está fuera de la jornada laboral del staff.';
        }

        if ($this->hasBlockedTimeOverlap($staff, $startsAt, $endsAt)) {
            return 'El staff tiene un bloqueo en ese horario.';
        }

        if ($this->hasBookingOverlap($staff, $startsAt, $endsAt, $ignoreBookingId)) {
            return 'El staff ya tiene una reserva que se solapa.';
        }

        return null;
    }

    public function getAvailableSlots(
        Staff $staff,
        Service $service,
        CarbonInterface $date,
        int $intervalMinutes = 15,
    ): array {
        $dayOfWeek = (int) $date->dayOfWeek;
        $workingHours = WorkingHour::query()
            ->where('staff_id', $staff->id)
            ->where('day_of_week', $dayOfWeek)
            ->get();

        if ($workingHours->isEmpty()) {
            return [];
        }

        $duration = $service->duration_minutes;
        $blockedTimes = BlockedTime::query()
            ->where('staff_id', $staff->id)
            ->whereDate('starts_at', $date->toDateString())
            ->get();

        $existingBookings = Booking::query()
            ->where('staff_id', $staff->id)
            ->whereDate('starts_at', $date->toDateString())
            ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value])
            ->get();

        $now = now();
        $slots = [];

        foreach ($workingHours as $wh) {
            $windowStart = CarbonImmutable::parse($date->toDateString().' '.$wh->start_time);
            $windowEnd = CarbonImmutable::parse($date->toDateString().' '.$wh->end_time);

            $cursor = $windowStart;
            while ($cursor->addMinutes($duration)->lte($windowEnd)) {
                $slotStart = $cursor;
                $slotEnd = $cursor->addMinutes($duration);

                if ($slotStart->lt($now)) {
                    $cursor = $cursor->addMinutes($intervalMinutes);

                    continue;
                }

                $overlap = false;

                foreach ($blockedTimes as $bt) {
                    if ($slotStart->lt($bt->ends_at) && $slotEnd->gt($bt->starts_at)) {
                        $overlap = true;
                        break;
                    }
                }

                if (! $overlap) {
                    foreach ($existingBookings as $b) {
                        if ($slotStart->lt($b->ends_at) && $slotEnd->gt($b->starts_at)) {
                            $overlap = true;
                            break;
                        }
                    }
                }

                $slots[] = [
                    'starts_at' => $slotStart->toIso8601String(),
                    'ends_at' => $slotEnd->toIso8601String(),
                    'available' => ! $overlap,
                ];

                $cursor = $cursor->addMinutes($intervalMinutes);
            }
        }

        return $slots;
    }

    public function isWithinWorkingHours(Staff $staff, CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        if ($startsAt->toDateString() !== $endsAt->toDateString()) {
            return false;
        }

        $dayOfWeek = (int) $startsAt->dayOfWeek;

        $workingHours = WorkingHour::query()
            ->where('staff_id', $staff->id)
            ->where('day_of_week', $dayOfWeek)
            ->get();

        if ($workingHours->isEmpty()) {
            return false;
        }

        $startTime = $startsAt->format('H:i:s');
        $endTime = $endsAt->format('H:i:s');

        foreach ($workingHours as $wh) {
            if ($startTime >= $wh->start_time && $endTime <= $wh->end_time) {
                return true;
            }
        }

        return false;
    }

    public function hasBlockedTimeOverlap(Staff $staff, CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        return BlockedTime::query()
            ->where('staff_id', $staff->id)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();
    }

    public function hasBookingOverlap(
        Staff $staff,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?int $ignoreBookingId = null,
    ): bool {
        $query = Booking::query()
            ->where('staff_id', $staff->id)
            ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value])
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt);

        if ($ignoreBookingId) {
            $query->where('id', '!=', $ignoreBookingId);
        }

        return $query->exists();
    }
}
