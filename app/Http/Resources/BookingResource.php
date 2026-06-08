<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'branch_id' => $this->branch_id,
            'service_id' => $this->service_id,
            'staff_id' => $this->staff_id,
            'customer_id' => $this->customer_id,
            'user_id' => $this->user_id,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'status_color' => $this->status?->color(),
            'price' => $this->price,
            'notes' => $this->notes,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'duration_minutes' => $this->starts_at && $this->ends_at
                ? $this->starts_at->diffInMinutes($this->ends_at)
                : null,
            'branch' => $this->whenLoaded('branch', fn () => new BranchResource($this->branch)),
            'service' => $this->whenLoaded('service', fn () => new ServiceResource($this->service)),
            'staff' => $this->whenLoaded('staff', fn () => new StaffResource($this->staff)),
            'customer' => $this->whenLoaded('customer', fn () => new CustomerResource($this->customer)),
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
