<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use App\Services\TenantContext;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Branch $branch): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasRoleIn(app(TenantContext::class)->id() ?? 0, ['owner', 'admin']);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->hasRoleIn($branch->tenant_id, ['owner', 'admin']);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->hasRoleIn($branch->tenant_id, 'owner');
    }
}
