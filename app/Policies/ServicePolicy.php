<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;
use App\Services\TenantContext;

class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Service $service): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn($tid, ['owner', 'admin']);
    }

    public function update(User $user, Service $service): bool
    {
        return $user->hasRoleIn($service->tenant_id, ['owner', 'admin']);
    }

    public function delete(User $user, Service $service): bool
    {
        return $user->hasRoleIn($service->tenant_id, 'owner');
    }
}
