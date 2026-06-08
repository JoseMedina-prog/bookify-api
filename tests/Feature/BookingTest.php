<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tenant $tenant;

    private Branch $branch;

    private Service $service;

    private Staff $staff;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($this->tenant);

        $this->user = User::factory()->create();
        $this->user->tenants()->attach($this->tenant->id, ['role' => User::ROLE_OWNER]);

        $this->branch = Branch::factory()->for($this->tenant)->create();
        $this->service = Service::factory()->for($this->tenant)->create([
            'branch_id' => $this->branch->id,
            'duration_minutes' => 60,
        ]);
        $this->staff = Staff::factory()->for($this->tenant)->create([
            'branch_id' => $this->branch->id,
        ]);
        $this->staff->services()->attach($this->service->id);
        $this->customer = Customer::factory()->for($this->tenant)->create();

        $nextWeekday = CarbonImmutable::now()->nextWeekday();
        WorkingHour::factory()->for($this->tenant)->create([
            'staff_id' => $this->staff->id,
            'day_of_week' => (int) $nextWeekday->dayOfWeekIso,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
        ]);
    }

    public function test_user_can_list_bookings(): void
    {
        Booking::factory()->for($this->tenant)->create([
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
        ]);

        $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->getJson('/api/bookings')
            ->assertOk()
            ->assertJsonStructure(['bookings' => [['id', 'starts_at', 'status', 'service', 'staff', 'customer']]]);
    }

    public function test_user_can_create_booking_within_working_hours(): void
    {
        $nextWeekday = CarbonImmutable::now()->nextWeekday();
        $startsAt = $nextWeekday->setTime(10, 0);
        $payload = [
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $startsAt->addMinutes(60)->toIso8601String(),
        ];

        $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->postJson('/api/bookings', $payload)
            ->assertCreated()
            ->assertJsonPath('status', BookingStatus::Pending->value);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_booking_is_rejected_outside_working_hours(): void
    {
        $nextWeekday = CarbonImmutable::now()->nextWeekday();
        $startsAt = $nextWeekday->setTime(20, 0);
        $payload = [
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $startsAt->addMinutes(60)->toIso8601String(),
        ];

        $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->postJson('/api/bookings', $payload)
            ->assertStatus(422);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_rejects_overlapping_booking_for_same_staff(): void
    {
        $nextWeekday = CarbonImmutable::now()->nextWeekday();
        $startsAt = $nextWeekday->setTime(10, 0);
        Booking::factory()->for($this->tenant)->create([
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(60),
            'status' => BookingStatus::Confirmed,
        ]);

        $overlappingStart = $startsAt->addMinutes(30);
        $payload = [
            'branch_id' => $this->branch->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'starts_at' => $overlappingStart->toIso8601String(),
            'ends_at' => $overlappingStart->addMinutes(60)->toIso8601String(),
        ];

        $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->postJson('/api/bookings', $payload)
            ->assertStatus(422);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_user_can_cancel_a_booking(): void
    {
        $booking = Booking::factory()->for($this->tenant)->create([
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'status' => BookingStatus::Pending,
        ]);

        $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->patchJson("/api/bookings/{$booking->id}/cancel", [
                'reason' => 'Cliente no puede',
            ])
            ->assertOk()
            ->assertJsonPath('status', BookingStatus::Cancelled->value);
    }

    public function test_user_can_confirm_a_pending_booking(): void
    {
        $booking = Booking::factory()->for($this->tenant)->create([
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'status' => BookingStatus::Pending,
        ]);

        $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->patchJson("/api/bookings/{$booking->id}/confirm")
            ->assertOk()
            ->assertJsonPath('status', BookingStatus::Confirmed->value);
    }

    public function test_user_can_list_availability(): void
    {
        $date = CarbonImmutable::now()->nextWeekday()->toDateString();
        $response = $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->getJson("/api/bookings/availability?staff_id={$this->staff->id}&service_id={$this->service->id}&date={$date}")
            ->assertOk()
            ->assertJsonStructure([
                'staff_id',
                'service_id',
                'date',
                'duration_minutes',
                'slots',
            ]);

        $slots = $response->json('slots');
        $this->assertNotEmpty($slots, "No availability slots returned for date {$date}");
    }

    public function test_tenant_isolation_prevents_viewing_other_tenant_bookings(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherUser = User::factory()->create();
        $otherUser->tenants()->attach($otherTenant->id, ['role' => User::ROLE_OWNER]);
        $otherBooking = Booking::factory()->for($otherTenant)->create();

        $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->getJson("/api/bookings/{$otherBooking->id}")
            ->assertStatus(404);
    }
}
