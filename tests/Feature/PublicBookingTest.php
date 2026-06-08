<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Tenant;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_endpoint_returns_tenant_info(): void
    {
        $tenant = Tenant::factory()->create();
        Service::factory()->for($tenant)->create(['is_active' => true]);
        Staff::factory()->for($tenant)->create(['is_active' => true]);
        Branch::factory()->for($tenant)->create();

        $response = $this->getJson("/api/public/{$tenant->slug}");

        $response->assertOk()
            ->assertJsonStructure([
                'tenant' => ['id', 'name', 'slug'],
                'services',
                'branches',
                'staff',
            ]);
    }

    public function test_public_endpoint_returns_404_for_inactive_tenant(): void
    {
        $tenant = Tenant::factory()->inactive()->create();

        $this->getJson("/api/public/{$tenant->slug}")->assertStatus(404);
    }

    public function test_public_endpoint_only_shows_active_services_and_staff(): void
    {
        $tenant = Tenant::factory()->create();
        Service::factory()->for($tenant)->create(['is_active' => true, 'name' => 'Activo']);
        Service::factory()->for($tenant)->create(['is_active' => false, 'name' => 'Inactivo']);
        Staff::factory()->for($tenant)->create(['is_active' => true, 'name' => 'Activo']);
        Staff::factory()->for($tenant)->create(['is_active' => false, 'name' => 'Inactivo']);

        $response = $this->getJson("/api/public/{$tenant->slug}")->assertOk();

        $serviceNames = collect($response->json('services'))->pluck('name')->all();
        $staffNames = collect($response->json('staff'))->pluck('name')->all();
        $this->assertEquals(['Activo'], $serviceNames);
        $this->assertEquals(['Activo'], $staffNames);
    }

    public function test_public_booking_creates_pending_booking_and_customer(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $service = Service::factory()->for($tenant)->create([
            'branch_id' => $branch->id,
            'duration_minutes' => 60,
            'price' => 500,
        ]);
        $staff = Staff::factory()->for($tenant)->create([
            'branch_id' => $branch->id,
        ]);
        $staff->services()->attach($service->id);
        $nextWeekday = CarbonImmutable::now()->nextWeekday();
        WorkingHour::factory()->for($tenant)->create([
            'staff_id' => $staff->id,
            'day_of_week' => (int) $nextWeekday->dayOfWeekIso,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
        ]);

        $startsAt = $nextWeekday->setTime(10, 0);
        $payload = [
            'service_id' => $service->id,
            'staff_id' => $staff->id,
            'starts_at' => $startsAt->toIso8601String(),
            'customer' => [
                'name' => 'Cliente Público',
                'email' => 'publico@example.com',
                'phone' => '+52 55 1111 2222',
            ],
        ];

        $response = $this->postJson("/api/public/{$tenant->slug}/bookings", $payload);

        $response->assertCreated()
            ->assertJsonPath('booking.status', BookingStatus::Pending->value)
            ->assertJsonPath('booking.price', '500.00');

        $this->assertDatabaseHas('customers', [
            'tenant_id' => $tenant->id,
            'email' => 'publico@example.com',
            'name' => 'Cliente Público',
        ]);
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_public_booking_reuses_existing_customer_by_email(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $service = Service::factory()->for($tenant)->create([
            'branch_id' => $branch->id,
            'duration_minutes' => 60,
        ]);
        $staff = Staff::factory()->for($tenant)->create(['branch_id' => $branch->id]);
        $staff->services()->attach($service->id);
        $nextWeekday = CarbonImmutable::now()->nextWeekday();
        WorkingHour::factory()->for($tenant)->create([
            'staff_id' => $staff->id,
            'day_of_week' => (int) $nextWeekday->dayOfWeekIso,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
        ]);
        Customer::factory()->for($tenant)->create([
            'email' => 'existing@example.com',
            'name' => 'Existing Customer',
        ]);

        $response = $this->postJson("/api/public/{$tenant->slug}/bookings", [
            'service_id' => $service->id,
            'staff_id' => $staff->id,
            'starts_at' => $nextWeekday->setTime(10, 0)->toIso8601String(),
            'customer' => [
                'name' => 'New Name For Same',
                'email' => 'existing@example.com',
            ],
        ])->assertCreated();

        $booking = Booking::find($response->json('booking.id'));
        $this->assertEquals('Existing Customer', $booking->customer->name);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_public_booking_validates_required_fields(): void
    {
        $tenant = Tenant::factory()->create();

        $this->postJson("/api/public/{$tenant->slug}/bookings", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['service_id', 'staff_id', 'starts_at', 'customer']);
    }

    public function test_public_booking_rejects_invalid_tenant_slug(): void
    {
        $this->postJson('/api/public/non-existent-slug/bookings', [])
            ->assertStatus(404);
    }
}
