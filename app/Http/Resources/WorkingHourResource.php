<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkingHourResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'staff_id' => $this->staff_id,
            'day_of_week' => $this->day_of_week,
            'day_label' => $this->dayLabel($this->day_of_week),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'staff' => $this->whenLoaded('staff', fn () => new StaffResource($this->staff)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function dayLabel(int $day): string
    {
        return match ($day) {
            0 => 'Domingo',
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            default => 'Desconocido',
        };
    }
}
