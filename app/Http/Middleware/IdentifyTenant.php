<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            $this->context->clear();

            return $next($request);
        }

        $tenantId = $request->session()->get('current_tenant_id');

        if ($tenantId) {
            $tenant = $user->tenants()
                ->where('tenants.id', $tenantId)
                ->where('tenants.status', Tenant::STATUS_ACTIVE)
                ->first();

            if ($tenant) {
                $this->context->set($tenant);

                return $next($request);
            }

            $request->session()->forget('current_tenant_id');
        }

        $first = $user->tenants()
            ->where('tenants.status', Tenant::STATUS_ACTIVE)
            ->orderBy('tenant_user.created_at')
            ->first();

        if ($first) {
            $this->context->set($first);
            $request->session()->put('current_tenant_id', $first->id);
        } else {
            $this->context->clear();
        }

        return $next($request);
    }
}
