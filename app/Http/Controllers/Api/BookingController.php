<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\CancelBookingRequest;
use App\Http\Requests\Bookings\RescheduleBookingRequest;
use App\Http\Requests\Bookings\StoreBookingRequest;
use App\Http\Requests\Bookings\UpdateBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BookingController extends Controller
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function index(Request $request): JsonResponse
    {
        $bookings = Booking::query()
            ->with(['branch', 'service', 'staff', 'customer', 'createdBy'])
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->string('status'));
            })
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->integer('branch_id')))
            ->when($request->filled('staff_id'), fn ($q) => $q->where('staff_id', $request->integer('staff_id')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->when($request->filled('from'), function ($q) use ($request) {
                $q->where('starts_at', '>=', CarbonImmutable::parse($request->string('from')));
            })
            ->when($request->filled('to'), function ($q) use ($request) {
                $q->where('starts_at', '<=', CarbonImmutable::parse($request->string('to')));
            })
            ->when($request->boolean('upcoming'), function ($q) {
                $q->where('starts_at', '>=', now());
            })
            ->orderBy('starts_at')
            ->get();

        return response()->json([
            'bookings' => BookingResource::collection($bookings),
        ]);
    }

    public function store(StoreBookingRequest $request): JsonResponse
    {
        $this->authorize('create', Booking::class);

        $data = $request->validated();

        $service = Service::findOrFail($data['service_id']);
        $staff = Staff::findOrFail($data['staff_id']);
        $customer = Customer::findOrFail($data['customer_id']);

        $startsAt = CarbonImmutable::parse($data['starts_at']);
        $endsAt = isset($data['ends_at'])
            ? CarbonImmutable::parse($data['ends_at'])
            : $startsAt->addMinutes($service->duration_minutes);

        if (! $service->staff()->where('staff.id', $staff->id)->exists()) {
            throw new HttpException(422, 'El staff seleccionado no ofrece este servicio.');
        }

        $reason = $this->availability->getConflictReason($staff, $startsAt, $endsAt);
        if ($reason !== null) {
            throw new HttpException(422, $reason);
        }

        $branchId = $data['branch_id'] ?? $service->branch_id ?? $staff->branch_id;
        if (! $branchId) {
            throw new HttpException(422, 'No se pudo determinar la sucursal para la reserva.');
        }

        $booking = Booking::create([
            'branch_id' => $branchId,
            'service_id' => $service->id,
            'staff_id' => $staff->id,
            'customer_id' => $customer->id,
            'user_id' => $request->user()?->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $data['status'] ?? BookingStatus::Pending->value,
            'price' => $data['price'] ?? $service->price,
            'notes' => $data['notes'] ?? null,
        ]);

        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking), 201);
    }

    public function show(Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);
        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking));
    }

    public function update(UpdateBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        $data = $request->validated();
        $booking->fill($data);

        if (isset($data['starts_at']) || isset($data['ends_at'])) {
            $startsAt = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at']) : $booking->starts_at;
            $endsAt = isset($data['ends_at']) ? CarbonImmutable::parse($data['ends_at']) : $booking->ends_at;

            $reason = $this->availability->getConflictReason($booking->staff, $startsAt, $endsAt, $booking->id);
            if ($reason !== null) {
                throw new HttpException(422, $reason);
            }

            $booking->starts_at = $startsAt;
            $booking->ends_at = $endsAt;
        }

        $booking->save();
        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking));
    }

    public function destroy(Booking $booking): JsonResponse
    {
        $this->authorize('delete', $booking);
        $booking->delete();

        return response()->json(['message' => 'Reserva eliminada.']);
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->authorize('cancel', $booking);

        if ($booking->status->isFinal()) {
            throw new HttpException(422, 'La reserva ya está en un estado final.');
        }

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => $request->input('reason'),
        ]);

        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking));
    }

    public function confirm(Booking $booking): JsonResponse
    {
        $this->authorize('confirm', $booking);

        if ($booking->status !== BookingStatus::Pending) {
            throw new HttpException(422, 'Solo se pueden confirmar reservas pendientes.');
        }

        $booking->update(['status' => BookingStatus::Confirmed]);
        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking));
    }

    public function reschedule(RescheduleBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->authorize('reschedule', $booking);

        if ($booking->status->isFinal()) {
            throw new HttpException(422, 'No se puede reprogramar una reserva en estado final.');
        }

        $startsAt = CarbonImmutable::parse($request->input('starts_at'));
        $staffId = $request->input('staff_id', $booking->staff_id);
        $service = $booking->service;
        $staff = Staff::findOrFail($staffId);
        $endsAt = $startsAt->addMinutes($service->duration_minutes);

        $reason = $this->availability->getConflictReason($staff, $startsAt, $endsAt, $booking->id);
        if ($reason !== null) {
            throw new HttpException(422, $reason);
        }

        $booking->update([
            'staff_id' => $staff->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking));
    }

    public function complete(Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        if (! in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed], true)) {
            throw new HttpException(422, 'Solo se pueden completar reservas activas.');
        }

        $booking->update(['status' => BookingStatus::Completed]);
        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking));
    }

    public function noShow(Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        if (! in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed], true)) {
            throw new HttpException(422, 'Solo se pueden marcar como no-show reservas activas.');
        }

        $booking->update(['status' => BookingStatus::NoShow]);
        $booking->load(['branch', 'service', 'staff', 'customer', 'createdBy']);

        return response()->json(new BookingResource($booking));
    }

    public function availability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'staff_id' => ['required', 'integer', Rule::exists((new Staff)->getTable(), 'id')],
            'service_id' => ['required', 'integer', Rule::exists((new Service)->getTable(), 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'interval' => ['nullable', 'integer', 'min:5', 'max:60'],
        ]);

        $staff = Staff::findOrFail($validated['staff_id']);
        $service = Service::findOrFail($validated['service_id']);
        $date = CarbonImmutable::parse($validated['date']);
        $interval = $validated['interval'] ?? 15;

        $slots = $this->availability->getAvailableSlots($staff, $service, $date, $interval);

        return response()->json([
            'staff_id' => $staff->id,
            'service_id' => $service->id,
            'date' => $date->toDateString(),
            'duration_minutes' => $service->duration_minutes,
            'slots' => $slots,
        ]);
    }
}
