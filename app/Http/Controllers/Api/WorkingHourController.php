<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\WorkingHours\StoreWorkingHourRequest;
use App\Http\Requests\WorkingHours\UpdateWorkingHourRequest;
use App\Http\Resources\WorkingHourResource;
use App\Models\WorkingHour;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkingHourController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workingHours = WorkingHour::query()
            ->with('staff')
            ->when($request->filled('staff_id'), fn ($q) => $q->where('staff_id', $request->integer('staff_id')))
            ->orderBy('staff_id')
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();

        return response()->json([
            'working_hours' => WorkingHourResource::collection($workingHours),
        ]);
    }

    public function store(StoreWorkingHourRequest $request): JsonResponse
    {
        $this->authorize('create', WorkingHour::class);

        $workingHour = WorkingHour::create($request->validated());
        $workingHour->load('staff');

        return response()->json(new WorkingHourResource($workingHour), 201);
    }

    public function show(WorkingHour $workingHour): JsonResponse
    {
        $this->authorize('view', $workingHour);
        $workingHour->load('staff');

        return response()->json(new WorkingHourResource($workingHour));
    }

    public function update(UpdateWorkingHourRequest $request, WorkingHour $workingHour): JsonResponse
    {
        $this->authorize('update', $workingHour);

        $workingHour->update($request->validated());
        $workingHour->load('staff');

        return response()->json(new WorkingHourResource($workingHour->fresh()));
    }

    public function destroy(WorkingHour $workingHour): JsonResponse
    {
        $this->authorize('delete', $workingHour);

        $workingHour->delete();

        return response()->json(['message' => 'Horario eliminado.']);
    }
}
