<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;
use App\Services\TenantContext;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Booking $booking): bool
    {
        return $user->hasTenant($booking->tenant_id);
    }

    public function create(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn($tid, ['owner', 'admin', 'receptionist']);
    }

    public function update(User $user, Booking $booking): bool
    {
        return $user->hasRoleIn($booking->tenant_id, ['owner', 'admin', 'receptionist']);
    }

    public function delete(User $user, Booking $booking): bool
    {
        return $user->hasRoleIn($booking->tenant_id, ['owner', 'admin']);
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->hasRoleIn($booking->tenant_id, ['owner', 'admin', 'receptionist']);
    }

    public function confirm(User $user, Booking $booking): bool
    {
        return $user->hasRoleIn($booking->tenant_id, ['owner', 'admin', 'receptionist']);
    }

    public function reschedule(User $user, Booking $booking): bool
    {
        return $user->hasRoleIn($booking->tenant_id, ['owner', 'admin', 'receptionist']);
    }
}
