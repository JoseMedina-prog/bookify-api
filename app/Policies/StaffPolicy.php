<?php

namespace App\Policies;

use App\Models\Staff;
use App\Models\User;
use App\Services\TenantContext;

class StaffPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Staff $staff): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn($tid, ['owner', 'admin']);
    }

    public function update(User $user, Staff $staff): bool
    {
        return $user->hasRoleIn($staff->tenant_id, ['owner', 'admin']);
    }

    public function delete(User $user, Staff $staff): bool
    {
        return $user->hasRoleIn($staff->tenant_id, 'owner');
    }
}
