<?php

namespace App\Policies;

use App\Models\User;
use App\Services\TenantContext;

class TenantUserPolicy
{
    public function viewAny(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn(
            $tid,
            [User::ROLE_OWNER, User::ROLE_ADMIN, User::ROLE_RECEPTIONIST, User::ROLE_STAFF]
        );
    }

    public function create(User $user): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;

        return $user->hasRoleIn(
            $tid,
            [User::ROLE_OWNER, User::ROLE_ADMIN]
        );
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasRoleIn(
            app(TenantContext::class)->id() ?? 0,
            [User::ROLE_OWNER, User::ROLE_ADMIN]
        );
    }

    public function delete(User $user, User $target): bool
    {
        $tid = app(TenantContext::class)->id() ?? 0;
        if (! $user->hasRoleIn($tid, [User::ROLE_OWNER, User::ROLE_ADMIN])) {
            return false;
        }
        if ($user->id === $target->id) {
            return false;
        }

        return true;
    }
}
