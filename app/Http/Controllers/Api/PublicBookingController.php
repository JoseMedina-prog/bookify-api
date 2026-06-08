<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Tenant;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PublicBookingController extends Controller
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function show(string $slug): JsonResponse
    {
        $tenant = Tenant::where('slug', $slug)
            ->where('status', Tenant::STATUS_ACTIVE)
            ->firstOrFail();

        $services = Service::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'tenant_id', 'branch_id', 'name', 'description', 'duration_minutes', 'price', 'category', 'color']);

        $branches = Branch::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'address']);

        $staff = Staff::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->with(['services' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('name')
            ->get(['id', 'name', 'specialty', 'branch_id']);

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'settings' => $tenant->settings,
            ],
            'services' => $services,
            'branches' => $branches,
            'staff' => $staff,
        ]);
    }

    public function availability(string $slug, Request $request): JsonResponse
    {
        $tenant = $this->findTenant($slug);
        $data = $request->validate([
            'staff_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $staff = Staff::where('tenant_id', $tenant->id)->where('id', $data['staff_id'])->firstOrFail();
        $service = Service::where('tenant_id', $tenant->id)->where('id', $data['service_id'])->firstOrFail();

        if (! $service->staff()->where('staff.id', $staff->id)->exists()) {
            throw new HttpException(422, 'El staff seleccionado no ofrece este servicio.');
        }

        $slots = $this->availability->getAvailableSlots(
            $staff,
            $service,
            CarbonImmutable::parse($data['date']),
        );

        return response()->json([
            'staff_id' => $staff->id,
            'service_id' => $service->id,
            'date' => $data['date'],
            'duration_minutes' => $service->duration_minutes,
            'slots' => $slots,
        ]);
    }

    public function store(string $slug, Request $request): JsonResponse
    {
        $tenant = $this->findTenant($slug);

        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'staff_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.phone' => ['nullable', 'string', 'max:30'],
            'customer.notes' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $service = Service::where('tenant_id', $tenant->id)
            ->where('id', $data['service_id'])
            ->where('is_active', true)
            ->firstOrFail();
        $staff = Staff::where('tenant_id', $tenant->id)
            ->where('id', $data['staff_id'])
            ->where('is_active', true)
            ->firstOrFail();

        if (! $service->staff()->where('staff.id', $staff->id)->exists()) {
            throw new HttpException(422, 'El staff seleccionado no ofrece este servicio.');
        }

        $startsAt = CarbonImmutable::parse($data['starts_at']);
        $endsAt = $startsAt->addMinutes($service->duration_minutes);

        $reason = $this->availability->getConflictReason($staff, $startsAt, $endsAt);
        if ($reason !== null) {
            throw new HttpException(422, $reason);
        }

        $booking = DB::transaction(function () use ($tenant, $service, $staff, $startsAt, $endsAt, $data) {
            $customerData = $data['customer'];
            $customer = Customer::firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'email' => $customerData['email'] ?? null,
                ],
                [
                    'name' => $customerData['name'],
                    'phone' => $customerData['phone'] ?? null,
                    'notes' => $customerData['notes'] ?? null,
                ]
            );

            return Booking::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $service->branch_id ?? $staff->branch_id,
                'service_id' => $service->id,
                'staff_id' => $staff->id,
                'customer_id' => $customer->id,
                'user_id' => null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => BookingStatus::Pending,
                'price' => $service->price,
                'notes' => $data['notes'] ?? null,
            ])->load(['branch', 'service', 'staff', 'customer']);
        });

        return response()->json([
            'message' => 'Reserva creada. Te contactaremos para confirmar.',
            'booking' => new BookingResource($booking),
        ], 201);
    }

    private function findTenant(string $slug): Tenant
    {
        $tenant = Tenant::where('slug', $slug)
            ->where('status', Tenant::STATUS_ACTIVE)
            ->firstOrFail();

        if ($tenant->settings && ! empty($tenant->settings['public_booking_enabled'] ?? true)) {
            throw new HttpException(403, 'Las reservas públicas están deshabilitadas para este negocio.');
        }

        return $tenant;
    }
}
