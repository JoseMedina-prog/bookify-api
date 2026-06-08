<?php

namespace App\Http\Requests\Bookings;

use App\Enums\BookingStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', Rule::exists((new Branch)->getTable(), 'id')],
            'service_id' => ['required', 'integer', Rule::exists((new Service)->getTable(), 'id')],
            'staff_id' => ['required', 'integer', Rule::exists((new Staff)->getTable(), 'id')],
            'customer_id' => ['required', 'integer', Rule::exists((new Customer)->getTable(), 'id')],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
