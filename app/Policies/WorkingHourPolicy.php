<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkingHour;
use App\Services\TenantContext;

class WorkingHourPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, WorkingHour $workingHour): bool
    {
        return $user->hasTenant($workingHour->tenant_id);
    }

    public function create(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn($tid, ['owner', 'admin']);
    }

    public function update(User $user, WorkingHour $workingHour): bool
    {
        return $user->hasRoleIn($workingHour->tenant_id, ['owner', 'admin']);
    }

    public function delete(User $user, WorkingHour $workingHour): bool
    {
        return $user->hasRoleIn($workingHour->tenant_id, ['owner', 'admin']);
    }
}
