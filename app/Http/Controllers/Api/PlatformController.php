<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TenantResource;
use App\Models\Booking;
use App\Models\Scopes\TenantScope;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PlatformController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function stats(): JsonResponse
    {
        return response()->json([
            'tenants' => Tenant::query()->count(),
            'active_tenants' => Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->count(),
            'users' => User::query()->count(),
            'super_admins' => User::query()->where('is_super_admin', true)->count(),
            'bookings_total' => Booking::query()->count(),
            'bookings_this_month' => Booking::query()
                ->whereBetween('starts_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
        ]);
    }

    public function tenants(Request $request): JsonResponse
    {
        $tenants = Tenant::query()
            ->withCount('users')
            ->orderBy('name')
            ->get()
            ->map(function (Tenant $t) {
                $bookingsCount = Booking::query()
                    ->forAllTenants()
                    ->where('tenant_id', $t->id)
                    ->count();
                $servicesCount = Service::query()
                    ->forAllTenants()
                    ->where('tenant_id', $t->id)
                    ->count();
                $staffCount = Staff::query()
                    ->forAllTenants()
                    ->where('tenant_id', $t->id)
                    ->count();

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'slug' => $t->slug,
                    'status' => $t->status,
                    'users_count' => $t->users_count,
                    'bookings_count' => $bookingsCount,
                    'services_count' => $servicesCount,
                    'staff_count' => $staffCount,
                    'created_at' => $t->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json(['tenants' => $tenants]);
    }

    public function storeTenant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/', Rule::unique('tenants', 'slug')],
            'status' => ['nullable', Rule::in([Tenant::STATUS_ACTIVE, Tenant::STATUS_INACTIVE])],
            'owner' => ['required', 'array'],
            'owner.name' => ['required', 'string', 'max:255'],
            'owner.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'owner.password' => ['required', 'string', 'min:8'],
        ]);

        $result = DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'status' => $data['status'] ?? Tenant::STATUS_ACTIVE,
                'settings' => ['currency' => 'MXN', 'locale' => 'es-MX'],
            ]);

            $user = User::create([
                'name' => $data['owner']['name'],
                'email' => strtolower($data['owner']['email']),
                'password' => Hash::make($data['owner']['password']),
            ]);
            $user->tenants()->attach($tenant->id, ['role' => User::ROLE_OWNER]);

            return ['tenant' => $tenant, 'user' => $user];
        });

        return response()->json([
            'message' => 'Negocio creado con su owner.',
            'tenant' => new TenantResource($result['tenant']),
            'owner' => [
                'id' => $result['user']->id,
                'name' => $result['user']->name,
                'email' => $result['user']->email,
                'role' => User::ROLE_OWNER,
            ],
        ], 201);
    }

    public function updateTenant(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/', Rule::unique('tenants', 'slug')->ignore($tenant->id)],
            'status' => ['sometimes', Rule::in([Tenant::STATUS_ACTIVE, Tenant::STATUS_INACTIVE])],
        ]);

        $tenant->update($data);

        return response()->json(['tenant' => new TenantResource($tenant->fresh())]);
    }

    public function destroyTenant(Tenant $tenant): JsonResponse
    {
        if ($tenant->users()->wherePivot('role', User::ROLE_OWNER)->count() > 1) {
            throw new HttpException(422, 'El tenant tiene más de un owner. Reasigná antes de eliminar.');
        }
        $tenant->delete();

        return response()->json(['message' => 'Negocio eliminado.']);
    }

    public function tenantUsers(Tenant $tenant): JsonResponse
    {
        $users = $tenant->users()
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_super_admin' => (bool) $u->is_super_admin,
                'role' => $u->pivot?->role,
                'joined_at' => $u->pivot?->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['users' => $users]);
    }

    public function attachUser(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in([
                User::ROLE_OWNER,
                User::ROLE_ADMIN,
                User::ROLE_RECEPTIONIST,
                User::ROLE_STAFF,
            ])],
        ]);

        $email = strtolower($data['email']);
        $user = DB::transaction(function () use ($data, $email, $tenant) {
            $u = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $data['name'],
                    'password' => Hash::make($data['password']),
                ]
            );
            if (! $u->hasTenant($tenant->id)) {
                $u->tenants()->attach($tenant->id, ['role' => $data['role']]);
            } else {
                $u->tenants()->updateExistingPivot($tenant->id, ['role' => $data['role']]);
            }

            return $u->fresh();
        });

        return response()->json([
            'message' => 'Usuario agregado al tenant.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $data['role'],
            ],
        ], 201);
    }

    public function updateTenantUser(Request $request, Tenant $tenant, User $user): JsonResponse
    {
        if (! $user->hasTenant($tenant->id)) {
            throw new HttpException(404, 'Usuario no pertenece a este tenant.');
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', Rule::in([
                User::ROLE_OWNER,
                User::ROLE_ADMIN,
                User::ROLE_RECEPTIONIST,
                User::ROLE_STAFF,
            ])],
        ]);

        if (isset($data['name'])) {
            $user->name = $data['name'];
            $user->save();
        }
        if (isset($data['role'])) {
            $user->tenants()->updateExistingPivot($tenant->id, ['role' => $data['role']]);
        }

        return response()->json(['message' => 'Usuario actualizado.']);
    }

    public function detachTenantUser(Tenant $tenant, User $user): JsonResponse
    {
        if (! $user->hasTenant($tenant->id)) {
            throw new HttpException(404, 'Usuario no pertenece a este tenant.');
        }
        $user->tenants()->detach($tenant->id);

        return response()->json(['message' => 'Usuario removido del tenant.']);
    }

    public function impersonate(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
        ]);

        $user = User::findOrFail($data['user_id']);
        if (! $user->hasTenant($tenant->id)) {
            throw new HttpException(404, 'Usuario no pertenece a este tenant.');
        }

        $request->session()->put('current_tenant_id', $tenant->id);
        $request->session()->put('impersonated_user_id', $user->id);
        $request->session()->put('impersonator_user_id', $request->user()->id);

        AuthOnce::loginAs($request, $user);

        return response()->json([
            'message' => "Impersonando a {$user->name} ({$user->email}).",
            'tenant' => new TenantResource($tenant),
            'impersonated_user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roleIn($tenant->id),
            ],
        ]);
    }

    public function stopImpersonating(Request $request): JsonResponse
    {
        $impersonatorId = $request->session()->pull('impersonator_user_id');
        $impersonatedId = $request->session()->pull('impersonated_user_id');
        $request->session()->forget('current_tenant_id');

        if ($impersonatorId) {
            $impersonator = User::find($impersonatorId);
            if ($impersonator) {
                AuthOnce::loginAs($request, $impersonator);
                $firstTenant = $impersonator->tenants()->first();
                if ($firstTenant) {
                    $request->session()->put('current_tenant_id', $firstTenant->id);
                }
            }
        }

        return response()->json(['message' => 'Impersonación finalizada.']);
    }

    public function platformBookings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'tenant_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in([
                'pending', 'confirmed', 'completed', 'cancelled', 'no_show',
            ])],
        ]);

        $query = Booking::query()
            ->withoutGlobalScope(TenantScope::class)
            ->with(['tenant', 'branch', 'service', 'staff', 'customer']);

        if (! empty($validated['from'])) {
            $query->where('starts_at', '>=', CarbonImmutable::parse($validated['from'])->startOfDay());
        }
        if (! empty($validated['to'])) {
            $query->where('starts_at', '<=', CarbonImmutable::parse($validated['to'])->endOfDay());
        }
        if (! empty($validated['tenant_id'])) {
            $query->where('tenant_id', $validated['tenant_id']);
        }
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $bookings = $query->orderBy('starts_at', 'desc')->limit(500)->get();

        return response()->json([
            'bookings' => $bookings->map(fn (Booking $b) => [
                'id' => $b->id,
                'tenant_id' => $b->tenant_id,
                'tenant_name' => $b->tenant?->name,
                'branch_name' => $b->branch?->name,
                'service_name' => $b->service?->name,
                'staff_name' => $b->staff?->name,
                'customer_name' => $b->customer?->name,
                'starts_at' => $b->starts_at?->toIso8601String(),
                'ends_at' => $b->ends_at?->toIso8601String(),
                'status' => $b->status?->value,
                'status_label' => $b->status?->label(),
                'price' => (float) $b->price,
            ])->values(),
        ]);
    }
}

class AuthOnce
{
    public static function loginAs(Request $request, User $user): void
    {
        auth()->login($user);
        $request->session()->regenerate();
    }
}
