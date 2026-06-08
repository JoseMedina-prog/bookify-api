<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantUsers\StoreTenantUserRequest;
use App\Http\Requests\TenantUsers\UpdateTenantUserRequest;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TenantUserController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $tenantId = $this->context->id();
        $users = User::query()
            ->whereHas('tenants', fn ($q) => $q->where('tenants.id', $tenantId))
            ->with(['tenants' => fn ($q) => $q->where('tenants.id', $tenantId)])
            ->orderBy('name')
            ->get()
            ->map(function (User $u) {
                $pivot = $u->tenants->first()?->pivot;

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $pivot?->role,
                    'joined_at' => $pivot?->created_at?->toIso8601String(),
                    'global' => $u->tenants->count() > 1,
                ];
            })
            ->values();

        return response()->json(['users' => $users]);
    }

    public function store(StoreTenantUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $tenantId = $this->context->id();
        if (! $tenantId) {
            throw new HttpException(422, 'No hay tenant activo en la sesión.');
        }

        $data = $request->validated();
        $email = strtolower($data['email']);

        $user = DB::transaction(function () use ($data, $email, $tenantId) {
            $u = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $data['name'],
                    'password' => Hash::make($data['password']),
                ]
            );

            if (! $u->hasTenant($tenantId)) {
                $u->tenants()->attach($tenantId, ['role' => $data['role']]);
            } else {
                $u->tenants()->updateExistingPivot($tenantId, ['role' => $data['role']]);
            }

            return $u->fresh();
        });

        return response()->json([
            'user' => $this->serializeUser($user, $tenantId),
        ], 201);
    }

    public function update(UpdateTenantUserRequest $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $tenantId = $this->context->id();
        if (! $user->hasTenant($tenantId)) {
            throw new HttpException(404, 'Usuario no pertenece a este tenant.');
        }

        $data = $request->validated();
        if (isset($data['name'])) {
            $user->name = $data['name'];
            $user->save();
        }
        if (isset($data['role'])) {
            $user->tenants()->updateExistingPivot($tenantId, ['role' => $data['role']]);
        }

        return response()->json([
            'user' => $this->serializeUser($user->fresh(), $tenantId),
        ]);
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $tenantId = $this->context->id();
        if (! $user->hasTenant($tenantId)) {
            throw new HttpException(404, 'Usuario no pertenece a este tenant.');
        }

        if ($user->id === auth()->id()) {
            throw new HttpException(422, 'No puedes eliminarte a ti mismo del tenant.');
        }

        $user->tenants()->detach($tenantId);

        return response()->json(['message' => 'Usuario removido del tenant.']);
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $tenantId = $this->context->id();
        if (! $user->hasTenant($tenantId)) {
            throw new HttpException(404, 'Usuario no pertenece a este tenant.');
        }

        $user->password = Hash::make($data['password']);
        $user->save();

        return response()->json(['message' => 'Contraseña actualizada.']);
    }

    private function serializeUser(User $u, int $tenantId): array
    {
        $pivot = $u->tenants()->where('tenants.id', $tenantId)->first()?->pivot;

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $pivot?->role,
            'joined_at' => $pivot?->created_at?->toIso8601String(),
            'global' => $u->tenants()->count() > 1,
        ];
    }
}
