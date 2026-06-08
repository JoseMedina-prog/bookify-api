<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Http\Requests\Staff\UpdateStaffRequest;
use App\Http\Resources\StaffResource;
use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $staff = Staff::query()
            ->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->integer('branch_id')))
            ->orderBy('name')
            ->get();

        return response()->json([
            'staff' => StaffResource::collection($staff),
        ]);
    }

    public function store(StoreStaffRequest $request): JsonResponse
    {
        $this->authorize('create', Staff::class);

        $staff = Staff::create($request->validated());

        return response()->json(new StaffResource($staff), 201);
    }

    public function show(Staff $staff): JsonResponse
    {
        $this->authorize('view', $staff);

        return response()->json(new StaffResource($staff));
    }

    public function update(UpdateStaffRequest $request, Staff $staff): JsonResponse
    {
        $this->authorize('update', $staff);

        $staff->update($request->validated());

        return response()->json(new StaffResource($staff->fresh()));
    }

    public function destroy(Staff $staff): JsonResponse
    {
        $this->authorize('delete', $staff);

        $staff->delete();

        return response()->json(['message' => 'Miembro del equipo eliminado.']);
    }
}
