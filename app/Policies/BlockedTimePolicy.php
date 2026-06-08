<?php

namespace App\Policies;

use App\Models\BlockedTime;
use App\Models\User;
use App\Services\TenantContext;

class BlockedTimePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, BlockedTime $blockedTime): bool
    {
        return $user->hasTenant($blockedTime->tenant_id);
    }

    public function create(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn($tid, ['owner', 'admin']);
    }

    public function update(User $user, BlockedTime $blockedTime): bool
    {
        return $user->hasRoleIn($blockedTime->tenant_id, ['owner', 'admin']);
    }

    public function delete(User $user, BlockedTime $blockedTime): bool
    {
        return $user->hasRoleIn($blockedTime->tenant_id, ['owner', 'admin']);
    }
}
