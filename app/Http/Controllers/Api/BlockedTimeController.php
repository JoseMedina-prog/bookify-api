<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BlockedTimes\StoreBlockedTimeRequest;
use App\Http\Requests\BlockedTimes\UpdateBlockedTimeRequest;
use App\Http\Resources\BlockedTimeResource;
use App\Models\BlockedTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BlockedTimeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $blockedTimes = BlockedTime::query()
            ->with('staff')
            ->when($request->filled('staff_id'), fn ($q) => $q->where('staff_id', $request->integer('staff_id')))
            ->when($request->filled('from'), function ($q) use ($request) {
                $q->where('starts_at', '>=', $request->string('from'));
            })
            ->when($request->filled('to'), function ($q) use ($request) {
                $q->where('starts_at', '<=', $request->string('to'));
            })
            ->orderBy('starts_at')
            ->get();

        return response()->json([
            'blocked_times' => BlockedTimeResource::collection($blockedTimes),
        ]);
    }

    public function store(StoreBlockedTimeRequest $request): JsonResponse
    {
        $this->authorize('create', BlockedTime::class);

        $blockedTime = BlockedTime::create($request->validated());
        $blockedTime->load('staff');

        return response()->json(new BlockedTimeResource($blockedTime), 201);
    }

    public function show(BlockedTime $blockedTime): JsonResponse
    {
        $this->authorize('view', $blockedTime);
        $blockedTime->load('staff');

        return response()->json(new BlockedTimeResource($blockedTime));
    }

    public function update(UpdateBlockedTimeRequest $request, BlockedTime $blockedTime): JsonResponse
    {
        $this->authorize('update', $blockedTime);

        $blockedTime->update($request->validated());
        $blockedTime->load('staff');

        return response()->json(new BlockedTimeResource($blockedTime->fresh()));
    }

    public function destroy(BlockedTime $blockedTime): JsonResponse
    {
        $this->authorize('delete', $blockedTime);

        $blockedTime->delete();

        return response()->json(['message' => 'Bloqueo eliminado.']);
    }
}
