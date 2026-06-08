<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TenantResource;
use App\Models\Tenant;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TenantController extends Controller
{
    public function __construct(private TenantContext $context) {}

    public function index(Request $request): JsonResponse
    {
        $tenants = $request->user()
            ->tenants()
            ->where('tenants.status', Tenant::STATUS_ACTIVE)
            ->orderBy('tenant_user.created_at')
            ->get();

        return response()->json([
            'tenants' => TenantResource::collection($tenants),
        ]);
    }

    public function current(Request $request): JsonResponse
    {
        $tenant = $this->context->current();

        if (! $tenant) {
            return response()->json([
                'tenant' => null,
                'role' => null,
                'is_super_admin' => (bool) $request->user()?->is_super_admin,
            ]);
        }

        return response()->json([
            'tenant' => new TenantResource($tenant),
            'role' => $request->user()->roleIn($tenant->id),
            'is_super_admin' => (bool) $request->user()->is_super_admin,
        ]);
    }

    public function switch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'integer', Rule::exists('tenants', 'id')],
        ]);

        $user = $request->user();
        $tenantId = $data['tenant_id'];

        $belongs = $user->tenants()
            ->where('tenants.id', $tenantId)
            ->where('tenants.status', Tenant::STATUS_ACTIVE)
            ->exists();

        if (! $belongs) {
            throw ValidationException::withMessages([
                'tenant_id' => ['No perteneces a este tenant o está inactivo.'],
            ]);
        }

        $request->session()->put('current_tenant_id', $tenantId);

        $tenant = $user->tenants()->where('tenants.id', $tenantId)->first();
        $this->context->set($tenant);

        return response()->json([
            'tenant' => new TenantResource($tenant),
            'role' => $user->roleIn($tenantId),
        ]);
    }
}
