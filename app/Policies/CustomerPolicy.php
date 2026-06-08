<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Services\TenantContext;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Customer $customer): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn($tid, ['owner', 'admin', 'receptionist']);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->hasRoleIn($customer->tenant_id, ['owner', 'admin', 'receptionist']);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->hasRoleIn($customer->tenant_id, 'owner');
    }
}
